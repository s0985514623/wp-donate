import { useState, useRef, useEffect, useCallback } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { axios } from '@/api'
import { KEBAB } from '@/utils'
import * as pdfjsLib from 'pdfjs-dist'

// Setup PDF.js worker via CDN (matches installed version)
pdfjsLib.GlobalWorkerOptions.workerSrc = `https://unpkg.com/pdfjs-dist@${pdfjsLib.version}/build/pdf.worker.min.mjs`

// ====== Types ======
type FieldMapping = {
	page: number
	x: number // PDF points from left
	y: number // PDF points from top
	size: number // Font size in points
	font: string
}

type TemplateData = {
	id: number
	name: string
	file_id: number
	file_url: string
	mapping: Record<string, FieldMapping>
	is_active: boolean
	created_at: string
	updated_at: string
}

type TemplateResponse = {
	success: boolean
	data?: TemplateData
	message?: string
}

// ====== Field Definitions ======
const FIELDS = [
	{ key: 'donor_name', label: '捐款人姓名', color: '#3B82F6' },
	{ key: 'id_number', label: '身分證字號/統一編號', color: '#EF4444' },
	{ key: 'donation_purpose', label: '捐款用途', color: '#10B981' },
	{ key: 'payment_method', label: '捐款方式', color: '#F59E0B' },
	{ key: 'amount', label: '捐款金額', color: '#8B5CF6' },
	{ key: 'donation_no', label: '捐款編號', color: '#EC4899' },
	{ key: 'donation_date', label: '付款日期', color: '#0EA5E9' },
] as const

const FIELD_MAP: Record<string, (typeof FIELDS)[number]> = Object.fromEntries(
	FIELDS.map((f) => [f.key, f]),
)

const DEFAULT_FIELD: FieldMapping = {
	page: 1,
	x: 0,
	y: 0,
	size: 12,
	font: 'NotoSansTC',
}

