import { http, HttpResponse } from 'msw'
import './applications' // make sure the seeded applications exist first
import { accounts } from './accountStore'
import { applications } from './applicationStore'
import { jobs } from './jobs'
import { THRESHOLDS, levelOf } from '../utils/matching'

// Dev-only mock of the matching API. Follows docs/api-contract.md. Removed in phase I1.
// The scoring below is real rule-based logic over job-related criteria only. The written explanation is template text;
// the real local-AI explanation (Ollama) is built in backend phase B5.
const KEY = 'mock_session_email'
const RUN_MS = 2200
const CLOSED = ['hired', 'rejected', 'withdrawn']
const DISCLAIMER = 'Scores are calculated from job-related criteria only (skills, experience, education). They support your decision and never decide anything. Review the application yourself.'

export const matchingSettings = {
  weights: { required_skills: 45, preferred_skills: 15, experience: 25, education: 15 },
}
const LABELS = {
  required_skills: 'Required skills',
  preferred_skills: 'Preferred skills',
  experience: 'Relevant experience',
  education: 'Education',
}

const matches = new Map()

const EDU_RANK = { none: 0, high_school: 1, associate: 2, bachelor: 3, master: 4, doctorate: 5 }
const EDU_LABEL = ['No requirement', 'High school', 'Associate degree', "Bachelor's degree", "Master's degree", 'Doctorate']

const ALIASES = {
  js: 'javascript', ts: 'typescript', reactjs: 'react', 'react.js': 'react', nodejs: 'node', 'node.js': 'node',
  tailwind: 'tailwind css', tailwindcss: 'tailwind css', postgres: 'postgresql',
}
const norm = (s) => {
  const k = String(s).trim().toLowerCase().replace(/\s+/g, ' ')
  return ALIASES[k] ?? k
}

function yearsOf(experience) {
  const nowYear = new Date().getFullYear()
  let total = 0
  let found = false
  for (const e of experience) {
    const m = /(\d{4})\s*(?:-|to)\s*(\d{4}|present|current|now)/i.exec(e.period ?? '')
    if (!m) continue
    const start = Number(m[1])
    const end = /^\d/.test(m[2]) ? Number(m[2]) : nowYear
    total += Math.max(0, end - start)
    found = true
  }
  return found ? total : null
}

function degreeRank(text) {
  const t = text.toLowerCase()
  if (/ph\.?d|doctor/.test(t)) return 5
  if (/master|\bmba\b|\bm\.?s\.?\b/.test(t)) return 4
  if (/bachelor|\bb\.?s\.?\b|bsc/.test(t)) return 3
  if (/associate|diploma/.test(t)) return 2
  if (/high school|secondary/.test(t)) return 1
  return 0
}

function highestDegree(education) {
  const best = Math.max(0, ...education.map((e) => degreeRank(`${e.degree ?? ''} ${e.field ?? ''}`)))
  return best > 0 ? best : null
}

const pct = (a, b) => Math.round((a / b) * 100)

