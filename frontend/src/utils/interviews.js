import { nowLocal } from './calendar'

export const INTERVIEW_TYPES = [
  { value: 'video', label: 'Video call' },
  { value: 'phone', label: 'Phone call' },
  { value: 'in_person', label: 'In person' },
]
export const typeLabel = (value) => INTERVIEW_TYPES.find((t) => t.value === value)?.label ?? value

export const MAX_MINUTES = 480

// Times are local wall-clock strings (YYYY-MM-DDTHH:mm), so string comparison is chronological.
export const overlaps = (aStart, aEnd, bStart, bEnd) => aStart < bEnd && bStart < aEnd

export const joinDateTime = (date, time) => `${date}T${time}`
export const splitDateTime = (value) => ({ date: value.slice(0, 10), time: value.slice(11, 16) })

const toMinutes = (time) => {
  const [h, m] = time.split(':').map(Number)
  return h * 60 + m
}

export function validateInterview(v, { requireApplication = false } = {}) {
  const e = {}
  if (requireApplication && !v.application_id) e.application_id = 'Choose an applicant.'
  if (!v.date) e.date = 'Pick a date.'
  if (!v.start_time) e.start_time = 'Set a start time.'
  if (!v.end_time) e.end_time = 'Set an end time.'
  if (v.date && v.start_time && joinDateTime(v.date, v.start_time) < nowLocal()) {
    e.date = 'The interview must start in the future.'
  }
  if (v.start_time && v.end_time) {
    const minutes = toMinutes(v.end_time) - toMinutes(v.start_time)
    if (minutes <= 0) e.end_time = 'The end time must be after the start time.'
    else if (minutes > MAX_MINUTES) e.end_time = 'An interview can last at most 8 hours.'
  }
  if (!INTERVIEW_TYPES.some((t) => t.value === v.type)) e.type = 'Choose an interview type.'
  if ((v.instructions ?? '').length > 1000) e.instructions = 'Instructions may be at most 1000 characters.'
  return e
}

export const formatTime = (value) =>
  new Date(value).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })

export function formatRange(start, end) {
  const s = new Date(start)
  const date = s.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' })
  return `${date}, ${formatTime(start)} - ${formatTime(end)}`
}