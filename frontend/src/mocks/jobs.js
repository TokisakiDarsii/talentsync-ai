import { markUsed, resumeFor, resumeStatus } from './resumeStore'
import { http, HttpResponse } from 'msw'
import { countFor, hasApplied } from './applicationStore'

// Dev-only mock of the jobs API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'
const ADMIN_EMAIL = 'admin@example.com'
const RECRUITER_EMAIL = 'recruiter@example.com'
const RECRUITER_ID = 2

const categories = [
  { id: 1, name: 'Engineering' },
  { id: 2, name: 'Design' },
  { id: 3, name: 'Marketing' },
  { id: 4, name: 'Operations' },
  { id: 5, name: 'Human Resources' },
]
const EMPLOYMENT = ['full_time', 'part_time', 'contract', 'internship', 'temporary']
const EDUCATION = ['none', 'high_school', 'associate', 'bachelor', 'master', 'doctorate']

const iso = (offsetDays) => {
  const d = new Date()
  d.setDate(d.getDate() + offsetDays)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
const today = () => iso(0)

let nextId = 1
export const jobs = []
const applications = new Set()
const applicationCounts = {}

function seed(title, category_id, employment_type, location, required, preferred, education_level, years, positions, status, deadlineOffset) {
  jobs.push({
    id: nextId++,
    title,
    category_id,
    description: `${title} responsible for delivering high-quality work with the team. You will collaborate across departments, own your deliverables and help improve our processes.`,
    required_skills: required,
    preferred_skills: preferred,
    education_level,
    min_experience_years: years,
    employment_type,
    location,
    deadline: iso(deadlineOffset),
    positions,
    status,
    recruiter_id: RECRUITER_ID,
    created_at: new Date().toISOString(),
  })
}

seed('Frontend Developer', 1, 'full_time', 'Manila', ['React', 'JavaScript', 'Tailwind CSS'], ['TypeScript', 'Testing'], 'bachelor', 2, 2, 'published', 30)
seed('Backend Developer (Laravel)', 1, 'full_time', 'Remote', ['PHP', 'Laravel', 'MySQL'], ['Redis', 'Docker'], 'bachelor', 3, 1, 'published', 25)
seed('UI/UX Designer', 2, 'full_time', 'Cebu', ['Figma', 'Wireframing', 'User research'], ['Prototyping'], 'associate', 2, 1, 'published', 20)
seed('Digital Marketing Specialist', 3, 'part_time', 'Remote', ['SEO', 'Content marketing', 'Analytics'], ['Google Ads'], 'bachelor', 1, 2, 'published', 15)
seed('Operations Coordinator', 4, 'contract', 'Davao', ['Scheduling', 'Reporting', 'Communication'], ['Excel'], 'high_school', 1, 1, 'published', 12)
seed('HR Assistant', 5, 'full_time', 'Manila', ['Recruitment', 'Documentation', 'Communication'], ['HRIS'], 'bachelor', 0, 1, 'published', 18)
seed('Data Analyst', 1, 'full_time', 'Remote', ['SQL', 'Excel', 'Data visualization'], ['Python', 'Power BI'], 'bachelor', 2, 1, 'published', 40)
seed('QA Engineer', 1, 'full_time', 'Pampanga', ['Test planning', 'Automation', 'Bug reporting'], ['Cypress', 'Selenium'], 'bachelor', 2, 2, 'published', 22)
seed('Graphic Design Intern', 2, 'internship', 'Manila', ['Photoshop', 'Illustrator'], ['Canva'], 'none', 0, 3, 'published', 10)
seed('IT Support Specialist', 1, 'temporary', 'Pampanga', ['Troubleshooting', 'Networking', 'Customer service'], ['Active Directory'], 'associate', 1, 1, 'published', 8)
seed('Mobile Developer', 1, 'full_time', 'Remote', ['React Native', 'JavaScript', 'REST APIs'], ['Firebase'], 'bachelor', 2, 1, 'draft', 35)
seed('Content Writer', 3, 'contract', 'Remote', ['Writing', 'Editing', 'Research'], ['SEO'], 'bachelor', 1, 1, 'published', -3)

const who = () => {
  const email = sessionStorage.getItem(KEY)
  if (!email) return null
  const role = email === ADMIN_EMAIL ? 'admin' : email === RECRUITER_EMAIL ? 'recruiter' : 'applicant'
  return { email, role }
}
const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = () => HttpResponse.json({ message: 'Job not found.' }, { status: 404 })
const invalid = (errors) => HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })

