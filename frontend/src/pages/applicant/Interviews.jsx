import { useEffect, useState } from 'react'
import { listInterviews } from '../../api/interviews'
import InterviewCalendar from '../../components/interviews/InterviewCalendar'
import InterviewItem from '../../components/interviews/InterviewItem'
import UpcomingList from '../../components/interviews/UpcomingList'
import Button from '../../components/ui/Button'
import Spinner from '../../components/ui/Spinner'
import { formatDay, gridRange, todayKey } from '../../utils/calendar'

const jobTitle = (i) => i.job.title

export default function ApplicantInterviews() {
  const [view, setView] = useState(() => {
    const d = new Date()
    return { year: d.getFullYear(), month: d.getMonth() }
  })
  const [selected, setSelected] = useState(todayKey())
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [] })
  const [upcoming, setUpcoming] = useState([])
  const { from, to } = gridRange(view.year, view.month)

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listInterviews({ from, to })
      .then((rows) => { if (!off) setState({ loading: false, error: null, rows }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [from, to, reload])

  useEffect(() => {
    let off = false
    listInterviews({ upcoming: 1, limit: 5 })
      .then((rows) => { if (!off) setUpcoming(rows) })
      .catch(() => {})
    return () => { off = true }
  }, [reload])

  const selectDay = (key) => {
    setSelected(key)
    const [y, m] = key.split('-').map(Number)
    if (y !== view.year || m - 1 !== view.month) setView({ year: y, month: m - 1 })
  }

  const dayItems = state.rows.filter((i) => i.start.slice(0, 10) === selected).sort((a, b) => (a.start < b.start ? -1 : 1))

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">My interviews</h1>

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => setReload((n) => n + 1)}>Retry</Button>
        </div>
      )}

      <div className="grid gap-5 lg:grid-cols-3">
        <div className="space-y-5 lg:col-span-2">
          <InterviewCalendar
            year={view.year}
            month={view.month}
            interviews={state.rows}
            selected={selected}
            onSelect={selectDay}
            onMonthChange={setView}
            labelOf={jobTitle}
          />
          <section className="rounded-xl border border-slate-200 bg-surface p-5 shadow-sm">
            <h2 className="text-base font-semibold text-slate-900">{formatDay(selected)}</h2>
            {state.loading ? (
              <div className="mt-3"><Spinner label="Loading interviews" /></div>
            ) : dayItems.length === 0 ? (
              <p className="mt-2 text-sm text-slate-500">No interviews on this day.</p>
            ) : (
              <ul className="mt-3 space-y-3">
                {dayItems.map((i) => <InterviewItem key={i.id} interview={i} title={i.job.title} />)}
              </ul>
            )}
          </section>
        </div>
        <UpcomingList items={upcoming} labelOf={jobTitle} />
      </div>
    </div>
  )
}