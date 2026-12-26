import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { CalendarPlus } from 'lucide-react'
import { listApplications } from '../../api/applications'
import { cancelInterview, createInterview, listInterviews, setAttendance, updateInterview } from '../../api/interviews'
import InterviewCalendar from '../../components/interviews/InterviewCalendar'
import InterviewForm from '../../components/interviews/InterviewForm'
import InterviewItem from '../../components/interviews/InterviewItem'
import UpcomingList from '../../components/interviews/UpcomingList'
import Button from '../../components/ui/Button'
import Modal from '../../components/ui/Modal'
import Spinner from '../../components/ui/Spinner'
import Textarea from '../../components/ui/Textarea'
import { useToast } from '../../components/ui/Toast'
import { formatDay, gridRange, todayKey } from '../../utils/calendar'

const applicantName = (i) => i.applicant?.name ?? 'Applicant'
const btn = 'px-3 py-1.5'

export default function RecruiterInterviews() {
  const toast = useToast()
  const [view, setView] = useState(() => {
    const d = new Date()
    return { year: d.getFullYear(), month: d.getMonth() }
  })
  const [selected, setSelected] = useState(todayKey())
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [] })
  const [upcoming, setUpcoming] = useState([])

  const [scheduleOpen, setScheduleOpen] = useState(false)
  const [schedulable, setSchedulable] = useState([])
  const [schedLoading, setSchedLoading] = useState(false)
  const [editing, setEditing] = useState(null)
  const [cancelling, setCancelling] = useState(null)
  const [reason, setReason] = useState('')
  const [cancelBusy, setCancelBusy] = useState(false)

  const { from, to } = gridRange(view.year, view.month)
  const refresh = () => setReload((n) => n + 1)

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

  const openSchedule = async () => {
    setScheduleOpen(true)
    setSchedLoading(true)
    try {
      const [a, b] = await Promise.all([
        listApplications({ status: 'shortlisted', per_page: 50 }),
        listApplications({ status: 'interview_scheduled', per_page: 50 }),
      ])
      const unique = new Map()
      ;[...a.data, ...b.data].forEach((x) => unique.set(x.id, x))
      setSchedulable([...unique.values()])
    } catch (err) {
      toast.error(err.message)
      setScheduleOpen(false)
    } finally {
      setSchedLoading(false)
    }
  }

  const create = async (payload) => {
    await createInterview(payload)
    toast.success('Interview scheduled.')
    setScheduleOpen(false)
    refresh()
  }

  const reschedule = async (payload) => {
    await updateInterview(editing.id, payload)
    toast.success('Interview rescheduled.')
    setEditing(null)
    refresh()
  }

  const confirmCancel = async () => {
    setCancelBusy(true)
    try {
      await cancelInterview(cancelling.id, reason.trim())
      toast.success('Interview cancelled.')
      refresh()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setCancelBusy(false)
      setCancelling(null)
      setReason('')
    }
  }

  const mark = async (interview, value) => {
    try {
      await setAttendance(interview.id, value)
      toast.success('Attendance recorded.')
      refresh()
    } catch (err) {
      toast.error(err.errors?.attendance?.[0] || err.message)
    }
  }

  const dayItems = state.rows.filter((i) => i.start.slice(0, 10) === selected).sort((a, b) => (a.start < b.start ? -1 : 1))

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold text-slate-900">Interviews</h1>
        <Button onClick={openSchedule}>
          <CalendarPlus className="h-4 w-4" aria-hidden="true" />
          Schedule interview
        </Button>
      </div>

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={refresh}>Retry</Button>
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
            labelOf={applicantName}
          />

          <section className="rounded-xl border border-slate-200 bg-surface p-5 shadow-sm">
            <h2 className="text-base font-semibold text-slate-900">{formatDay(selected)}</h2>
            {state.loading ? (
              <div className="mt-3"><Spinner label="Loading interviews" /></div>
            ) : dayItems.length === 0 ? (
              <p className="mt-2 text-sm text-slate-500">No interviews on this day.</p>
            ) : (
              <ul className="mt-3 space-y-3">
                {dayItems.map((i) => (
                  <InterviewItem
                    key={i.id}
                    interview={i}
                    title={applicantName(i)}
                    actions={
                      i.status === 'scheduled' && (
                        <>
                          <Button variant="ghost" className={btn} onClick={() => setEditing(i)}>Reschedule</Button>
                          <Button variant="ghost" className={`${btn} text-red-700 hover:bg-red-50`} onClick={() => setCancelling(i)}>
                            Cancel interview
                          </Button>
                          {i.start.slice(0, 10) <= todayKey() && (
                            <>
                              <Button variant="secondary" className={btn} onClick={() => mark(i, 'attended')}>Attended</Button>
                              <Button variant="secondary" className={btn} onClick={() => mark(i, 'no_show')}>No-show</Button>
                            </>
                          )}
                        </>
                      )
                    }
                  />
                ))}
              </ul>
            )}
          </section>
        </div>

        <UpcomingList items={upcoming} labelOf={applicantName} />
      </div>

      <Modal open={scheduleOpen} onClose={() => setScheduleOpen(false)} title="Schedule interview">
        {schedLoading ? (
          <div className="grid place-items-center p-6"><Spinner label="Loading applicants" /></div>
        ) : schedulable.length === 0 ? (
          <p className="text-sm text-slate-600">
            No applicants are ready to schedule. Shortlist an application first from{' '}
            <Link to="/recruiter/applications" className="font-medium text-brand-700 hover:underline">Applications</Link>.
          </p>
        ) : (
          <InterviewForm applications={schedulable} defaultDate={selected} onSubmit={create} onCancel={() => setScheduleOpen(false)} />
        )}
      </Modal>

      <Modal open={Boolean(editing)} onClose={() => setEditing(null)} title="Reschedule interview">
        {editing && (
          <InterviewForm initial={editing} submitLabel="Save changes" onSubmit={reschedule} onCancel={() => setEditing(null)} />
        )}
      </Modal>

      <Modal
        open={Boolean(cancelling)}
        onClose={() => !cancelBusy && setCancelling(null)}
        title="Cancel interview?"
        footer={
          <>
            <Button variant="secondary" disabled={cancelBusy} onClick={() => setCancelling(null)}>Keep interview</Button>
            <Button variant="danger" loading={cancelBusy} onClick={confirmCancel}>Cancel interview</Button>
          </>
        }
      >
        <p className="text-sm text-slate-600">
          The applicant will see that this interview was cancelled. The application status is not changed automatically.
        </p>
        <Textarea className="mt-3" label="Reason (optional)" rows={3} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
    </div>
  )
}