const visibleTo = (me, job) => {
  if (me.role === 'applicant') return job.status === 'published' && job.deadline >= today()
  if (me.role === 'admin') return true
  return job.recruiter_id === RECRUITER_ID
}

const present = (job, email) => ({
  ...job,
  category: categories.find((c) => c.id === job.category_id) ?? null,
  applications_count: countFor(job.id),
  has_applied: hasApplied(email, job.id),
})

const list = (v) => (Array.isArray(v) ? v.map((s) => String(s).trim()).filter(Boolean) : [])

function validate(b) {
  const e = {}
  if (!b.title?.trim()) e.title = ['The title field is required.']
  else if (b.title.length > 150) e.title = ['The title may not be greater than 150 characters.']
  if (!categories.some((c) => c.id === Number(b.category_id))) e.category_id = ['The selected category is invalid.']
  if (!b.description || b.description.trim().length < 20) e.description = ['The description must be at least 20 characters.']
  if (!list(b.required_skills).length) e.required_skills = ['At least one required skill is needed.']
  if (!EDUCATION.includes(b.education_level)) e.education_level = ['The selected education level is invalid.']
  const years = Number(b.min_experience_years)
  if (!Number.isInteger(years) || years < 0 || years > 50) e.min_experience_years = ['Experience must be a whole number from 0 to 50.']
  if (!EMPLOYMENT.includes(b.employment_type)) e.employment_type = ['The selected employment type is invalid.']
  if (!b.location?.trim()) e.location = ['The location field is required.']
  if (!b.deadline) e.deadline = ['The deadline field is required.']
  else if (b.deadline < today()) e.deadline = ['The deadline must be today or later.']
  const positions = Number(b.positions)
  if (!Number.isInteger(positions) || positions < 1) e.positions = ['At least 1 position is required.']
  return e
}

const pick = (b) => ({
  title: b.title.trim(),
  category_id: Number(b.category_id),
  description: b.description.trim(),
  required_skills: list(b.required_skills),
  preferred_skills: list(b.preferred_skills),
  education_level: b.education_level,
  min_experience_years: Number(b.min_experience_years),
  employment_type: b.employment_type,
  location: b.location.trim(),
  deadline: b.deadline,
  positions: Number(b.positions),
})

