import { http, HttpResponse } from 'msw'
import './applications' // make sure the seeded applications exist first
import { accounts } from './accountStore'
import { applications } from './applicationStore'
import { RECRUITER, notifications, notify } from './notificationStore'

// Dev-only mock of the notifications API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'

const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const notFound = () => HttpResponse.json({ message: 'Notification not found.' }, { status: 404 })

function viewer() {
  const email = sessionStorage.getItem(KEY)
  return email && accounts[email] ? { email } : null
}

const present = ({ id, type, title, body, data, read_at, created_at }) => ({ id, type, title, body, data, read_at, created_at })
const newestFirst = (a, b) => (a.created_at === b.created_at ? b.id - a.id : a.created_at < b.created_at ? 1 : -1)

// Seed: the recruiter already has a notification for each sample application (the newest four are unread).
applications.forEach((a, i) => {
  notify(RECRUITER, {
    type: 'application_submitted',
    title: 'New application',
    body: `${a.applicant_name} applied for ${a.job.title}.`,
    data: { application_id: a.id },
    created_at: a.created_at,
    read: i < applications.length - 4,
  })
})

export const notificationHandlers = [
  http.get('/api/notifications', ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    const url = new URL(request.url)
    const mine = notifications.filter((n) => n.email === v.email)
    const unreadCount = mine.filter((n) => !n.read_at).length

    let rows = mine
    if (url.searchParams.get('unread')) rows = rows.filter((n) => !n.read_at)
    rows = [...rows].sort(newestFirst)

    const page = Math.max(1, Number(url.searchParams.get('page')) || 1)
    const perPage = Math.min(50, Number(url.searchParams.get('per_page')) || 10)
    return HttpResponse.json({
      data: rows.slice((page - 1) * perPage, page * perPage).map(present),
      meta: {
        current_page: page,
        last_page: Math.max(1, Math.ceil(rows.length / perPage)),
        total: rows.length,
        unread_count: unreadCount,
      },
    })
  }),

  http.patch('/api/notifications/:id/read', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    const n = notifications.find((x) => x.id === Number(params.id) && x.email === v.email)
    if (!n) return notFound()
    if (!n.read_at) n.read_at = new Date().toISOString()
    return HttpResponse.json({ data: present(n) })
  }),

  http.post('/api/notifications/read-all', () => {
    const v = viewer()
    if (!v) return unauthenticated()
    const now = new Date().toISOString()
    let updated = 0
    notifications.forEach((n) => {
      if (n.email === v.email && !n.read_at) {
        n.read_at = now
        updated++
      }
    })
    return HttpResponse.json({ data: { updated } })
  }),
]