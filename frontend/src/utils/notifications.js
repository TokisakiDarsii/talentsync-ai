// Maps a notification to the page it is about. The API only sends a type and ids; the screen decides where to go.
export function notificationLink(n, role) {
  const d = n.data ?? {}
  switch (n.type) {
    case 'application_submitted':
    case 'application_withdrawn':
    case 'application_status_changed':
      return d.application_id ? `/${role}/applications/${d.application_id}` : `/${role}/applications`
    case 'interview_scheduled':
    case 'interview_rescheduled':
    case 'interview_cancelled':
      return `/${role}/interviews`
    case 'ai_interview_invited':
      return d.session_id ? `/applicant/ai-interviews/${d.session_id}` : '/applicant/applications'
    case 'ai_interview_submitted':
    case 'ai_interview_abandoned':
      return d.session_id ? `/recruiter/ai-interviews/${d.session_id}` : '/recruiter/applications'
    default:
      return `/${role}`
  }
}

export function timeAgo(iso, now = Date.now()) {
  const seconds = Math.max(0, Math.round((now - new Date(iso).getTime()) / 1000))
  if (seconds < 60) return 'Just now'
  const minutes = Math.floor(seconds / 60)
  if (minutes < 60) return `${minutes} min ago`
  const hours = Math.floor(minutes / 60)
  if (hours < 24) return `${hours} hr ago`
  const days = Math.floor(hours / 24)
  if (days < 7) return `${days} day${days === 1 ? '' : 's'} ago`
  return new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
}