export const jobHandlers = [
  http.get('/api/job-categories', () => {
    if (!who()) return unauthenticated()
    return HttpResponse.json({ data: categories })
  }),

  http.get('/api/jobs', ({ request }) => {
    const me = who()
    if (!me) return unauthenticated()
    const url = new URL(request.url)
    const q = (k) => url.searchParams.get(k)?.trim() ?? ''
    const search = q('search').toLowerCase()
    const location = q('location').toLowerCase()
    const page = Math.max(1, Number(q('page')) || 1)
    const perPage = Math.min(50, Number(q('per_page')) || 8)

    let rows = jobs.filter((j) => visibleTo(me, j))
    if (search) {
      rows = rows.filter((j) =>
        [j.title, j.description, ...j.required_skills, ...j.preferred_skills].join(' ').toLowerCase().includes(search))
    }
    if (q('category_id')) rows = rows.filter((j) => String(j.category_id) === q('category_id'))
    if (q('employment_type')) rows = rows.filter((j) => j.employment_type === q('employment_type'))
    if (location) rows = rows.filter((j) => j.location.toLowerCase().includes(location))
    if (q('status') && me.role !== 'applicant') rows = rows.filter((j) => j.status === q('status'))

    rows = [...rows].sort((a, b) => b.id - a.id)
    const total = rows.length
    const data = rows.slice((page - 1) * perPage, page * perPage).map((j) => present(j, me.email))
    return HttpResponse.json({
      data,
      meta: { current_page: page, last_page: Math.max(1, Math.ceil(total / perPage)), total },
    })
  }),

  http.get('/api/jobs/:id', ({ params }) => {
    const me = who()
    if (!me) return unauthenticated()
    const job = jobs.find((j) => j.id === Number(params.id))
    if (!job || !visibleTo(me, job)) return notFound()
    return HttpResponse.json({ data: present(job, me.email) })
  }),

  http.post('/api/jobs', async ({ request }) => {
    const me = who()
    if (!me) return unauthenticated()
    if (me.role !== 'recruiter') return forbidden()
    const body = await request.json()
    const errors = validate(body)
    if (Object.keys(errors).length) return invalid(errors)
    const job = { id: nextId++, ...pick(body), status: 'draft', recruiter_id: RECRUITER_ID, created_at: new Date().toISOString() }
    jobs.push(job)
    return HttpResponse.json({ data: present(job, me.email) }, { status: 201 })
  }),

  http.put('/api/jobs/:id', async ({ params, request }) => {
    const me = who()
    if (!me) return unauthenticated()
    if (me.role !== 'recruiter') return forbidden()
    const job = jobs.find((j) => j.id === Number(params.id))
    if (!job || job.recruiter_id !== RECRUITER_ID) return notFound()
    const body = await request.json()
    const errors = validate(body)
    if (Object.keys(errors).length) return invalid(errors)
    Object.assign(job, pick(body))
    return HttpResponse.json({ data: present(job, me.email) })
  }),

  http.patch('/api/jobs/:id/publish', async ({ params, request }) => {
    const me = who()
    if (!me) return unauthenticated()
    if (me.role !== 'recruiter') return forbidden()
    const job = jobs.find((j) => j.id === Number(params.id))
    if (!job || job.recruiter_id !== RECRUITER_ID) return notFound()
    const { published } = await request.json()
    if (published && job.deadline < today()) return invalid({ deadline: ['Update the deadline before publishing.'] })
    job.status = published ? 'published' : 'draft'
    return HttpResponse.json({ data: present(job, me.email) })
  }),

  http.delete('/api/jobs/:id', ({ params }) => {
    const me = who()
    if (!me) return unauthenticated()
    if (me.role !== 'recruiter') return forbidden()
    const index = jobs.findIndex((j) => j.id === Number(params.id) && j.recruiter_id === RECRUITER_ID)
    if (index === -1) return notFound()
    jobs.splice(index, 1)
    return new HttpResponse(null, { status: 204 })
  }),

  http.post('/api/applications', async ({ request }) => {
    const me = who()
    if (!me) return unauthenticated()
    if (me.role !== 'applicant') return forbidden()
    const { job_id, resume_id } = await request.json()
    const resume = resumeFor(me.email, resume_id)
    if (!resume || resumeStatus(resume) !== 'parsed') {
      return invalid({ resume_id: ['Choose one of your parsed resumes.'] })
    }
    const job = jobs.find((j) => j.id === Number(job_id))
    if (!job || job.status !== 'published' || job.deadline < today()) {
      return HttpResponse.json({ message: 'This job is not accepting applications.' }, { status: 422 })
    }
    const key = `${me.email}:${job.id}`
    if (applications.has(key)) {
      return HttpResponse.json({ message: 'You have already applied for this job.' }, { status: 409 })
    }
    applications.add(key)
    markUsed(resume.id)
    applicationCounts[job.id] = (applicationCounts[job.id] ?? 0) + 1
    return HttpResponse.json({ data: { id: Date.now(), job_id: job.id, status: 'submitted' } }, { status: 201 })
  }),
]