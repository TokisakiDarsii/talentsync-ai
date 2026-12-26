import { Link, useNavigate } from 'react-router-dom'
import Card from '../ui/Card'
import NotificationItem from '../notifications/NotificationItem'
import { useAuth } from '../../context/AuthContext'
import { useNotifications } from '../../context/NotificationContext'
import { notificationLink } from '../../utils/notifications'

export default function RecentActivity() {
  const { user } = useAuth()
  const { items, markRead } = useNotifications()
  const navigate = useNavigate()

  const open = (n) => {
    markRead(n.id)
    navigate(notificationLink(n, user.role))
  }

  return (
    <Card title="Recent activity">
      {items.length === 0 ? (
        <p className="text-sm text-slate-500">Nothing yet. Updates about applications and interviews will show up here.</p>
      ) : (
        <ul className="-mx-5 divide-y divide-slate-100">
          {items.slice(0, 5).map((n) => <li key={n.id}><NotificationItem notification={n} onSelect={open} /></li>)}
        </ul>
      )}
      <Link to={`/${user.role}/notifications`} className="mt-3 inline-block text-sm font-medium text-brand-700 hover:underline">
        View all notifications
      </Link>
    </Card>
  )
}