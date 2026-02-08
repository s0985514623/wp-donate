import { useState, useRef, useEffect } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { axios } from '@/api'
import { KEBAB } from '@/utils'

type FieldMapping = {
	page: number
	x: number
	y: number
	size: number
	font: string
}

type TemplateData = {
	id: number
	name: string
	file_id: number
	file_url: string
	mapping: {
		donor_name?: FieldMapping
		amount?: FieldMapping
		date?: FieldMapping
		email?: FieldMapping
		receipt_title?: FieldMapping
	}
	is_active: boolean
	created_at: string
	updated_at: string
}

type TemplateResponse = {
	success: boolean
	data?: TemplateData
	message?: string
}

const FIELD_LABELS: Record<string, string> = {
	donor_name: '捐款人姓名',
	amount: '金額',
	date: '日期',
	email: 'Email',
	receipt_title: '收據抬頭',
}

export default function PDFTemplatePage() {
	const queryClient = useQueryClient()
	const [selectedField, setSelectedField] = useState<string | null>(null)
	const [isPositioning, setIsPositioning] = useState(false)
	const canvasRef = useRef<HTMLCanvasElement>(null)
	const [canvasScale, setCanvasScale] = useState(1)

	const { data: template, isLoading, error } = useQuery<TemplateResponse>({
		queryKey: ['wp-donate', 'pdf-template'],
		queryFn: async () => {
			const res = await axios.get<TemplateResponse>(`/${KEBAB}/v1/pdf-template`)
			return res.data
		},
		retry: false, // Don't retry on 404
	})

	const uploadMutation = useMutation({
		mutationFn: async (file: File) => {
			const formData = new FormData()
			formData.append('file', file)
			const res = await axios.post<TemplateResponse>(
				`/${KEBAB}/v1/pdf-template/upload`,
				formData,
				{
					headers: {
						'Content-Type': 'multipart/form-data',
					},
				},
			)
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'pdf-template'] })
			window.alert('模板上傳成功')
		},
		onError: (error: any) => {
			window.alert('上傳失敗：' + (error?.response?.data?.message || error.message))
		},
	})

	const saveMappingMutation = useMutation({
		mutationFn: async (mapping: TemplateData['mapping']) => {
			const res = await axios.post<{ success: boolean; message?: string }>(
				`/${KEBAB}/v1/pdf-template/mapping`,
				{ mapping },
			)
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'pdf-template'] })
			window.alert('欄位對應已儲存')
		},
		onError: (error: any) => {
			window.alert('儲存失敗：' + (error?.response?.data?.message || error.message))
		},
	})

	const handleFileUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
		const file = e.target.files?.[0]
		if (!file) return
		if (file.type !== 'application/pdf') {
			window.alert('只能上傳 PDF 檔案')
			return
		}
		uploadMutation.mutate(file)
	}

	const handleFieldClick = (fieldKey: string) => {
		setSelectedField(fieldKey)
		setIsPositioning(true)
	}

	const handleCanvasClick = (e: React.MouseEvent<HTMLCanvasElement>) => {
		if (!isPositioning || !selectedField || !template?.data) return

		const canvas = canvasRef.current
		if (!canvas) return

		const rect = canvas.getBoundingClientRect()
		const x = ((e.clientX - rect.left) / canvasScale) * (595 / rect.width) // A4 width in points
		const y = ((e.clientY - rect.top) / canvasScale) * (842 / rect.height) // A4 height in points

		const newMapping = {
			...template.data.mapping,
			[selectedField]: {
				page: 1,
				x: Math.round(x),
				y: Math.round(y),
				size: template.data.mapping[selectedField as keyof typeof template.data.mapping]
					?.size || 12,
				font:
					template.data.mapping[selectedField as keyof typeof template.data.mapping]
						?.font || 'NotoSansTC',
			},
		}

		saveMappingMutation.mutate(newMapping)
		setIsPositioning(false)
		setSelectedField(null)
	}

	useEffect(() => {
		if (!template?.data?.file_url || !canvasRef.current) return

		const canvas = canvasRef.current
		const ctx = canvas.getContext('2d')
		if (!ctx) return

		// Load PDF as image (simplified - in production, use PDF.js)
		const img = new Image()
		img.crossOrigin = 'anonymous'
		img.onload = () => {
			const scale = Math.min(800 / img.width, 600 / img.height)
			canvas.width = img.width * scale
			canvas.height = img.height * scale
			setCanvasScale(scale)
			ctx.drawImage(img, 0, 0, canvas.width, canvas.height)

			// Draw field markers
			if (template.data.mapping) {
				Object.entries(template.data.mapping).forEach(([key, mapping]) => {
					if (!mapping) return
					const x = (mapping.x / 595) * canvas.width
					const y = (mapping.y / 842) * canvas.height
					ctx.fillStyle = 'red'
					ctx.fillRect(x - 2, y - 2, 4, 4)
					ctx.fillStyle = 'black'
					ctx.font = '10px Arial'
					ctx.fillText(FIELD_LABELS[key] || key, x + 5, y - 5)
				})
			}
		}
		img.src = template.data.file_url
	}, [template])

	return (
		<div className="p-4">
			<div className="flex items-center justify-between mb-4">
				<div>
					<h2 className="text-xl font-semibold">PDF 模板設定</h2>
					<p className="text-sm text-gray-600">上傳模板並設定欄位位置</p>
				</div>

				<label className="border rounded px-3 py-1 bg-white cursor-pointer hover:bg-gray-50">
					<span>上傳 PDF 模板</span>
					<input
						type="file"
						accept=".pdf"
						className="hidden"
						onChange={handleFileUpload}
						disabled={uploadMutation.isPending}
					/>
				</label>
			</div>

			{isLoading && <div className="text-sm text-gray-600">載入中…</div>}
			{error && (
				<div className="text-sm text-red-600">
					載入失敗：{String((error as any)?.response?.data?.message || (error as any)?.message || error)}
				</div>
			)}

			{template?.success === false && !isLoading && (
				<div className="bg-white border rounded p-8 text-center">
					<p className="text-gray-600 mb-4">{template.message || '尚未上傳 PDF 模板'}</p>
					<label className="inline-block border rounded px-4 py-2 bg-blue-500 text-white cursor-pointer hover:bg-blue-600">
						<span>上傳第一個模板</span>
						<input
							type="file"
							accept=".pdf"
							className="hidden"
							onChange={handleFileUpload}
						/>
					</label>
				</div>
			)}

			{template?.data && (
				<div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
					<div className="lg:col-span-2">
						<div className="bg-white border rounded p-4">
							<div className="mb-2 text-sm font-semibold">模板預覽</div>
							<div className="border rounded overflow-auto bg-gray-50">
								<canvas
									ref={canvasRef}
									className="cursor-crosshair"
									onClick={handleCanvasClick}
									style={{
										cursor: isPositioning ? 'crosshair' : 'default',
									}}
								/>
							</div>
							{isPositioning && selectedField && (
								<div className="mt-2 text-sm text-blue-600">
									點擊模板上方的位置來設定「{FIELD_LABELS[selectedField]}」欄位
								</div>
							)}
						</div>
					</div>

					<div>
						<div className="bg-white border rounded p-4">
							<div className="mb-3 text-sm font-semibold">欄位設定</div>
							<div className="space-y-2">
								{Object.keys(FIELD_LABELS).map((fieldKey) => {
									const mapping =
										template.data.mapping[
											fieldKey as keyof typeof template.data.mapping
										]
									return (
										<div
											key={fieldKey}
											className="border rounded p-2 hover:bg-gray-50 cursor-pointer"
											onClick={() => handleFieldClick(fieldKey)}
										>
											<div className="text-sm font-medium">
												{FIELD_LABELS[fieldKey]}
											</div>
											{mapping ? (
												<div className="text-xs text-gray-600 mt-1">
													位置：({mapping.x}, {mapping.y}) 頁面：{mapping.page}
												</div>
											) : (
												<div className="text-xs text-gray-400 mt-1">未設定</div>
											)}
										</div>
									)
								})}
							</div>

							<div className="mt-4 pt-4 border-t">
								<div className="text-xs text-gray-600 mb-2">欄位屬性</div>
								{selectedField && template.data.mapping[selectedField as keyof typeof template.data.mapping] && (
									<div className="space-y-2">
										<label className="block text-xs">
											<div className="text-gray-600 mb-1">字體大小</div>
											<input
												type="number"
												className="border rounded px-2 py-1 w-full"
												value={
													template.data.mapping[
														selectedField as keyof typeof template.data.mapping
													]?.size || 12
												}
												onChange={(e) => {
													const newMapping = {
														...template.data.mapping,
														[selectedField]: {
															...template.data.mapping[
																selectedField as keyof typeof template.data.mapping
															]!,
															size: Number(e.target.value),
														},
													}
													saveMappingMutation.mutate(newMapping)
												}}
											/>
										</label>
									</div>
								)}
							</div>
						</div>
					</div>
				</div>
			)}

			{!template?.data && !isLoading && (
				<div className="bg-white border rounded p-8 text-center">
					<p className="text-gray-600 mb-4">尚未上傳 PDF 模板</p>
					<label className="inline-block border rounded px-4 py-2 bg-blue-500 text-white cursor-pointer hover:bg-blue-600">
						<span>上傳第一個模板</span>
						<input
							type="file"
							accept=".pdf"
							className="hidden"
							onChange={handleFileUpload}
						/>
					</label>
				</div>
			)}
		</div>
	)
}
