import { http, HttpResponse } from 'msw'
import { notify } from './notificationStore'
import './applications' // make sure the seeded applications exist first
import { accounts } from './accountStore'
import { applications, nextHistoryId } from './applicationStore'
import { dateKey, nowLocal, todayKey } from '../utils/calendar'
import { INTERVIEW_TYPES, MAX_MINUTES, overlaps } from '../utils/interviews'

// Dev-only mock of the interviews API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'
const TIME_RE = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/

export const interviews = []
let nextId = 1

const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = () => HttpResponse.json({ message: 'Interview not found.' }, { status: 404 })
const invalid = (errors) => HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })
const conflict = (message) => HttpResponse.json({ message }, { status: 409 })

function viewer() {
  const email = sessionStorage.getItem(KEY)
  const acc = email ? accounts[email] : null
  return acc ? { email, name: acc.name, role: acc.role } : null
}

const appOf = (i) => applications.find((a) => a.id === i.application_id)
const visible = (v, i) => v.role === 'recruiter' || appOf(i)?.applicant_email === v.email
const byStart = (a, b) => (a.start < b.start ? -1 : 1)
const range = (s) => `${s.start.slice(11, 16)}-${s.end.slice(11, 16)}`

function present(i, v) {
  const app = appOf(i)
  const out = {
    id: i.id,
    application_id: i.application_id,
    job: { id: app.job.id, title: app.job.title },
    start: i.start,
    end: i.end,
    type: i.type,
    instructions: i.instructions,
    status: i.status,
    cancel_reason: i.cancel_reason,
    created_at: i.created_at,
  }
  if (v.role === 'recruiter') {
    out.applicant = { name: app.applicant_name, email: app.applicant_email }
    out.attendance = i.attendance
  }
  return out
}

function validateBody(b) {
  const e = {}
  const startOk = TIME_RE.test(b.start ?? '')
  if (!startOk) e.start = ['The start must be a valid date and time.']
  else if (b.start < nowLocal()) e.start = ['The interview must start in the future.']

  if (!TIME_RE.test(b.end ?? '')) e.end = ['The end must be a valid date and time.']
  else if (startOk) {
    if (b.end.slice(0, 10) !== b.start.slice(0, 10)) e.end = ['The interview must end on the day it starts.']
    else {
      const minutes = (new Date(b.end) - new Date(b.start)) / 60000
      if (minutes <= 0) e.end = ['The end must be after the start.']
      else if (minutes > MAX_MINUTES) e.end = ['An interview can last at most 8 hours.']
    }
  }
  if (!INTERVIEW_TYPES.some((t) => t.value === b.type)) e.type = ['The selected type is invalid.']
  if ((b.instructions ?? '').length > 1000) e.instructions = ['The instructions may not be greater than 1000 characters.']
  return e
}

// Returns a conflict message or null. Applicant conflicts are checked across all of their applications.
function findConflict(app, start, end, exceptId) {
  const active = interviews.filter((i) => i.status === 'scheduled' && i.id !== exceptId && overlaps(start, end, i.start, i.end))
  const theirs = active.find((i) => appOf(i)?.applicant_email === app.applicant_email)
  if (theirs) return `${app.applicant_name} already has an interview during this time (${range(theirs)}).`
  const mine = active[0]
  if (mine) return `You already have an interview during this time (${range(mine)}).`
  return null
}

// ---------- seed data ----------
const dayOffset = (n) => {
  const d = new Date()
  d.setDate(d.getDate() + n)
  return dateKey(d)
}
function seed(name, day, from, to, type, instructions, attendance = 'pending') {
  const app = applications.find((a) => a.applicant_name === name)
  if (!app) return
  interviews.push({
    id: nextId++,
    application_id: app.id,
    start: `${day}T${from}`,
    end: `${day}T${to}`,
    type,
    instructions,
    status: 'scheduled',
    attendance,
    cancel_reason: null,
    created_at: new Date().toISOString(),
  })
}
seed('Mark Villanueva', dayOffset(1), '10:00', '11:00', 'video', 'Join through the meeting link sent to your email.')
seed('Bianca Torres', dayOffset(0), '08:00', '09:00', 'in_person', 'Main office, 3rd floor reception. Bring a valid ID.')

