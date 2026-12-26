import { http, HttpResponse } from 'msw'
import { RECRUITER, notify } from './notificationStore'
import { accounts } from './accountStore'
import { jobs } from './jobs'
import { markUsed, resumeFor, resumeStatus, sampleExtraction } from './resumeStore'
import {
  WITHDRAWABLE,
  applications,
  nextAppId,
  nextHistoryId,
  nextNoteId,
  nextTransitions,
  notes,
} from './applicationStore'

// Dev-only mock of the applications API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'
const iso = (d = new Date()) => d.toISOString()
const todayStr = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = () => HttpResponse.json({ message: 'Application not found.' }, { status: 404 })
const invalid = (errors, message = 'The given data was invalid.') => HttpResponse.json({ message, errors }, { status: 422 })

function viewer() {
  const email = sessionStorage.getItem(KEY)
  const acc = email ? accounts[email] : null
  return acc ? { email, name: acc.name, role: acc.role } : null
}

function find(v, id) {
  const a = applications.find((x) => x.id === Number(id))
  if (!a) return null
  if (v.role === 'applicant' && a.applicant_email !== v.email) return null
  return a
}

function present(a, v, detail = false) {
  const out = {
    id: a.id,
    job_id: a.job.id,
    job: a.job,
    status: a.status,
    cover_letter: a.cover_letter,
    resume: a.resume,
    created_at: a.created_at,
    updated_at: a.updated_at,
    can_withdraw: v.role === 'applicant' && WITHDRAWABLE.includes(a.status),
    allowed_next_statuses: v.role === 'recruiter' ? (nextTransitions[a.status] ?? []) : [],
  }
  if (v.role === 'recruiter') out.applicant = { name: a.applicant_name, email: a.applicant_email }
  if (detail) {
    out.history = a.history
    if (v.role === 'recruiter') {
      out.notes = notes.filter((n) => n.application_id === a.id)
      out.extraction = a.extraction
    }
  }
  return out
}

function page(rows, url) {
  const p = Math.max(1, Number(url.searchParams.get('page')) || 1)
  const per = Math.min(50, Number(url.searchParams.get('per_page')) || 8)
  return {
    slice: rows.slice((p - 1) * per, p * per),
    meta: { current_page: p, last_page: Math.max(1, Math.ceil(rows.length / per)), total: rows.length },
  }
}

// ---------- seed data: sample applicants for the recruiter views ----------
const DAY = 86400000
function seedApp(name, jobId, path, remarks = {}) {
  const job = jobs.find((j) => j.id === jobId)
  const email = `${name.toLowerCase().replace(/[^a-z]+/g, '.')}@example.com`
  const start = Date.now() - (path.length + 2) * DAY
  const history = path.map((s, i) => ({
    id: nextHistoryId(),
    from_status: i === 0 ? null : path[i - 1],
    to_status: s,
    changed_by: i === 0 || s === 'withdrawn' ? { name, role: 'applicant' } : { name: 'Rita Recruiter', role: 'recruiter' },
    remarks: remarks[s] ?? null,
    created_at: iso(new Date(start + i * DAY)),
  }))
  applications.push({
    id: nextAppId(),
    applicant_email: email,
    applicant_name: name,
    job: { id: job.id, title: job.title, location: job.location, employment_type: job.employment_type },
    resume: { id: null, original_name: `${name.split(' ')[0]}_CV.pdf` },
    cover_letter: '',
    extraction: { ...sampleExtraction(), full_name: name, email, verified: true },
    status: path[path.length - 1],
    history,
    created_at: history[0].created_at,
    updated_at: history[history.length - 1].created_at,
  })
}

seedApp('Maria Santos', 1, ['submitted'])
seedApp('Juan Dela Cruz', 1, ['submitted', 'under_review'])
seedApp('Angela Reyes', 1, ['submitted', 'under_review', 'shortlisted'], { shortlisted: 'Strong React portfolio.' })
seedApp('Mark Villanueva', 2, ['submitted', 'under_review', 'shortlisted', 'interview_scheduled'])
seedApp('Sofia Garcia', 2, ['submitted', 'under_review', 'rejected'], { rejected: 'Missing required backend experience.' })
seedApp('Daniel Cruz', 3, ['submitted', 'withdrawn'])
seedApp('Patricia Lim', 4, ['submitted'])
seedApp('Carlo Mendoza', 7, ['submitted', 'under_review'])
seedApp('Bianca Torres', 8, ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'interview_completed'])
seedApp('Paolo Ramos', 6, ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'interview_completed', 'for_final_evaluation', 'offered', 'hired'], { hired: 'Accepted the offer.' })

