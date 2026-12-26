export const MONTH_OPTIONS = [3, 6, 12]

// Table and CSV columns come from the API; only the chart setup lives here.
export const REPORTS = [
  {
    type: 'applications-per-job',
    title: 'Applications per job',
    description: 'How many applications each job posting received, and how many reached the shortlist or were hired.',
    chart: { kind: 'barh', x: 'job', series: [{ key: 'applications', label: 'Applications' }] },
  },
  {
    type: 'status-distribution',
    title: 'Application status distribution',
    description: 'Where every application currently stands.',
    chart: { kind: 'barh', x: 'label', series: [{ key: 'count', label: 'Applications' }] },
  },
  {
    type: 'monthly-activity',
    title: 'Monthly recruitment activity',
    description: 'Applications received, interviews scheduled and hires made each month.',
    chart: {
      kind: 'line',
      x: 'month',
      series: [
        { key: 'applications', label: 'Applications' },
        { key: 'interviews', label: 'Interviews' },
        { key: 'hires', label: 'Hires' },
      ],
    },
  },
  {
    type: 'conversion',
    title: 'Recruitment conversion',
    description: 'How many applications reached each stage of the process, and the share that moved on from the stage before.',
    chart: { kind: 'barh', x: 'stage', series: [{ key: 'count', label: 'Applications' }] },
  },
  {
    type: 'interviews',
    title: 'Interview statistics',
    description: 'Outcomes of all interviews, including cancelled ones and interviews still waiting for an attendance record.',
    chart: { kind: 'barh', x: 'outcome', series: [{ key: 'count', label: 'Interviews' }] },
  },
  {
    type: 'hiring',
    title: 'Hiring performance',
    description: 'Open positions against hires per job, with the average time from application to hire.',
    chart: { kind: 'barh', x: 'job', series: [{ key: 'fill_rate', label: 'Fill rate (%)' }] },
  },
]

// 'YYYY-MM' keys for the last `count` months, oldest first, ending with the current month.
export function lastMonths(count, now = new Date()) {
  const keys = []
  for (let i = count - 1; i >= 0; i--) {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    keys.push(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`)
  }
  return keys
}

export function formatMonth(key) {
  const [y, m] = key.split('-').map(Number)
  return new Date(y, m - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' })
}

// One decimal place; null when there is nothing to divide by.
export const percent = (part, whole) => (whole ? Math.round((part / whole) * 1000) / 10 : null)

export function formatCell(value, type) {
  if (value === null || value === undefined || value === '') return '-'
  if (type === 'percent') return `${value}%`
  if (type === 'days') return `${value} days`
  if (type === 'number') return Number(value).toLocaleString()
  return String(value)
}