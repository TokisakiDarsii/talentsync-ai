import { Bell, CalendarDays, ClipboardList, MessageSquare } from 'lucide-react'
import { timeAgo } from '../../utils/notifications'

function iconFor(type) {
  if (type.startsWith('ai_interview')) return MessageSquare
  if (type.startsWith('application')) return ClipboardList
  if (type.startsWith('interview')) return CalendarDays
  return Bell
}

export default function NotificationItem({ notification: n, onSelect }) {
  const Icon = iconFor(n.type)
  const unread = !n.read_at
  return (
    <button
      type="button"
      onClick={() => onSelect(n)}
      className={`flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-slate-50 ${unread ? 'bg-brand-50/50' : ''}`}
    >
      <span className="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600">
        <Icon className="h-4 w-4" aria-hidden="true" />
      </span>
      <span className="min-w-0 flex-1">
        <span className="flex items-center gap-2">
          <span className={`truncate text-sm ${unread ? 'font-semibold text-slate-900' : 'font-medium text-slate-700'}`}>{n.title}</span>
          {unread && (
            <>
              <span className="h-2 w-2 shrink-0 rounded-full bg-brand-600" aria-hidden="true" />
              <span className="sr-only">Unread</span>
            </>
          )}
        </span>
        <span className="mt-0.5 block text-sm text-slate-600">{n.body}</span>
        <span className="mt-1 block text-xs text-slate-400">{timeAgo(n.created_at)}</span>
      </span>
    </button>
  )
}