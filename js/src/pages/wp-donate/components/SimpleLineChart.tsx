type Point = {
	label: string
	value: number
}

type Props = {
	title: string
	points: Point[]
	height?: number
}

export default function SimpleLineChart({ title, points, height = 200 }: Props) {
	const width = 600
	const padding = { top: 20, right: 20, bottom: 30, left: 40 }

	const values = points.map((p) => p.value)
	const max = Math.max(1, ...values)
	const min = Math.min(0, ...values)
	const range = max - min || 1

	const chartWidth = width - padding.left - padding.right
	const chartHeight = height - padding.top - padding.bottom

	const xStep = points.length > 1 ? chartWidth / (points.length - 1) : 0
	const yScale = (v: number) => {
		return padding.top + chartHeight - ((v - min) / range) * chartHeight
	}

	const pathData = points
		.map((p, i) => {
			const x = padding.left + i * xStep
			const y = yScale(p.value)
			return `${i === 0 ? 'M' : 'L'} ${x} ${y}`
		})
		.join(' ')

	// Y-axis labels
	const yTicks = 5
	const yTickValues: number[] = []
	for (let i = 0; i <= yTicks; i++) {
		yTickValues.push(min + (range * i) / yTicks)
	}

	return (
		<div className="bg-white border rounded p-4">
			<div className="flex items-baseline justify-between mb-2">
				<div className="font-semibold">{title}</div>
				<div className="text-xs text-gray-500">
					{points.length ? `${points[0].label} ~ ${points[points.length - 1].label}` : ''}
				</div>
			</div>

			<svg viewBox={`0 0 ${width} ${height}`} className="w-full">
				{/* Y-axis grid lines */}
				{yTickValues.map((tick, i) => {
					const y = yScale(tick)
					return (
						<g key={i}>
							<line
								x1={padding.left}
								y1={y}
								x2={width - padding.right}
								y2={y}
								stroke="#e5e7eb"
								strokeWidth="1"
								strokeDasharray="2,2"
							/>
							<text
								x={padding.left - 5}
								y={y + 4}
								textAnchor="end"
								fontSize="10"
								fill="#6b7280"
							>
								{typeof tick === 'number' && tick % 1 === 0
									? tick.toLocaleString()
									: tick.toFixed(1)}
							</text>
						</g>
					)
				})}

				{/* X-axis labels */}
				{points.map((p, i) => {
					const x = padding.left + i * xStep
					return (
						<text
							key={i}
							x={x}
							y={height - padding.bottom + 15}
							textAnchor="middle"
							fontSize="10"
							fill="#6b7280"
							transform={`rotate(-45 ${x} ${height - padding.bottom + 15})`}
						>
							{p.label}
						</text>
					)
				})}

				{/* Line path */}
				<path
					d={pathData}
					fill="none"
					stroke="#3b82f6"
					strokeWidth="2"
					strokeLinecap="round"
					strokeLinejoin="round"
				/>

				{/* Data points */}
				{points.map((p, i) => {
					const x = padding.left + i * xStep
					const y = yScale(p.value)
					return (
						<circle
							key={i}
							cx={x}
							cy={y}
							r="4"
							fill="#3b82f6"
							stroke="white"
							strokeWidth="2"
						/>
					)
				})}
			</svg>
		</div>
	)
}

