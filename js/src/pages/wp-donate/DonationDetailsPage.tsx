import { useMemo, useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { axios } from '@/api'
import { KEBAB } from '@/utils'

type DonationRow = {
	id: number
	donation_no: string
	donor_name: string
	donor_email: string
	amount: number
	donation_date: string
	status: string
	tax_id?: string | null
	id_number?: string | null
	interaction_method?: string | null
	need_receipt?: string | null
	anonymous_credit?: string | null
	mobile_phone?: string | null
	upload_tax_bureau?: string | null
	join_member?: string | null
	gender?: string | null
	birthday?: string | null
	contact_address?: string | null
	occupation?: string | null
	marital_status?: string | null
	identity?: string | null
	payment?: {
		trade_no?: string | null
		payment_type?: string | null
		status?: string | null
		failure_reason?: string | null
	} | null
	receipt?: {
		receipt_no?: string | null
		status?: string | null
		sent_at?: string | null
		pdf_url?: string | null
	} | null
}

type DonationsResponse = {
	data: DonationRow[]
	total: number
	page: number
	per_page: number
	total_pages: number
}

const ALL_COLUMNS = [
	'donation_no',
	'donor_name',
	'donor_email',
	'amount',
	'donation_date',
	'status',
	'trade_no',
	'payment_type',
	'receipt_sent',
	'receipt_no',
	'tax_id',
	'id_number',
	'interaction_method',
	'need_receipt',
	'anonymous_credit',
	'mobile_phone',
	'upload_tax_bureau',
	'join_member',
	'gender',
	'birthday',
	'contact_address',
	'occupation',
	'marital_status',
	'identity',
] as const

type ColumnKey = (typeof ALL_COLUMNS)[number]

/** 欄位中文對應 */
const COLUMN_LABELS: Record<ColumnKey, string> = {
	donation_no: '捐款編號',
	donor_name: '捐款人姓名',
	donor_email: 'Email',
	amount: '捐款金額',
	donation_date: '捐款日期',
	status: '付款狀態',
	trade_no: '藍新交易序號',
	payment_type: '付款方式',
	receipt_sent: '收據已寄送',
	receipt_no: '收據編號',
	tax_id: '收據抬頭',
	id_number: '身分證字號/統一編號',
	interaction_method: '互動方式',
	need_receipt: '是否需要捐款收據',
	anonymous_credit: '徵信匿名',
	mobile_phone: '行動電話',
	upload_tax_bureau: '是否上傳國稅局',
	join_member: '是否加入會員',
	gender: '性別',
	birthday: '生日',
	contact_address: '聯絡地址',
	occupation: '職業',
	marital_status: '婚姻狀態',
	identity: '身分',
}

export default function DonationDetailsPage() {
	const [page, setPage] = useState(1)
	const [perPage] = useState(20)

	const [dateFrom, setDateFrom] = useState('')
	const [dateTo, setDateTo] = useState('')
	const [amountMin, setAmountMin] = useState('')
	const [amountMax, setAmountMax] = useState('')
	const [status, setStatus] = useState('')
	const [donorName, setDonorName] = useState('')
	const [donorEmail, setDonorEmail] = useState('')

	const [selectedIds, setSelectedIds] = useState<number[]>([])
	const [exportColumns, setExportColumns] = useState<ColumnKey[]>([...ALL_COLUMNS])

	const params = useMemo(() => {
		const p: Record<string, any> = {
			page,
			per_page: perPage,
		}
		if (dateFrom) p.date_from = dateFrom
		if (dateTo) p.date_to = dateTo
		if (amountMin) p.amount_min = Number(amountMin)
		if (amountMax) p.amount_max = Number(amountMax)
		if (status) p.status = status
		if (donorName) p.donor_name = donorName
		if (donorEmail) p.donor_email = donorEmail
		return p
	}, [page, perPage, dateFrom, dateTo, amountMin, amountMax, status, donorName, donorEmail])

	const { data, isLoading, error } = useQuery({
		queryKey: ['wp-donate', 'donations', params],
		queryFn: async () => {
			const res = await axios.get<DonationsResponse>(`/${KEBAB}/v1/donations`, {
				params,
			})
			return res.data
		},
		keepPreviousData: true,
	})

	const toggleSelect = (id: number) => {
		setSelectedIds((prev) =>
			prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
		)
	}

	const toggleSelectAllOnPage = () => {
		if (!data?.data?.length) return
		const ids = data.data.map((d) => d.id)
		const allSelected = ids.every((id) => selectedIds.includes(id))
		setSelectedIds((prev) => {
			if (allSelected) return prev.filter((id) => !ids.includes(id))
			const set = new Set(prev)
			ids.forEach((id) => set.add(id))
			return Array.from(set)
		})
	}

	const downloadCsv = async () => {
		const payload = {
			columns: exportColumns,
			filters: {
				date_from: dateFrom,
				date_to: dateTo,
				amount_min: amountMin ? Number(amountMin) : 0,
				amount_max: amountMax ? Number(amountMax) : 0,
				status,
				donor_name: donorName,
				donor_email: donorEmail,
			},
		}

		const res = await axios.post<{ csv_data: string; filename: string }>(
			`/${KEBAB}/v1/donations/export`,
			payload,
		)

		const blob = new Blob([res.data.csv_data], { type: 'text/csv;charset=utf-8;' })
		const url = URL.createObjectURL(blob)
		const a = document.createElement('a')
		a.href = url
		a.download = res.data.filename || 'donations.csv'
		a.click()
		URL.revokeObjectURL(url)
	}

	const queryClient = useQueryClient()

	const generatePdfMutation = useMutation({
		mutationFn: async (donationId: number) => {
			const res = await axios.post(`/${KEBAB}/v1/donations/${donationId}/generate-pdf`)
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'donations'] })
			window.alert('PDF 已生成')
		},
		onError: (err: any) => {
			window.alert('PDF 生成失敗：' + (err?.response?.data?.message || err.message))
		},
	})

	const sendReceiptMutation = useMutation({
		mutationFn: async ({ donationId, email }: { donationId: number; email?: string }) => {
			const res = await axios.post(`/${KEBAB}/v1/donations/${donationId}/send-receipt`, {
				email,
			})
			return res.data
		},
		onSuccess: () => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'donations'] })
			window.alert('收據已發送')
		},
		onError: (err: any) => {
			window.alert('發送失敗：' + (err?.response?.data?.message || err.message))
		},
	})


	const handleGeneratePdf = (donationId: number) => {
		if (window.confirm('確定要生成 PDF 收據嗎？')) {
			generatePdfMutation.mutate(donationId)
		}
	}

	const handleSendReceipt = (donationId: number, defaultEmail?: string) => {
		const email = window.prompt('收件人 Email（留空使用預設）：', defaultEmail || '')
		if (email === null) return
		sendReceiptMutation.mutate({ donationId, email: email || undefined })
	}


	const batchEmail = async () => {
		const subject = window.prompt('批次寄信主旨：') || ''
		if (!subject) return
		const message = window.prompt('批次寄信內容（可用 {donor_name} 等占位符）：') || ''
		if (!message) return

		try {
			await axios.post(`/${KEBAB}/v1/donations/batch-email`, {
				donation_ids: selectedIds,
				subject,
				message,
			})
			window.alert('已送出批次寄信請求')
		} catch (err: any) {
			window.alert('批次寄信失敗：' + (err?.response?.data?.message || err.message))
		}
	}

	const getErrorMessage = (err: unknown): string => {
		if (err instanceof Error) return err.message
		return String(err)
	}

	return (
		<div className="p-4">
			<div className="flex items-center justify-between mb-4">
				<div>
					<h2 className="text-xl font-semibold">捐款明細表</h2>
					<p className="text-sm text-gray-600">支援篩選 / CSV 匯出 / 批次寄信</p>
				</div>

				<div className="flex gap-2">
					<button
						type="button"
						className="border rounded px-3 py-1 bg-white"
						onClick={downloadCsv}
					>
						匯出 CSV
					</button>
					<button
						type="button"
						className="border rounded px-3 py-1 bg-white"
						disabled={!selectedIds.length}
						onClick={batchEmail}
					>
						批次寄信（{selectedIds.length}）
					</button>
				</div>
			</div>

			<div className="bg-white border rounded p-3 mb-4">
				<div className="grid grid-cols-2 md:grid-cols-4 gap-3">
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">開始日期</div>
						<input
							type="date"
							className="border rounded px-2 py-1 w-full"
							value={dateFrom}
							onChange={(e) => {
								setPage(1)
								setDateFrom(e.target.value)
							}}
						/>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">結束日期</div>
						<input
							type="date"
							className="border rounded px-2 py-1 w-full"
							value={dateTo}
							onChange={(e) => {
								setPage(1)
								setDateTo(e.target.value)
							}}
						/>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">金額（最小）</div>
						<input
							type="number"
							className="border rounded px-2 py-1 w-full"
							value={amountMin}
							onChange={(e) => {
								setPage(1)
								setAmountMin(e.target.value)
							}}
						/>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">金額（最大）</div>
						<input
							type="number"
							className="border rounded px-2 py-1 w-full"
							value={amountMax}
							onChange={(e) => {
								setPage(1)
								setAmountMax(e.target.value)
							}}
						/>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">付款狀態</div>
						<select
							className="border rounded px-2 py-1 w-full"
							value={status}
							onChange={(e) => {
								setPage(1)
								setStatus(e.target.value)
							}}
						>
							<option value="">全部</option>
							<option value="paid">成功</option>
							<option value="pending">待付款</option>
							<option value="failed">失敗</option>
							<option value="refunded">退款</option>
							<option value="cancelled">取消</option>
						</select>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">捐款人姓名</div>
						<input
							type="text"
							className="border rounded px-2 py-1 w-full"
							value={donorName}
							onChange={(e) => {
								setPage(1)
								setDonorName(e.target.value)
							}}
						/>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">Email</div>
						<input
							type="text"
							className="border rounded px-2 py-1 w-full"
							value={donorEmail}
							onChange={(e) => {
								setPage(1)
								setDonorEmail(e.target.value)
							}}
						/>
					</label>
					<div className="text-sm col-span-2 md:col-span-4">
						<div className="text-xs text-gray-600 mb-1">匯出欄位</div>
						<div className="flex flex-wrap gap-2">
							{ALL_COLUMNS.map((col) => (
								<label key={col} className="text-xs inline-flex items-center gap-1">
									<input
										type="checkbox"
										checked={exportColumns.includes(col)}
										onChange={() =>
											setExportColumns((prev) =>
												prev.includes(col)
													? prev.filter((x) => x !== col)
													: [...prev, col],
											)
										}
									/>
									{COLUMN_LABELS[col]}
								</label>
							))}
						</div>
					</div>
				</div>
			</div>

			{isLoading && <div className="text-sm text-gray-600">載入中…</div>}
			{error != null && (
				<div className="text-sm text-red-600">
					載入失敗：{getErrorMessage(error)}
				</div>
			)}

			{data && (
				<>
					<div className="bg-white border rounded overflow-auto">
						<table className="min-w-[2800px] w-full text-sm" style={{ whiteSpace: 'nowrap' }}>
							<thead className="bg-gray-50">
								<tr>
									<th className="p-2 text-left">
										<input
											type="checkbox"
											onChange={toggleSelectAllOnPage}
											checked={
												!!data.data.length &&
												data.data.every((d) => selectedIds.includes(d.id))
											}
										/>
									</th>
									<th className="p-2 text-left">捐款編號</th>
									<th className="p-2 text-left">姓名</th>
									<th className="p-2 text-left">Email</th>
									<th className="p-2 text-right">金額</th>
									<th className="p-2 text-left">捐款日期</th>
									<th className="p-2 text-left">狀態</th>
									<th className="p-2 text-left">交易序號</th>
									<th className="p-2 text-left">付款方式</th>
									<th className="p-2 text-left">收據抬頭</th>
									<th className="p-2 text-left">身分證字號/統編</th>
									<th className="p-2 text-left">互動方式</th>
									<th className="p-2 text-left">需要收據</th>
									<th className="p-2 text-left">徵信匿名</th>
									<th className="p-2 text-left">行動電話</th>
									<th className="p-2 text-left">上傳國稅局</th>
									<th className="p-2 text-left">加入會員</th>
									<th className="p-2 text-left">性別</th>
									<th className="p-2 text-left">生日</th>
									<th className="p-2 text-left">聯絡地址</th>
									<th className="p-2 text-left">職業</th>
									<th className="p-2 text-left">婚姻狀態</th>
									<th className="p-2 text-left">身分</th>
									<th className="p-2 text-left">收據</th>
									<th className="p-2 text-left">操作</th>
								</tr>
							</thead>
							<tbody>
								{data.data.map((d) => (
									<tr key={d.id} className="border-t">
										<td className="p-2">
											<input
												type="checkbox"
												checked={selectedIds.includes(d.id)}
												onChange={() => toggleSelect(d.id)}
											/>
										</td>
										<td className="p-2 font-mono">{d.donation_no}</td>
										<td className="p-2">{d.donor_name}</td>
										<td className="p-2">{d.donor_email}</td>
										<td className="p-2 text-right">
											NT$ {Number(d.amount || 0).toLocaleString()}
										</td>
										<td className="p-2">{d.donation_date}</td>
										<td className="p-2">
											<span
												className={`px-2 py-1 rounded text-xs ${
													d.status === 'paid'
														? 'bg-green-100 text-green-800'
														: d.status === 'failed'
															? 'bg-red-100 text-red-800'
															: d.status === 'pending'
																? 'bg-yellow-100 text-yellow-800'
																: 'bg-gray-100 text-gray-800'
												}`}
											>
												{d.status === 'paid'
													? '成功'
													: d.status === 'failed'
														? '失敗'
														: d.status === 'pending'
															? '待付款'
															: d.status}
											</span>
										</td>
										<td className="p-2 font-mono text-xs">
											{d.payment?.trade_no || '-'}
										</td>
										<td className="p-2">{d.payment?.payment_type || '-'}</td>
										<td className="p-2">{d.tax_id || '-'}</td>
										<td className="p-2">{d.id_number || '-'}</td>
										<td className="p-2">{d.interaction_method || '-'}</td>
										<td className="p-2">{d.need_receipt || '-'}</td>
										<td className="p-2">{d.anonymous_credit || '-'}</td>
										<td className="p-2">{d.mobile_phone || '-'}</td>
										<td className="p-2">{d.upload_tax_bureau || '-'}</td>
										<td className="p-2">{d.join_member || '-'}</td>
										<td className="p-2">{d.gender || '-'}</td>
										<td className="p-2">{d.birthday || '-'}</td>
										<td className="p-2">{d.contact_address || '-'}</td>
										<td className="p-2">{d.occupation || '-'}</td>
										<td className="p-2">{d.marital_status || '-'}</td>
										<td className="p-2">{d.identity || '-'}</td>
										<td className="p-2">
											<div className="flex items-center gap-1">
												<span
													className={
														d.receipt?.sent_at
															? 'text-green-600'
															: d.receipt?.status === 'generation_failed'
																? 'text-red-600'
																: 'text-gray-400'
													}
												>
													{d.receipt?.sent_at ? '✔' : '✖'}
												</span>
												{d.receipt?.receipt_no && d.receipt?.pdf_url ? (
													<a
														href={d.receipt.pdf_url}
														target="_blank"
														rel="noopener noreferrer"
														className="text-xs text-blue-600 hover:text-blue-800 underline"
														title="點擊新分頁查看收據 PDF"
													>
														{d.receipt.receipt_no}
													</a>
												) : (
													<span className="text-xs">
														{d.receipt?.receipt_no || '-'}
													</span>
												)}
											</div>
										</td>
										<td className="p-2">
											<div className="flex gap-1 flex-nowrap">
												<button
													type="button"
													className="text-xs border rounded px-2 py-1 bg-white hover:bg-gray-50"
													onClick={() => handleSendReceipt(d.id, d.donor_email)}
													disabled={sendReceiptMutation.isLoading || !d.receipt?.pdf_url}
													title={!d.receipt?.pdf_url ? '請先生成 PDF' : ''}
												>
													發送
												</button>
												<button
													type="button"
													className="text-xs border rounded px-2 py-1 bg-white hover:bg-gray-50"
													onClick={() => handleGeneratePdf(d.id)}
													disabled={generatePdfMutation.isLoading}
												>
													{d.receipt?.pdf_url ? '重新生成' : '生成 PDF'}
												</button>
											</div>
										</td>
									</tr>
								))}
							</tbody>
						</table>
					</div>

					<div className="flex items-center justify-between mt-3 text-sm">
						<div className="text-gray-600">
							共 {data.total.toLocaleString()} 筆，第 {data.page}/{data.total_pages} 頁
						</div>
						<div className="flex gap-2">
							<button
								type="button"
								className="border rounded px-3 py-1 bg-white"
								disabled={page <= 1}
								onClick={() => setPage((p) => Math.max(1, p - 1))}
							>
								上一頁
							</button>
							<button
								type="button"
								className="border rounded px-3 py-1 bg-white"
								disabled={page >= data.total_pages}
								onClick={() => setPage((p) => p + 1)}
							>
								下一頁
							</button>
						</div>
					</div>
				</>
			)}
		</div>
	)
}
