export const STATUS_META = {
  submitted: { label: 'Submitted', tone: 'gray' },
  under_review: { label: 'Under review', tone: 'blue' },
  shortlisted: { label: 'Shortlisted', tone: 'purple' },
  interview_scheduled: { label: 'Interview scheduled', tone: 'amber' },
  interview_completed: { label: 'Interview completed', tone: 'amber' },
  for_final_evaluation: { label: 'For final evaluation', tone: 'blue' },
  offered: { label: 'Offered', tone: 'green' },
  hired: { label: 'Hired', tone: 'green' },
  rejected: { label: 'Rejected', tone: 'red' },
  withdrawn: { label: 'Withdrawn', tone: 'gray' },
}

export const STATUS_OPTIONS = Object.entries(STATUS_META).map(([value, m]) => ({ value, label: m.label }))
export const statusLabel = (status) => STATUS_META[status]?.label ?? status

export function formatDateTime(iso) {
  if (!iso) return '-'
  return new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
}