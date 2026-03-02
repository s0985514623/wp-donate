import { useState } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { axios } from '@/api'
import { KEBAB } from '@/utils'

type SubscriptionRow = {
	id: number
	subscription_no: string
	period_no: string | null
	mer_order_no: string
	donor_name: string
	donor_email: string
	amount: number
	period_type: string
	period_point: string
	period_times: number
	executed_times: number
	status: string
	created_at: string
}

type SubscriptionsResponse = {
	data: SubscriptionRow[]
	total: number
	page: number
	per_page: number
	total_pages: number
}

const STATUS_LABELS: Record<string, string> = {
	pending: '待啟用',
	active: '扣款中',
	suspended: '已暫停',
	terminated: '已終止',
	expired: '已到期',
}

const STATUS_COLORS: Record<string, string> = {
	pending: 'bg-yellow-100 text-yellow-800',
	active: 'bg-green-100 text-green-800',
	suspended: 'bg-orange-100 text-orange-800',
	terminated: 'bg-red-100 text-red-800',
	expired: 'bg-gray-100 text-gray-600',
}

const PERIOD_TYPE_LABELS: Record<string, string> = {
	D: '每日',
	W: '每週',
	M: '每月',
	Y: '每年',
}

export default function SubscriptionListPage() {
	const queryClient = useQueryClient()
	const [page, setPage] = useState(1)
	const [perPage] = useState(20)
	const [statusFilter, setStatusFilter] = useState('')
	const [nameFilter, setNameFilter] = useState('')

	const { data, isLoading, error } = useQuery({
		queryKey: ['wp-donate', 'subscriptions', { page, perPage, statusFilter, nameFilter }],
		queryFn: async () => {
			const params: Record<string, string | number> = { page, per_page: perPage }
			if (statusFilter) params.status = statusFilter
			if (nameFilter) params.donor_name = nameFilter
			const res = await axios.get<SubscriptionsResponse>(`/${KEBAB}/v1/subscriptions`, { params })
			return res.data
		},
	})

	const [localOnlyRetry, setLocalOnlyRetry] = useState<{ id: number; alterType: string; label: string } | null>(null)

	const alterMutation = useMutation({
		mutationFn: async ({ id, alterType, localOnly }: { id: number; alterType: string; localOnly?: boolean }) => {
			const res = await axios.post(`/${KEBAB}/v1/subscriptions/${id}/alter-status`, {
				alter_type: alterType,
				local_only: localOnly ?? false,
			})
			return res.data
		},
		onSuccess: (data, variables) => {
			queryClient.invalidateQueries({ queryKey: ['wp-donate', 'subscriptions'] })
			setLocalOnlyRetry(null)
		},
		onError: (err: any, variables) => {
			const data = err?.response?.data
			if (data?.local_only_allowed && variables.alterType !== 'terminate') {
				const labels: Record<string, string> = { suspend: '暫停', restart: '恢復' }
				setLocalOnlyRetry({
					id: variables.id,
					alterType: variables.alterType,
					label: labels[variables.alterType] ?? variables.alterType,
				})
			} else {
				setLocalOnlyRetry(null)
			}
		},
	})

	const handleAlter = (id: number, alterType: string, label: string, forceLocalOnly = false) => {
		if (!forceLocalOnly && !confirm(`確定要${label}此訂閱嗎？`)) return
		alterMutation.mutate({ id, alterType, localOnly: forceLocalOnly })
	}

	const rows = data?.data ?? []
	const totalPages = data?.total_pages ?? 1

	return (
		<div className="p-4">
			<div className="flex items-center justify-between mb-4">
				<h2 className="text-xl font-semibold">定期定額管理</h2>
				<div className="flex gap-2 items-end">
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">狀態</div>
						<select
							className="border rounded px-2 py-1"
							value={statusFilter}
							onChange={(e) => { setStatusFilter(e.target.value); setPage(1) }}
						>
							<option value="">全部</option>
							<option value="pending">待啟用</option>
							<option value="active">扣款中</option>
							<option value="suspended">已暫停</option>
							<option value="terminated">已終止</option>
							<option value="expired">已到期</option>
						</select>
					</label>
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">捐款人</div>
						<input
							type="text"
							className="border rounded px-2 py-1"
							placeholder="姓名搜尋"
							value={nameFilter}
							onChange={(e) => { setNameFilter(e.target.value); setPage(1) }}
						/>
					</label>
				</div>
			</div>

			{isLoading && <div className="text-sm text-gray-600">載入中…</div>}
			{error && <div className="text-sm text-red-600">載入失敗：{String((error as any)?.message || error)}</div>}

			{!isLoading && (
				<div className="overflow-x-auto">
					<table className="min-w-full text-sm border">
						<thead className="bg-gray-50">
							<tr>
								<th className="border px-3 py-2 text-left">訂閱編號</th>
								<th className="border px-3 py-2 text-left">委託單號</th>
								<th className="border px-3 py-2 text-left">捐款人</th>
								<th className="border px-3 py-2 text-right">金額</th>
								<th className="border px-3 py-2 text-center">頻率</th>
								<th className="border px-3 py-2 text-center">已執行/總期數</th>
								<th className="border px-3 py-2 text-center">狀態</th>
								<th className="border px-3 py-2 text-left">建立日期</th>
								<th className="border px-3 py-2 text-center">操作</th>
							</tr>
						</thead>
						<tbody>
							{rows.length === 0 && (
								<tr><td colSpan={9} className="border px-3 py-6 text-center text-gray-400">無資料</td></tr>
							)}
							{rows.map((r) => (
								<tr key={r.id} className="hover:bg-gray-50">
									<td className="border px-3 py-2 font-mono text-xs">{r.subscription_no}</td>
									<td className="border px-3 py-2 font-mono text-xs">{r.period_no || '-'}</td>
									<td className="border px-3 py-2">
										<div>{r.donor_name}</div>
										<div className="text-xs text-gray-400">{r.donor_email}</div>
									</td>
									<td className="border px-3 py-2 text-right font-mono">{r.amount.toLocaleString()}</td>
									<td className="border px-3 py-2 text-center">
										{PERIOD_TYPE_LABELS[r.period_type] || r.period_type}
										<span className="text-xs text-gray-400 ml-1">({r.period_point}日)</span>
									</td>
									<td className="border px-3 py-2 text-center">
										{r.executed_times}/{r.period_times === 0 ? '∞' : r.period_times}
									</td>
									<td className="border px-3 py-2 text-center">
										<span className={`inline-block px-2 py-0.5 rounded text-xs font-medium ${STATUS_COLORS[r.status] || ''}`}>
											{STATUS_LABELS[r.status] || r.status}
										</span>
									</td>
									<td className="border px-3 py-2 text-xs">{r.created_at?.slice(0, 10)}</td>
									<td className="border px-3 py-2 text-center">
										<div className="flex gap-1 justify-center flex-wrap">
											{r.status === 'active' && (
												<>
													<button
														className="px-2 py-0.5 text-xs bg-orange-500 text-white rounded hover:bg-orange-600 disabled:opacity-50"
														onClick={() => handleAlter(r.id, 'suspend', '暫停')}
														disabled={alterMutation.isPending}
													>暫停</button>
													<button
														className="px-2 py-0.5 text-xs bg-red-500 text-white rounded hover:bg-red-600 disabled:opacity-50"
														onClick={() => handleAlter(r.id, 'terminate', '終止')}
														disabled={alterMutation.isPending}
													>終止</button>
												</>
											)}
											{r.status === 'suspended' && (
												<>
													<button
														className="px-2 py-0.5 text-xs bg-green-500 text-white rounded hover:bg-green-600 disabled:opacity-50"
														onClick={() => handleAlter(r.id, 'restart', '恢復')}
														disabled={alterMutation.isPending}
													>恢復</button>
													<button
														className="px-2 py-0.5 text-xs bg-red-500 text-white rounded hover:bg-red-600 disabled:opacity-50"
														onClick={() => handleAlter(r.id, 'terminate', '終止')}
														disabled={alterMutation.isPending}
													>終止</button>
												</>
											)}
											{(r.status === 'pending' || r.status === 'terminated' || r.status === 'expired') && (
												<span className="text-xs text-gray-400">-</span>
											)}
										</div>
									</td>
								</tr>
							))}
						</tbody>
					</table>
				</div>
			)}

			{totalPages > 1 && (
				<div className="flex items-center justify-between mt-4">
					<div className="text-sm text-gray-600">
						共 {data?.total ?? 0} 筆，第 {page}/{totalPages} 頁
					</div>
					<div className="flex gap-1">
						<button
							className="px-3 py-1 text-sm border rounded disabled:opacity-40"
							disabled={page <= 1}
							onClick={() => setPage(page - 1)}
						>上一頁</button>
						<button
							className="px-3 py-1 text-sm border rounded disabled:opacity-40"
							disabled={page >= totalPages}
							onClick={() => setPage(page + 1)}
						>下一頁</button>
					</div>
				</div>
			)}

			{alterMutation.isError && (
				<div className="mt-2 p-2 bg-red-50 text-red-600 text-sm rounded">
					<div>操作失敗：{String((alterMutation.error as any)?.response?.data?.message || alterMutation.error?.message || '未知錯誤')}</div>
					{localOnlyRetry && (
						<button
							type="button"
							className="mt-2 px-3 py-1 text-sm bg-amber-500 text-white rounded hover:bg-amber-600"
							onClick={() => handleAlter(localOnlyRetry.id, localOnlyRetry.alterType, localOnlyRetry.label, true)}
							disabled={alterMutation.isPending}
						>
							僅更新本系統狀態
						</button>
					)}
				</div>
			)}
		</div>
	)
}