export const applicationHandlers = [
  http.get('/api/applications', ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'admin') return forbidden()
    const url = new URL(request.url)
    const q = (k) => url.searchParams.get(k)?.trim() ?? ''
    const search = q('search').toLowerCase()

    let rows = applications.filter((a) => v.role === 'recruiter' || a.applicant_email === v.email)
    if (q('status')) rows = rows.filter((a) => a.status === q('status'))
    if (q('job_id')) rows = rows.filter((a) => String(a.job.id) === q('job_id'))
    if (search) {
      rows = rows.filter((a) => [a.applicant_name, a.applicant_email, a.job.title].join(' ').toLowerCase().includes(search))
    }
    rows = [...rows].sort((a, b) => b.id - a.id)
    const { slice, meta } = page(rows, url)
    return HttpResponse.json({ data: slice.map((a) => present(a, v)), meta })
  }),

  http.get('/api/applications/:id', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'admin') return forbidden()
    const a = find(v, params.id)
    return a ? HttpResponse.json({ data: present(a, v, true) }) : notFound()
  }),

  http.post('/api/applications', async ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const { job_id, resume_id, cover_letter } = await request.json()

    const job = jobs.find((j) => j.id === Number(job_id))
    if (!job || job.status !== 'published' || job.deadline < todayStr()) {
      return HttpResponse.json({ message: 'This job is not accepting applications.' }, { status: 422 })
    }
    const resume = resumeFor(v.email, resume_id)
    if (!resume || resumeStatus(resume) !== 'parsed') return invalid({ resume_id: ['Choose one of your parsed resumes.'] })
    if (applications.some((a) => a.applicant_email === v.email && a.job.id === job.id)) {
      return HttpResponse.json({ message: 'You have already applied for this job.' }, { status: 409 })
    }

    const now = iso()
    const a = {
      id: nextAppId(),
      applicant_email: v.email,
      applicant_name: v.name,
      job: { id: job.id, title: job.title, location: job.location, employment_type: job.employment_type },
      resume: { id: resume.id, original_name: resume.original_name },
      cover_letter: (cover_letter ?? '').slice(0, 1000),
      extraction: { ...resume.extraction, verified: Boolean(resume.verified_at) },
      status: 'submitted',
      history: [{ id: nextHistoryId(), from_status: null, to_status: 'submitted', changed_by: { name: v.name, role: 'applicant' }, remarks: null, created_at: now }],
      created_at: now,
      updated_at: now,
    }
    applications.push(a)
    markUsed(resume.id)
    notify(RECRUITER, {
      type: 'application_submitted',
      title: 'New application',
      body: `${v.name} applied for ${job.title}.`,
      data: { application_id: a.id },
    })
    return HttpResponse.json({ data: present(a, v) }, { status: 201 })
  }),

  http.patch('/api/applications/:id/status', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const a = find(v, params.id)
    if (!a) return notFound()
    const { status, remarks } = await request.json()
    if (!(nextTransitions[a.status] ?? []).includes(status)) {
      return invalid({ status: ['That status change is not allowed from the current status.'] })
    }
    if (remarks && remarks.length > 500) return invalid({ remarks: ['Remarks may not be greater than 500 characters.'] })
    const now = iso()
    a.history.push({
      id: nextHistoryId(),
      from_status: a.status,
      to_status: status,
      changed_by: { name: v.name, role: 'recruiter' },
      remarks: remarks?.trim() || null,
      created_at: now,
    })
    a.status = status
    notify(a.applicant_email, {
      type: 'application_status_changed',
      title: 'Application update',
      body: `Your application for ${a.job.title} is now "${status.replace(/_/g, ' ')}".${remarks?.trim() ? ` Remarks: ${remarks.trim()}` : ''}`,
      data: { application_id: a.id, status },
    })
    a.updated_at = now
    return HttpResponse.json({ data: present(a, v, true) })
  }),

  http.post('/api/applications/:id/withdraw', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const a = find(v, params.id)
    if (!a) return notFound()
    if (!WITHDRAWABLE.includes(a.status)) {
      return HttpResponse.json({ message: 'This application can no longer be withdrawn.' }, { status: 409 })
    }
    const now = iso()
    a.history.push({ id: nextHistoryId(), from_status: a.status, to_status: 'withdrawn', changed_by: { name: v.name, role: 'applicant' }, remarks: null, created_at: now })
    a.status = 'withdrawn'
    notify(RECRUITER, {
      type: 'application_withdrawn',
      title: 'Application withdrawn',
      body: `${a.applicant_name} withdrew their application for ${a.job.title}.`,
      data: { application_id: a.id },
    })
    a.updated_at = now
    return HttpResponse.json({ data: present(a, v, true) })
  }),

  http.get('/api/applications/:id/notes', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const a = find(v, params.id)
    if (!a) return notFound()
    return HttpResponse.json({ data: notes.filter((n) => n.application_id === a.id) })
  }),

  http.post('/api/applications/:id/notes', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const a = find(v, params.id)
    if (!a) return notFound()
    const { body } = await request.json()
    if (!body?.trim()) return invalid({ body: ['The note cannot be empty.'] })
    if (body.length > 1000) return invalid({ body: ['The note may not be greater than 1000 characters.'] })
    const note = { id: nextNoteId(), application_id: a.id, body: body.trim(), author: { name: v.name }, created_at: iso() }
    notes.push(note)
    return HttpResponse.json({ data: note }, { status: 201 })
  }),
]