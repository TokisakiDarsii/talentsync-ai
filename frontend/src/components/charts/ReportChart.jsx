import { Bar, BarChart, CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'

// Colors come from the theme variables, so charts follow light and dark mode.
const COLORS = ['var(--color-brand-500)', 'var(--color-blue-400)', 'var(--color-green-500)', 'var(--color-amber-500)']
const axis = { fontSize: 12, fill: 'var(--color-slate-500)' }
const tooltipStyle = {
  background: 'var(--color-surface)',
  border: '1px solid var(--color-slate-200)',
  borderRadius: 8,
  color: 'var(--color-slate-800)',
  fontSize: 12,
}
const short = (value) => (String(value).length > 22 ? `${String(value).slice(0, 21)}...` : value)

// `label` is the accessible description. Every chart has its data in a table next to it.
export default function ReportChart({ kind, data, x, series, label }) {
  const hasData = data.some((row) => series.some((s) => Number(row[s.key]) > 0))
  if (!hasData) {
    return <p className="py-10 text-center text-sm text-slate-500">No data to chart yet.</p>
  }

  const multi = series.length > 1
  const height = kind === 'line' ? 300 : Math.max(240, data.length * (series.length * 18 + 14) + 50)

  return (
    <div role="img" aria-label={label} style={{ height }} className="w-full">
      <ResponsiveContainer width="100%" height="100%">
        {kind === 'line' ? (
          <LineChart data={data} margin={{ top: 8, right: 16, bottom: 8, left: 0 }}>
            <CartesianGrid stroke="var(--color-slate-200)" strokeDasharray="3 3" vertical={false} />
            <XAxis dataKey={x} tick={axis} stroke="var(--color-slate-300)" />
            <YAxis allowDecimals={false} tick={axis} stroke="var(--color-slate-300)" />
            <Tooltip contentStyle={tooltipStyle} />
            {multi && <Legend />}
            {series.map((s, i) => (
              <Line key={s.key} type="monotone" dataKey={s.key} name={s.label} stroke={COLORS[i % COLORS.length]} strokeWidth={2} dot={{ r: 3 }} />
            ))}
          </LineChart>
        ) : (
          <BarChart data={data} layout="vertical" margin={{ top: 8, right: 24, bottom: 8, left: 8 }}>
            <CartesianGrid stroke="var(--color-slate-200)" strokeDasharray="3 3" horizontal={false} />
            <XAxis type="number" allowDecimals={false} tick={axis} stroke="var(--color-slate-300)" />
            <YAxis type="category" dataKey={x} width={150} tick={axis} stroke="var(--color-slate-300)" tickFormatter={short} />
            <Tooltip contentStyle={tooltipStyle} cursor={{ fill: 'var(--color-slate-100)' }} />
            {multi && <Legend />}
            {series.map((s, i) => (
              <Bar key={s.key} dataKey={s.key} name={s.label} fill={COLORS[i % COLORS.length]} radius={[0, 4, 4, 0]} />
            ))}
          </BarChart>
        )}
      </ResponsiveContainer>
    </div>
  )
}