function compute(app, job) {
  const x = app.extraction
  const terms = new Set([...x.skills, ...(x.keywords ?? []), ...(x.certifications ?? [])].map(norm))
  const has = (skill) => terms.has(norm(skill))
  const req = job.required_skills
  const pref = job.preferred_skills
  const reqHit = req.filter(has)
  const reqMiss = req.filter((s) => !has(s))
  const prefHit = pref.filter(has)
  const prefMiss = pref.filter((s) => !has(s))
  const have = yearsOf(x.experience ?? [])
  const need = job.min_experience_years
  const found = highestDegree(x.education ?? [])
  const needRank = EDU_RANK[job.education_level]

  const raw = {
    required_skills: {
      score: req.length ? pct(reqHit.length, req.length) : null,
      detail: `${reqHit.length} of ${req.length} required skills found in the resume.`,
    },
    preferred_skills: {
      score: pref.length ? pct(prefHit.length, pref.length) : null,
      detail: pref.length ? `${prefHit.length} of ${pref.length} preferred skills found.` : 'This job lists no preferred skills.',
    },
    experience:
      need === 0
        ? { score: null, detail: 'This job has no minimum experience requirement.' }
        : have === null
          ? { score: null, detail: 'Years of experience could not be read from the resume.' }
          : { score: Math.min(100, pct(have, need)), detail: `About ${have} year${have === 1 ? '' : 's'} found against ${need} required (estimated from the listed periods).` },
    education:
      needRank === 0
        ? { score: null, detail: 'This job has no education requirement.' }
        : found === null
          ? { score: null, detail: 'No degree was found in the resume details.' }
          : {
              score: found >= needRank ? 100 : found === needRank - 1 ? 60 : found === needRank - 2 ? 30 : 0,
              detail: `Highest level found: ${EDU_LABEL[found]}. Required: ${EDU_LABEL[needRank]}.`,
            },
  }

  const criteria = Object.keys(LABELS).map((key) => ({
    key,
    label: LABELS[key],
    weight: matchingSettings.weights[key],
    score: raw[key].score,
    detail: raw[key].detail,
  }))
  const applicable = criteria.filter((c) => c.score !== null)
  const totalWeight = applicable.reduce((s, c) => s + c.weight, 0)
  const overall = totalWeight ? Math.round(applicable.reduce((s, c) => s + c.score * c.weight, 0) / totalWeight) : null

  const reviewPoints = []
  if (!x.verified) reviewPoints.push('The applicant has not confirmed their resume details.')
  if (typeof x.confidence === 'number' && x.confidence < 0.7) {
    reviewPoints.push(`Automatic extraction confidence was ${Math.round(x.confidence * 100)}%. Check the resume itself.`)
  }
  if (reqMiss.length) reviewPoints.push('Missing skills may appear under different names. Check the resume before drawing conclusions.')
  if (have === null && need > 0) reviewPoints.push('Years of experience could not be read, so experience was not scored.')
  if (found === null && needRank > 0) reviewPoints.push('No degree was detected, so education was not scored.')
  if (have !== null && need > 0) reviewPoints.push('Years of experience are estimated from the listed periods.')

  const strengths = []
  if (reqHit.length) strengths.push(`Matches ${reqHit.length} of ${req.length} required skills.`)
  if (prefHit.length) strengths.push(`Also has ${prefHit.length} preferred skill${prefHit.length === 1 ? '' : 's'}.`)
  if (have !== null && need > 0 && have >= need) strengths.push('Meets the minimum experience.')

  const explanation = [
    `${reqHit.length} of ${req.length} required skills matched${reqHit.length ? ` (${reqHit.join(', ')})` : ''}${reqMiss.length ? `; not found: ${reqMiss.join(', ')}` : ''}.`,
    pref.length ? `${prefHit.length} of ${pref.length} preferred skills matched.` : null,
    raw.experience.detail,
    raw.education.detail,
    'This is a rule-based summary of the resume details, not a hiring decision.',
  ].filter(Boolean).join(' ')

  const count = (n, one, many) => `${n} ${n === 1 ? one : many}`
  return {
    overall,
    level: overall === null ? null : levelOf(overall),
    criteria,
    matching_skills: reqHit,
    missing_skills: reqMiss,
    preferred_matching: prefHit,
    preferred_missing: prefMiss,
    experience_years: have,
    analysis: {
      summary: `The resume lists ${count(x.skills.length, 'skill', 'skills')}, ${count((x.experience ?? []).length, 'work entry', 'work entries')}, ${count((x.education ?? []).length, 'education entry', 'education entries')} and ${count((x.certifications ?? []).length, 'certification', 'certifications')}.`,
      strengths,
      review_points: reviewPoints,
    },
    explanation,
  }
}

