import { ChevronLeft, ChevronRight } from 'lucide-react'
import Button from '../ui/Button'
import { WEEKDAYS, addMonths, formatDay, monthGrid, monthLabel, todayKey } from '../../utils/calendar'
import { formatTime } from '../../utils/interviews'

export default function InterviewCalendar({ year, month, interviews, selected, onSelect, onMonthChange, labelOf }) {
  const weeks = monthGrid(year, month)
  const today = todayKey()

  const byDay = {}
  for (const i of interviews) {
    const key = i.start.slice(0, 10)
    if (!byDay[key]) byDay[key] = []
    byDay[key].push(i)
  }

  const go = (delta) => onMonthChange(addMonths(year, month, delta))
  const goToday = () => {
    const t = new Date()
    onMonthChange({ year: t.getFullYear(), month: t.getMonth() })
    onSelect(today)
  }

  return (
    <div className="rounded-xl border border-slate-200 bg-surface shadow-sm">
      <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3">
        <h2 className="text-base font-semibold text-slate-900" aria-live="polite">{monthLabel(year, month)}</h2>
        <div className="flex items-center gap-1">
          <Button variant="ghost" className="px-2" aria-label="Previous month" onClick={() => go(-1)}>
            <ChevronLeft className="h-4 w-4" aria-hidden="true" />
          </Button>
          <Button variant="secondary" onClick={goToday}>Today</Button>
          <Button variant="ghost" className="px-2" aria-label="Next month" onClick={() => go(1)}>
            <ChevronRight className="h-4 w-4" aria-hidden="true" />
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-7 border-b border-slate-200 text-center text-xs font-medium text-slate-500">
        {WEEKDAYS.map((d) => <div key={d} className="py-2">{d}</div>)}
      </div>

      <div className="grid grid-cols-7">
        {weeks.flat().map((cell) => {
          const items = byDay[cell.key] ?? []
          const isSelected = selected === cell.key
          const count = items.length
          return (
            <button
              key={cell.key}
              type="button"
              data-testid={`day-${cell.key}`}
              aria-pressed={isSelected}
              aria-label={`${formatDay(cell.key)}${count ? `, ${count} interview${count === 1 ? '' : 's'}` : ''}`}
              onClick={() => onSelect(cell.key)}
              className={`min-h-16 border-b border-r border-slate-100 p-1.5 text-left align-top sm:min-h-24 ${cell.inMonth ? 'bg-surface' : 'bg-slate-50 text-slate-400'} ${isSelected ? 'ring-2 ring-inset ring-brand-500' : 'hover:bg-slate-50'}`}
            >
              <span className={`inline-grid h-6 w-6 place-items-center rounded-full text-xs font-medium ${cell.key === today ? 'bg-brand-600 text-white' : ''}`}>
                {cell.day}
              </span>
              {count > 0 && (
                <>
                  <span className="mt-1 block text-[11px] font-medium text-brand-700 sm:hidden">
                    {count} interview{count === 1 ? '' : 's'}
                  </span>
                  <span className="mt-1 hidden space-y-0.5 sm:block">
                    {items.slice(0, 2).map((i) => (
                      <span
                        key={i.id}
                        className={`block truncate rounded px-1 text-[11px] ${i.status === 'cancelled' ? 'bg-slate-100 text-slate-500 line-through' : 'bg-brand-50 text-brand-700'}`}
                      >
                        {formatTime(i.start)} {labelOf(i)}
                      </span>
                    ))}
                    {count > 2 && <span className="block text-[11px] text-slate-500">+{count - 2} more</span>}
                  </span>
                </>
              )}
            </button>
          )
        })}
      </div>
    </div>
  )
}