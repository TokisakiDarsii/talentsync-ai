import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { BellOff } from 'lucide-react'
import { listNotifications } from '../api/notifications'
import NotificationItem from '../components/notifications/NotificationItem'
import Button from '../components/ui/Button'
import EmptyState from '../components/ui/EmptyState'
import Spinner from '../components/ui/Spinner'
import { useAuth } from '../context/AuthContext'
import { useNotifications } from '../context/NotificationContext'
import { notificationLink } from '../utils/notifications'

const PER_PAGE = 8

export default function Notifications() {
  const { user } = useAuth()
  const { unread, markRead, markAllRead } = useNotifications()
  const navigate = useNavigate()
  const [filter, setFilter] = useState('all')
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [], meta: { current_page: 1, last_page: 1, total: 0 } })

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listNotifications({ unread: filter === 'unread' ? 1 : '', page, per_page: PER_PAGE })
      .then((res) => { if (!off) setState({ loading: false, error: null, rows: res.data, meta: res.meta }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [filter, page, reload])

  const open = (n) => {
    markRead(n.id)
    navigate(notificationLink(n, user.role))
  }

  const readAll = async () => {
    await markAllRead()
    setPage(1)
    setReload((n) => n + 1)
  }

  const tab = (value, text) => (
    <button
      type="button"
      aria-pressed={filter === value}
      onClick={() => { setFilter(value); setPage(1) }}
      className={`rounded-md px-3 py-1.5 text-sm font-medium ${filter === value ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-100'}`}
    >
      {text}
    </button>
  )

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold text-slate-900">Notifications</h1>
        <Button variant="secondary" disabled={unread === 0} onClick={readAll}>Mark all as read</Button>
      </div>

      <div className="inline-flex rounded-lg border border-slate-300 bg-surface p-0.5" role="group" aria-label="Filter notifications">
        {tab('all', 'All')}
        {tab('unread', `Unread${unread ? ` (${unread})` : ''}`)}
      </div>

      {state.loading && <div className="grid place-items-center p-10"><Spinner label="Loading notifications" /></div>}

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => setReload((n) => n + 1)}>Retry</Button>
        </div>
      )}

      {!state.loading && !state.error && state.rows.length === 0 && (
        <EmptyState
          icon={BellOff}
          title={filter === 'unread' ? 'No unread notifications' : 'No notifications yet'}
          description={filter === 'unread' ? 'You are all caught up.' : 'Updates about your applications, interviews and more will appear here.'}
        />
      )}

      {!state.loading && !state.error && state.rows.length > 0 && (
        <>
          <ul className="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 bg-surface">
            {state.rows.map((n) => <li key={n.id}><NotificationItem notification={n} onSelect={open} /></li>)}
          </ul>
          {state.meta.last_page > 1 && (
            <div className="flex items-center justify-between text-sm text-slate-600">
              <span>Page {state.meta.current_page} of {state.meta.last_page}</span>
              <div className="flex gap-2">
                <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                <Button variant="secondary" disabled={page >= state.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  )
}