// ====== Component ======
export default function PDFTemplatePage() {
	const queryClient = useQueryClient()
	const containerRef = useRef<HTMLDivElement>(null)
	const canvasRef = useRef<HTMLCanvasElement>(null)

	// ---- State ----
	const [localMapping, setLocalMapping] = useState<Record<string, FieldMapping>>({})
	const mappingRef = useRef(localMapping)

	const [selectedField, setSelectedField] = useState<string | null>(null)
	const [draggingField, setDraggingField] = useState<string | null>(null)
	const [dragOrigin, setDragOrigin] = useState<'palette' | 'overlay' | null>(null)
	const [cursorPos, setCursorPos] = useState({ x: 0, y: 0 })
	const dragOffsetRef = useRef({ x: 0, y: 0 })

	const [pdfInfo, setPdfInfo] = useState<{
		pdfWidth: number
		pdfHeight: number
		scale: number
		canvasWidth: number
		canvasHeight: number
	} | null>(null)
	const [pdfLoading, setPdfLoading] = useState(false)
	const [pdfError, setPdfError] = useState<string | null>(null)

	// Keep ref in sync
	useEffect(() => {
		mappingRef.current = localMapping
	}, [localMapping])

	// ---- Query & Mutations ----
	const {
		data: template,
		isLoading,
		error,
	} = useQuery<TemplateResponse>({
		queryKey: ['wp-donate', 'pdf-template'],
		queryFn: async () => {
			const res = await axios.get<TemplateResponse>(`/${KEBAB}/v1/pdf-template`)
			return res.data
		},
		retry: false,
	})

	const uploadMutation = useMutation({
		mutationFn: async (file: File) => {
			const formData = new FormData()
			formData.append('file', file)
			const res = await axios.post<TemplateResponse>(
				`/${KEBAB}/v1/pdf-template/upload`,
				formData,
				{ headers: { 'Content-Type': 'multipart/form-data' } },
			)
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'pdf-template'] })
		},
		onError: (err: any) => {
			window.alert('上傳失敗：' + (err?.response?.data?.message || err.message))
		},
	})

	const saveMutation = useMutation({
		mutationFn: async (mapping: Record<string, FieldMapping>) => {
			const res = await axios.post<{ success: boolean; message?: string }>(
				`/${KEBAB}/v1/pdf-template/mapping`,
				{ mapping },
			)
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'pdf-template'] })
		},
		onError: (err: any) => {
			window.alert('儲存失敗：' + (err?.response?.data?.message || err.message))
		},
	})

	// ---- Sync server → local mapping ----
	useEffect(() => {
		if (template?.data?.mapping) {
			setLocalMapping(template.data.mapping)
		}
	}, [template?.data?.mapping])

	// ---- PDF Rendering with pdfjs-dist ----
	useEffect(() => {
		const fileUrl = template?.data?.file_url
		if (!fileUrl || !canvasRef.current) return

		let cancelled = false

		const load = async () => {
			setPdfLoading(true)
			setPdfError(null)
			try {
				const pdf = await pdfjsLib.getDocument(fileUrl).promise
				if (cancelled) return

				const page = await pdf.getPage(1)
				if (cancelled) return

				// original page size in PDF points
				const baseVp = page.getViewport({ scale: 1 })
				const maxW = 680
				const scale = maxW / baseVp.width
				const vp = page.getViewport({ scale })

				const canvas = canvasRef.current
				if (!canvas) return
				canvas.width = vp.width
				canvas.height = vp.height

				await page.render({ canvas, viewport: vp }).promise
				if (cancelled) return

				setPdfInfo({
					pdfWidth: baseVp.width,
					pdfHeight: baseVp.height,
					scale,
					canvasWidth: vp.width,
					canvasHeight: vp.height,
				})
			} catch (err: any) {
				if (!cancelled) {
					console.error('PDF load error:', err)
					setPdfError('無法載入 PDF 預覽')
				}
			} finally {
				if (!cancelled) setPdfLoading(false)
			}
		}

		load()
		return () => {
			cancelled = true
		}
	}, [template?.data?.file_url])

	// ---- Coordinate Helpers ----
	const pdfToCanvas = useCallback(
		(px: number, py: number) =>
			pdfInfo ? { x: px * pdfInfo.scale, y: py * pdfInfo.scale } : { x: 0, y: 0 },
		[pdfInfo],
	)

	const canvasToPdf = useCallback(
		(cx: number, cy: number) =>
			pdfInfo
				? {
						x: Math.round((cx / pdfInfo.scale) * 100) / 100,
						y: Math.round((cy / pdfInfo.scale) * 100) / 100,
					}
				: { x: 0, y: 0 },
		[pdfInfo],
	)

	// ---- Helpers ----
	const isPlaced = (key: string) => {
		const m = localMapping[key]
		return Boolean(m && (m.x !== 0 || m.y !== 0))
	}

	const handleFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
		const file = e.target.files?.[0]
		if (!file) return
		if (file.type !== 'application/pdf') {
			window.alert('只能上傳 PDF 檔案')
			return
		}
		uploadMutation.mutate(file)
	}

	// ---- Drag from overlay (reposition) ----
	const startDragOverlay = (key: string, e: React.MouseEvent) => {
		e.preventDefault()
		e.stopPropagation()
		if (!containerRef.current || !pdfInfo) return

		const rect = containerRef.current.getBoundingClientRect()
		const m = localMapping[key]
		if (!m) return

		const cp = pdfToCanvas(m.x, m.y)
		dragOffsetRef.current = {
			x: e.clientX - rect.left - cp.x,
			y: e.clientY - rect.top - cp.y,
		}
		setDraggingField(key)
		setDragOrigin('overlay')
		setSelectedField(key)
	}

	// ---- Drag from palette (place new) ----
	const startDragPalette = (key: string, e: React.MouseEvent) => {
		e.preventDefault()
		dragOffsetRef.current = { x: 0, y: 0 }
		setDraggingField(key)
		setDragOrigin('palette')
		setCursorPos({ x: e.clientX, y: e.clientY })
		setSelectedField(key)
	}

	// ---- Document-level drag tracking ----
	useEffect(() => {
		if (!draggingField) return

		const onMove = (e: MouseEvent) => {
			setCursorPos({ x: e.clientX, y: e.clientY })

			const container = containerRef.current
			if (!container || !pdfInfo) return

			const rect = container.getBoundingClientRect()
			const cx = e.clientX - rect.left - dragOffsetRef.current.x
			const cy = e.clientY - rect.top - dragOffsetRef.current.y

			// Only update if cursor is within the preview area
			const inside =
				e.clientX >= rect.left &&
				e.clientX <= rect.right &&
				e.clientY >= rect.top &&
				e.clientY <= rect.bottom

			if (inside) {
				const clampedX = Math.max(0, Math.min(cx, pdfInfo.canvasWidth))
				const clampedY = Math.max(0, Math.min(cy, pdfInfo.canvasHeight))
				const pt = canvasToPdf(clampedX, clampedY)

				setLocalMapping((prev) => ({
					...prev,
					[draggingField]: {
						...(prev[draggingField] || DEFAULT_FIELD),
						x: pt.x,
						y: pt.y,
					},
				}))
			}
		}

		const onUp = () => {
			const current = mappingRef.current
			const m = current[draggingField]
			if (m && (m.x !== 0 || m.y !== 0)) {
				saveMutation.mutate(current)
			}
			setDraggingField(null)
			setDragOrigin(null)
		}

		document.addEventListener('mousemove', onMove)
		document.addEventListener('mouseup', onUp)
		return () => {
			document.removeEventListener('mousemove', onMove)
			document.removeEventListener('mouseup', onUp)
		}
	}, [draggingField, pdfInfo, canvasToPdf])

	// ---- Remove field ----
	const removeField = (key: string) => {
		const next = { ...localMapping }
		delete next[key]
		setLocalMapping(next)
		saveMutation.mutate(next)
		if (selectedField === key) setSelectedField(null)
	}

	// ---- Update font size ----
	const updateSize = (key: string, size: number) => {
		if (!localMapping[key]) return
		const next = { ...localMapping, [key]: { ...localMapping[key], size } }
		setLocalMapping(next)
		saveMutation.mutate(next)
	}

	// Shorthand
	const tplData = template?.data

	// ====== Render ======
	return (
		<div className="p-4" style={{ userSelect: draggingField ? 'none' : undefined }}>
			{/* Header */}
			<div className="flex items-center justify-between mb-4">
				<div>
					<h2 className="text-xl font-semibold">PDF 模板設定</h2>
					<p className="text-sm text-gray-600">
						上傳 PDF 模板，將欄位拖移至指定位置
					</p>
				</div>
				<label className="inline-flex items-center gap-1 border rounded px-3 py-1.5 bg-white cursor-pointer hover:bg-gray-50 text-sm">
					<span>{tplData ? '更換模板' : '上傳 PDF 模板'}</span>
					<input
						type="file"
						accept=".pdf"
						className="hidden"
						onChange={handleFileUpload}
						disabled={uploadMutation.isLoading}
					/>
				</label>
			</div>

			{isLoading && <p className="text-sm text-gray-500">載入中…</p>}
			{error ? (
				<p className="text-sm text-red-600">
					載入失敗：
					{String(
						(error as any)?.response?.data?.message ||
							(error as any)?.message ||
							'',
					)}
				</p>
			) : null}

			{/* ---- Main Layout ---- */}
			{tplData && (
				<div className="flex gap-4" style={{ alignItems: 'flex-start' }}>
					{/* PDF Preview */}
					<div className="flex-1 min-w-0">
						<div className="bg-white border rounded p-4">
							<div className="flex items-center justify-between mb-2">
								<span className="text-sm font-semibold">模板預覽</span>
								<span className="text-xs text-gray-400">
									{pdfLoading && '載入 PDF 中…'}
									{saveMutation.isLoading && '自動儲存中…'}
								</span>
							</div>

							{pdfError && (
								<p className="text-sm text-red-600 mb-2">{pdfError}</p>
							)}

							{/* Preview container (canvas + overlays) */}
							<div
								ref={containerRef}
								className="border rounded overflow-hidden bg-gray-100 relative inline-block"
								style={{
									cursor: draggingField ? 'grabbing' : 'default',
									lineHeight: 0,
								}}
							>
								<canvas ref={canvasRef} style={{ display: 'block' }} />

								{/* Field overlays on PDF */}
								{pdfInfo &&
									FIELDS.map(({ key, label, color }) => {
										const m = localMapping[key]
										if (!m || (m.x === 0 && m.y === 0)) return null
										const cp = pdfToCanvas(m.x, m.y)
										const isDragging = draggingField === key

										return (
											<div
												key={key}
												onMouseDown={(e) =>
													startDragOverlay(key, e)
												}
												className="absolute flex items-center gap-0.5 group"
												style={{
													left: cp.x,
													top: cp.y,
													transform: 'translate(0, -50%)',
													zIndex: isDragging ? 30 : 10,
													cursor: isDragging
														? 'grabbing'
														: 'grab',
												}}
											>
												<span
													className="px-1.5 py-0.5 rounded text-white text-xs font-medium whitespace-nowrap shadow"
													style={{
														backgroundColor: color,
														opacity: isDragging ? 0.65 : 0.9,
													}}
												>
													{label}
												</span>
												<button
													className="w-4 h-4 rounded-full bg-red-500 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity"
													style={{ fontSize: 9, lineHeight: 1 }}
													onMouseDown={(e) => {
														e.stopPropagation()
														e.preventDefault()
													}}
													onClick={(e) => {
														e.stopPropagation()
														removeField(key)
													}}
													title="移除此欄位"
												>
													✕
												</button>
											</div>
										)
									})}
							</div>

							{draggingField && (
								<p className="mt-2 text-sm text-blue-600 animate-pulse">
									拖移中：
									{FIELD_MAP[draggingField]?.label ?? draggingField}
									&nbsp;— 放開滑鼠以定位
								</p>
							)}
						</div>
					</div>

					{/* Sidebar: Field Palette */}
					<div className="w-64 flex-shrink-0">
						<div className="bg-white border rounded p-4 sticky top-8">
							<h3 className="text-sm font-semibold mb-1">欄位清單</h3>
							<p className="text-xs text-gray-500 mb-3">
								拖移未放置的欄位到左側 PDF 模板上
							</p>

							<div className="space-y-1.5">
								{FIELDS.map(({ key, label, color }) => {
									const placed = isPlaced(key)
									const m = localMapping[key]
									const active = selectedField === key

									return (
										<div
											key={key}
											className={`border rounded p-2 transition-colors ${active ? 'border-blue-400 bg-blue-50' : 'hover:bg-gray-50'}`}
											onClick={() => setSelectedField(key)}
										>
											{/* Field header */}
											<div className="flex items-center justify-between">
												<div
													className={`flex items-center gap-1.5 ${!placed ? 'cursor-grab active:cursor-grabbing' : ''}`}
													onMouseDown={
														!placed
															? (e) =>
																	startDragPalette(
																		key,
																		e,
																	)
															: undefined
													}
												>
													<span
														className="w-2.5 h-2.5 rounded-full inline-block flex-shrink-0"
														style={{
															backgroundColor: color,
														}}
													/>
													<span className="text-sm">
														{label}
													</span>
												</div>
												{placed && (
													<button
														className="text-xs text-red-400 hover:text-red-600"
														onClick={(e) => {
															e.stopPropagation()
															removeField(key)
														}}
													>
														移除
													</button>
												)}
											</div>

											{/* Status / position */}
											{placed && m ? (
												<p className="text-xs text-gray-400 mt-0.5 pl-4">
													({Math.round(m.x)},{' '}
													{Math.round(m.y)}) · {m.size}
													pt
												</p>
											) : (
												<p className="text-xs text-gray-300 mt-0.5 pl-4 italic">
													← 拖移至模板
												</p>
											)}

											{/* Font size editor (shown when selected & placed) */}
											{active && placed && m && (
												<div className="mt-2 pt-2 border-t flex items-center gap-2 pl-4">
													<label className="text-xs text-gray-500 whitespace-nowrap">
														字型大小
													</label>
													<input
														type="number"
														className="border rounded px-1.5 py-0.5 w-16 text-xs"
														value={m.size}
														min={6}
														max={72}
														onChange={(e) =>
															updateSize(
																key,
																Number(e.target.value),
															)
														}
													/>
													<span className="text-xs text-gray-400">
														pt
													</span>
												</div>
											)}
										</div>
									)
								})}
							</div>
						</div>
					</div>
				</div>
			)}

			{/* Empty state */}
			{!tplData && !isLoading && !error && (
				<div className="bg-white border rounded p-8 text-center">
					<p className="text-gray-600 mb-4">
						{template?.message || '尚未上傳 PDF 模板'}
					</p>
					<label className="inline-block border rounded px-4 py-2 bg-blue-500 text-white cursor-pointer hover:bg-blue-600">
						<span>上傳第一個模板</span>
						<input
							type="file"
							accept=".pdf"
							className="hidden"
							onChange={handleFileUpload}
							disabled={uploadMutation.isLoading}
						/>
					</label>
				</div>
			)}

			{/* Floating ghost label when dragging from palette */}
			{draggingField && dragOrigin === 'palette' && (
				<div
					className="fixed pointer-events-none z-50"
					style={{
						left: cursorPos.x - 40,
						top: cursorPos.y - 12,
					}}
				>
					<span
						className="px-2 py-1 rounded text-white text-xs font-medium shadow-lg"
						style={{ backgroundColor: FIELD_MAP[draggingField]?.color }}
					>
						{FIELD_MAP[draggingField]?.label}
					</span>
				</div>
			)}
		</div>
	)
}