export const interviewHandlers = [
  http.get('/api/interviews', ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'admin') return forbidden()
    const url = new URL(request.url)
    const q = (k) => url.searchParams.get(k) ?? ''

    let rows = interviews.filter((i) => visible(v, i))
    if (q('upcoming')) {
      const now = nowLocal()
      const limit = Math.min(20, Number(q('limit')) || 5)
      rows = rows.filter((i) => i.status === 'scheduled' && i.end > now).sort(byStart).slice(0, limit)
    } else {
      if (q('from')) rows = rows.filter((i) => i.start.slice(0, 10) >= q('from'))
      if (q('to')) rows = rows.filter((i) => i.start.slice(0, 10) <= q('to'))
      rows = rows.sort(byStart)
    }
    return HttpResponse.json({ data: rows.map((i) => present(i, v)) })
  }),

  http.post('/api/interviews', async ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const body = await request.json()

    const errors = validateBody(body)
    const app = applications.find((a) => a.id === Number(body.application_id))
    if (!app || !['shortlisted', 'interview_scheduled'].includes(app.status)) {
      errors.application_id = ['Only shortlisted applications can be scheduled for an interview.']
    }
    if (Object.keys(errors).length) return invalid(errors)

    const message = findConflict(app, body.start, body.end, null)
    if (message) return conflict(message)

    const interview = {
      id: nextId++,
      application_id: app.id,
      start: body.start,
      end: body.end,
      type: body.type,
      instructions: (body.instructions ?? '').trim(),
      status: 'scheduled',
      attendance: 'pending',
      cancel_reason: null,
      created_at: new Date().toISOString(),
    }
    interviews.push(interview)
    notify(app.applicant_email, {
      type: 'interview_scheduled',
      title: 'Interview scheduled',
      body: `Your interview for ${app.job.title} is on ${body.start.replace('T', ' at ')}.`,
      data: { application_id: app.id, interview_id: interview.id },
    })

    // Scheduling a shortlisted application moves it to "Interview scheduled" (recorded in its history).
    if (app.status === 'shortlisted') {
      const now = new Date().toISOString()
      app.history.push({
        id: nextHistoryId(),
        from_status: 'shortlisted',
        to_status: 'interview_scheduled',
        changed_by: { name: v.name, role: 'recruiter' },
        remarks: `Interview scheduled for ${body.start.replace('T', ' ')}.`,
        created_at: now,
      })
      app.status = 'interview_scheduled'
      app.updated_at = now
    }
    return HttpResponse.json({ data: present(interview, v) }, { status: 201 })
  }),

  http.put('/api/interviews/:id', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const interview = interviews.find((i) => i.id === Number(params.id))
    if (!interview) return notFound()
    if (interview.status !== 'scheduled') return conflict('Only scheduled interviews can be changed.')

    const body = await request.json()
    const errors = validateBody(body)
    if (Object.keys(errors).length) return invalid(errors)

    const message = findConflict(appOf(interview), body.start, body.end, interview.id)
    if (message) return conflict(message)

    const owner = appOf(interview)
    notify(owner.applicant_email, {
      type: 'interview_rescheduled',
      title: 'Interview rescheduled',
      body: `Your interview for ${owner.job.title} moved to ${body.start.replace('T', ' at ')}.`,
      data: { application_id: owner.id, interview_id: interview.id },
    })

    Object.assign(interview, {
      start: body.start,
      end: body.end,
      type: body.type,
      instructions: (body.instructions ?? '').trim(),
      attendance: 'pending',
    })
    return HttpResponse.json({ data: present(interview, v) })
  }),

  http.patch('/api/interviews/:id/cancel', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const interview = interviews.find((i) => i.id === Number(params.id))
    if (!interview) return notFound()
    if (interview.status !== 'scheduled') return conflict('This interview is already cancelled.')
    const { reason } = await request.json()
    if (reason && reason.length > 300) return invalid({ reason: ['The reason may not be greater than 300 characters.'] })
    interview.status = 'cancelled'
    const cancelledFor = appOf(interview)
    notify(cancelledFor.applicant_email, {
      type: 'interview_cancelled',
      title: 'Interview cancelled',
      body: `Your interview for ${cancelledFor.job.title} on ${interview.start.replace('T', ' at ')} was cancelled.`,
      data: { application_id: cancelledFor.id, interview_id: interview.id },
    })
    interview.cancel_reason = reason?.trim() || null
    return HttpResponse.json({ data: present(interview, v) })
  }),

  http.patch('/api/interviews/:id/attendance', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const interview = interviews.find((i) => i.id === Number(params.id))
    if (!interview) return notFound()
    if (interview.status !== 'scheduled') return conflict('Attendance can only be recorded for scheduled interviews.')
    const { attendance } = await request.json()
    if (!['attended', 'no_show', 'pending'].includes(attendance)) return invalid({ attendance: ['The selected attendance is invalid.'] })
    if (interview.start.slice(0, 10) > todayKey()) {
      return invalid({ attendance: ['Attendance can be recorded once the interview day has arrived.'] })
    }
    interview.attendance = attendance
    return HttpResponse.json({ data: present(interview, v) })
  }),
]