const iso = () => new Date().toISOString()
const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = (what = 'Application') => HttpResponse.json({ message: `${what} not found.` }, { status: 404 })
const conflict = (message) => HttpResponse.json({ message }, { status: 409 })
const invalid = (errors) => HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })

function recruiter() {
  const email = sessionStorage.getItem(KEY)
  const acc = email ? accounts[email] : null
  if (!acc) return [null, unauthenticated()]
  if (acc.role !== 'recruiter') return [null, forbidden()]
  return [acc, null]
}

const appById = (id) => applications.find((a) => a.id === Number(id))
const jobOf = (app) => jobs.find((j) => j.id === app.job.id)
const ownedApp = (id) => {
  const app = appById(id)
  return app && jobOf(app)?.recruiter_id === 2 ? app : null
}

function sync(m) {
  if (m.status !== 'processing' || Date.now() - m.started < RUN_MS) return
  const app = appById(m.application_id)
  if (/\[fail-match\]/i.test(app.cover_letter ?? '')) {
    m.status = 'failed'
    m.error = 'The analysis could not be completed.'
    return
  }
  Object.assign(m, compute(app, jobOf(app)), { status: 'completed', generated_at: iso(), error: null })
}

function present(m) {
  sync(m)
  const { started, ...rest } = m
  return {
    ...rest,
    weights: matchingSettings.weights,
    thresholds: THRESHOLDS,
    disclaimer: DISCLAIMER,
    model: 'rules-v1 (placeholder explanation)',
  }
}

const startRun = (app) => {
  const previous = matches.get(app.id)
  const m = { application_id: app.id, status: 'processing', started: Date.now(), override: previous?.override ?? null }
  matches.set(app.id, m)
  return m
}

// Give the seeded sample applicants different resumes so a ranking has something to rank.
const PROFILES = {
  'Maria Santos': { skills: ['React', 'JavaScript', 'CSS', 'TypeScript', 'Testing'], period: '2023 - 2025', degree: "Bachelor's degree" },
  'Juan Dela Cruz': { skills: ['JavaScript', 'HTML', 'CSS', 'jQuery'], period: '2023 - 2024', degree: 'Associate degree' },
  'Angela Reyes': { skills: ['React', 'JavaScript', 'Tailwind CSS', 'Testing', 'Jest'], period: '2022 - 2025', degree: "Bachelor's degree" },
  'Mark Villanueva': { skills: ['PHP', 'Laravel', 'MySQL', 'Git'], period: '2020 - 2025', degree: "Bachelor's degree" },
  'Sofia Garcia': { skills: ['PHP', 'WordPress', 'MySQL'], period: '2024 - 2025', degree: 'Associate degree' },
  'Daniel Cruz': { skills: ['Figma', 'Wireframing', 'Prototyping'], period: '2023 - 2025', degree: 'Associate degree' },
  'Patricia Lim': { skills: ['SEO', 'Content marketing', 'Google Ads', 'Copywriting'], period: '2024 - 2025', degree: "Bachelor's degree" },
  'Carlo Mendoza': { skills: ['SQL', 'Excel', 'Python', 'Tableau'], period: '2023 - 2025', degree: "Bachelor's degree" },
  'Bianca Torres': { skills: ['Test planning', 'Cypress', 'Bug reporting'], period: '2022 - 2025', degree: "Bachelor's degree" },
  'Paolo Ramos': { skills: ['Recruitment', 'Documentation', 'Communication', 'HRIS'], period: '2021 - 2024', degree: "Bachelor's degree" },
}
applications.forEach((a) => {
  const p = PROFILES[a.applicant_name]
  if (!p) return
  a.extraction = {
    ...a.extraction,
    skills: p.skills,
    education: [{ institution: 'Sample University', degree: p.degree, field: '', year: '2021' }],
    experience: [{ company: 'Sample Company', title: 'Experience', period: p.period, description: '' }],
    certifications: [],
    keywords: [],
  }
})

