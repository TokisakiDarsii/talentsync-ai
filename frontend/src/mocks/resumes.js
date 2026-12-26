import { http, HttpResponse } from 'msw'
import { nextResumeId, resumeFor, resumes, resumeStatus, sampleExtraction, usedResumes } from './resumeStore'

const KEY = 'mock_session_email'
const STAFF = ['admin@example.com', 'recruiter@example.com']
const MAX_SIZE = 5 * 1024 * 1024

const session = () => sessionStorage.getItem(KEY)
const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = () => HttpResponse.json({ message: 'Resume not found.' }, { status: 404 })
const invalid = (errors) => HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })

const present = (r) => {
  const status = resumeStatus(r)
  return {
    id: r.id,
    original_name: r.original_name,
    mime: r.mime,
    size: r.size,
    created_at: new Date(r.created_at).toISOString(),
    parse_status: status,
    error: status === 'failed' ? 'We could not read text from this file. Try another copy or run extraction again.' : null,
    verified_at: r.verified_at,
    extraction: status === 'parsed' ? r.extraction : null,
  }
}

// Returns [owner, errorResponse]
function applicant() {
  const email = session()
  if (!email) return [null, unauthenticated()]
  if (STAFF.includes(email)) return [null, forbidden()]
  return [email, null]
}

export const resumeHandlers = [
  http.get('/api/resumes', () => {
    const [email, err] = applicant()
    if (err) return err
    const rows = resumes.filter((r) => r.owner === email).sort((a, b) => b.id - a.id)
    return HttpResponse.json({ data: rows.map(present) })
  }),

  http.post('/api/resumes/upload', async ({ request }) => {
    const [email, err] = applicant()
    if (err) return err
    const form = await request.formData()
    const file = form.get('file')
    if (!file || typeof file === 'string') return invalid({ file: ['Choose a file to upload.'] })
    const ext = file.name.split('.').pop().toLowerCase()
    if (!['pdf', 'docx'].includes(ext)) return invalid({ file: ['Only PDF and DOCX files are accepted.'] })
    if (file.size === 0) return invalid({ file: ['This file is empty.'] })
    if (file.size > MAX_SIZE) return invalid({ file: ['The file must be 5 MB or smaller.'] })

    const now = Date.now()
    const record = {
      id: nextResumeId(),
      owner: email,
      original_name: file.name,
      mime: file.type,
      size: file.size,
      created_at: now,
      parse_started: now,
      force_fail: /fail/i.test(file.name), // name a file "fail.pdf" to see the failure state
      extraction: sampleExtraction(),
      verified_at: null,
    }
    resumes.push(record)
    return HttpResponse.json({ data: present(record) }, { status: 201 })
  }),

  http.get('/api/resumes/:id', ({ params }) => {
    const [email, err] = applicant()
    if (err) return err
    const r = resumeFor(email, params.id)
    return r ? HttpResponse.json({ data: present(r) }) : notFound()
  }),

  http.post('/api/resumes/:id/parse', ({ params }) => {
    const [email, err] = applicant()
    if (err) return err
    const r = resumeFor(email, params.id)
    if (!r) return notFound()
    r.parse_started = Date.now()
    r.force_fail = false
    return HttpResponse.json({ data: present(r) })
  }),

  http.put('/api/resumes/:id/extraction', async ({ params, request }) => {
    const [email, err] = applicant()
    if (err) return err
    const r = resumeFor(email, params.id)
    if (!r) return notFound()
    if (resumeStatus(r) !== 'parsed') {
      return HttpResponse.json({ message: 'This resume has not finished processing.' }, { status: 409 })
    }
    const body = await request.json()
    if (body.email && !/^\S+@\S+\.\S+$/.test(body.email)) return invalid({ email: ['Enter a valid email address.'] })
    r.extraction = { ...r.extraction, ...body, confidence: r.extraction.confidence }
    r.verified_at = new Date().toISOString()
    return HttpResponse.json({ data: present(r) })
  }),

  http.delete('/api/resumes/:id', ({ params }) => {
    const [email, err] = applicant()
    if (err) return err
    const r = resumeFor(email, params.id)
    if (!r) return notFound()
    if (usedResumes.has(r.id)) {
      return HttpResponse.json({ message: 'This resume is attached to an application and cannot be deleted.' }, { status: 409 })
    }
    resumes.splice(resumes.indexOf(r), 1)
    return new HttpResponse(null, { status: 204 })
  }),
]