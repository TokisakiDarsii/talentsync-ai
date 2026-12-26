const pad = (n) => String(n).padStart(2, '0')

export const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

export const dateKey = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
export const todayKey = () => dateKey(new Date())

// Local wall-clock time as YYYY-MM-DDTHH:mm (same format the API uses).
export function nowLocal() {
  const d = new Date()
  return `${dateKey(d)}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

// Whole weeks (Sunday to Saturday) covering the month.
export function monthGrid(year, month) {
  const first = new Date(year, month, 1)
  const start = new Date(year, month, 1 - first.getDay())
  const daysInMonth = new Date(year, month + 1, 0).getDate()
  const weekCount = Math.ceil((first.getDay() + daysInMonth) / 7)
  const weeks = []
  for (let w = 0; w < weekCount; w++) {
    const row = []
    for (let d = 0; d < 7; d++) {
      const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + w * 7 + d)
      row.push({ key: dateKey(date), day: date.getDate(), inMonth: date.getMonth() === month })
    }
    weeks.push(row)
  }
  return weeks
}

export function gridRange(year, month) {
  const weeks = monthGrid(year, month)
  return { from: weeks[0][0].key, to: weeks[weeks.length - 1][6].key }
}

export function addMonths(year, month, delta) {
  const d = new Date(year, month + delta, 1)
  return { year: d.getFullYear(), month: d.getMonth() }
}

export const monthLabel = (year, month) =>
  new Date(year, month, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' })

export function formatDay(key) {
  const [y, m, d] = key.split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })
}