export const matchingHandlers = [
  http.get('/api/applications/:id/match', ({ params }) => {
    const [, err] = recruiter()
    if (err) return err
    const app = ownedApp(params.id)
    if (!app) return notFound()
    const m = matches.get(app.id)
    return HttpResponse.json({ data: m ? present(m) : null })
  }),

  http.post('/api/ai/candidate-matching', async ({ request }) => {
    const [, err] = recruiter()
    if (err) return err
    const body = await request.json()

    if (body.job_id) {
      const job = jobs.find((j) => j.id === Number(body.job_id) && j.recruiter_id === 2)
      if (!job) return notFound('Job')
      let queued = 0
      for (const app of applications.filter((a) => a.job.id === job.id && !CLOSED.includes(a.status))) {
        const existing = matches.get(app.id)
        if (existing) {
          sync(existing)
          if (existing.status !== 'failed') continue
        }
        startRun(app)
        queued++
      }
      return HttpResponse.json({ data: { queued } }, { status: 202 })
    }

    const app = ownedApp(body.application_id)
    if (!app) return invalid({ application_id: ['Application not found.'] })
    const existing = matches.get(app.id)
    if (existing) {
      sync(existing)
      if (existing.status === 'processing') return conflict('The analysis is already running.')
    }
    return HttpResponse.json({ data: present(startRun(app)) }, { status: 202 })
  }),

  http.put('/api/applications/:id/match/override', async ({ params, request }) => {
    const [acc, err] = recruiter()
    if (err) return err
    const app = ownedApp(params.id)
    if (!app) return notFound()
    const m = matches.get(app.id)
    if (m) sync(m)
    if (!m || m.status !== 'completed') return conflict('Run the AI analysis before adding your own assessment.')
    const { level, reason } = await request.json()
    const errors = {}
    if (!['strong', 'partial', 'weak'].includes(level)) errors.level = ['Choose your assessment.']
    if (!reason?.trim()) errors.reason = ['Explain your reasoning.']
    else if (reason.length > 500) errors.reason = ['The reason may not be greater than 500 characters.']
    if (Object.keys(errors).length) return invalid(errors)
    m.override = { level, reason: reason.trim(), by: acc.name, at: iso() }
    return HttpResponse.json({ data: present(m) })
  }),

  http.delete('/api/applications/:id/match/override', ({ params }) => {
    const [, err] = recruiter()
    if (err) return err
    const app = ownedApp(params.id)
    if (!app) return notFound()
    const m = matches.get(app.id)
    if (!m) return notFound('Analysis')
    m.override = null
    return HttpResponse.json({ data: present(m) })
  }),

  http.get('/api/jobs/:id/ranking', ({ params }) => {
    const [, err] = recruiter()
    if (err) return err
    const job = jobs.find((j) => j.id === Number(params.id) && j.recruiter_id === 2)
    if (!job) return notFound('Job')

    const rows = applications
      .filter((a) => a.job.id === job.id)
      .map((a) => {
        const m = matches.get(a.id)
        if (m) sync(m)
        return {
          application_id: a.id,
          applicant: { name: a.applicant_name, email: a.applicant_email },
          status: a.status,
          match: m
            ? {
                status: m.status,
                overall: m.overall ?? null,
                level: m.level ?? null,
                matching_skills_count: m.matching_skills?.length ?? 0,
                missing_skills_count: m.missing_skills?.length ?? 0,
                override_level: m.override?.level ?? null,
              }
            : null,
        }
      })
      .sort((a, b) => {
        const sa = a.match?.status === 'completed' ? a.match.overall ?? -1 : -2
        const sb = b.match?.status === 'completed' ? b.match.overall ?? -1 : -2
        return sb - sa || a.application_id - b.application_id
      })

    return HttpResponse.json({ data: { job: { id: job.id, title: job.title }, weights: matchingSettings.weights, rows } })
  }),
]