import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { axios } from '@/api'
import { KEBAB } from '@/utils'
import SimpleLineChart from './components/SimpleLineChart'

type ReportSummary = {
	total_amount: number
	total_count: number
	unique_donors: number
	avg_amount: number
}

type ReportItemDaily = {
	date: string
	total_amount: number
	count: number
	unique_donors: number
	avg_amount: number
}

type ReportItemWeekly = {
	week: string
	total_amount: number
	count: number
	unique_donors: number
	avg_amount: number
}

type ReportItemMonthly = {
	month: string
	total_amount: number
	count: number
	unique_donors: number
	avg_amount: number
}

type ReportsResponse = {
	summary: ReportSummary
	daily: ReportItemDaily[]
	weekly: ReportItemWeekly[]
	monthly: ReportItemMonthly[]
}

export default function ReportsPage() {
	const [period, setPeriod] = useState<'daily' | 'weekly' | 'monthly' | 'custom'>(
		'daily',
	)
	const [dateFrom, setDateFrom] = useState('')
	const [dateTo, setDateTo] = useState('')

	const params = useMemo(() => {
		const p: Record<string, string> = { period }
		if (period === 'custom') {
			if (dateFrom) p.date_from = dateFrom
			if (dateTo) p.date_to = dateTo
		}
		return p
	}, [period, dateFrom, dateTo])

	const { data, isLoading, error } = useQuery({
		queryKey: ['wp-donate', 'reports', params],
		queryFn: async () => {
			const res = await axios.get<ReportsResponse>(`/${KEBAB}/v1/reports/data`, {
				params,
			})
			return res.data
		},
	})

	const series = useMemo(() => {
		if (!data) return []
		if (period === 'weekly') return data.weekly.map((x) => ({ label: x.week, ...x }))
		if (period === 'monthly')
			return data.monthly.map((x) => ({ label: x.month, ...x }))
		return data.daily.map((x) => ({ label: x.date, ...x }))
	}, [data, period])

	return (
		<div className="p-4">
			<div className="flex items-center justify-between mb-4">
				<div>
					<h2 className="text-xl font-semibold">捐款報表</h2>
					<p className="text-sm text-gray-600">總金額 / 筆數 / 人數 / 平均</p>
				</div>

				<div className="flex gap-2 items-end">
					<label className="text-sm">
						<div className="text-xs text-gray-600 mb-1">區間</div>
						<select
							className="border rounded px-2 py-1"
							value={period}
							onChange={(e) =>
								setPeriod(e.target.value as 'daily' | 'weekly' | 'monthly' | 'custom')
							}
						>
							<option value="daily">每日（近 7 天）</option>
							<option value="weekly">每週（近 4 週）</option>
							<option value="monthly">每月（近 12 月）</option>
							<option value="custom">自訂</option>
						</select>
					</label>

					{period === 'custom' && (
						<>
							<label className="text-sm">
								<div className="text-xs text-gray-600 mb-1">開始</div>
								<input
									type="date"
									className="border rounded px-2 py-1"
									value={dateFrom}
									onChange={(e) => setDateFrom(e.target.value)}
								/>
							</label>
							<label className="text-sm">
								<div className="text-xs text-gray-600 mb-1">結束</div>
								<input
									type="date"
									className="border rounded px-2 py-1"
									value={dateTo}
									onChange={(e) => setDateTo(e.target.value)}
								/>
							</label>
						</>
					)}
				</div>
			</div>

			{isLoading && <div className="text-sm text-gray-600">載入中…</div>}
			{error && (
				<div className="text-sm text-red-600">
					載入失敗：{String((error as any)?.message || error)}
				</div>
			)}

			{data && (
				<>
					<div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
						<div className="bg-white border rounded p-3">
							<div className="text-xs text-gray-600">總金額</div>
							<div className="text-lg font-semibold">
								NT$ {data.summary.total_amount.toLocaleString()}
							</div>
						</div>
						<div className="bg-white border rounded p-3">
							<div className="text-xs text-gray-600">筆數</div>
							<div className="text-lg font-semibold">
								{data.summary.total_count.toLocaleString()}
							</div>
						</div>
						<div className="bg-white border rounded p-3">
							<div className="text-xs text-gray-600">人數（Email 去重）</div>
							<div className="text-lg font-semibold">
								{data.summary.unique_donors.toLocaleString()}
							</div>
						</div>
						<div className="bg-white border rounded p-3">
							<div className="text-xs text-gray-600">平均捐款</div>
							<div className="text-lg font-semibold">
								NT$ {data.summary.avg_amount.toLocaleString()}
							</div>
						</div>
					</div>

					<div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
						<SimpleLineChart
							title="總金額"
							points={series.map((s) => ({ label: s.label, value: s.total_amount }))}
						/>
						<SimpleLineChart
							title="筆數"
							points={series.map((s) => ({ label: s.label, value: s.count }))}
						/>
						<SimpleLineChart
							title="人數"
							points={series.map((s) => ({ label: s.label, value: s.unique_donors }))}
						/>
						<SimpleLineChart
							title="平均捐款"
							points={series.map((s) => ({ label: s.label, value: s.avg_amount }))}
						/>
					</div>
				</>
			)}
		</div>
	)
}

