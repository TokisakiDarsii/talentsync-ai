import { http, HttpResponse } from 'msw'
import { RECRUITER, notify } from './notificationStore'
import './applications' // make sure the seeded applications exist first
import { accounts } from './accountStore'
import { applications } from './applicationStore'
import { jobs } from './jobs'

// Dev-only mock of the AI interview API. Follows docs/api-contract.md. Removed in phase I1.
// NOTE: question generation and scoring below are simple placeholders, not real AI.
// The real versions (local Ollama, job-related criteria only) are built in backend phase B5.
const KEY = 'mock_session_email'
const GENERATE_MS = 2500
const EVAL_MS = 2500
const CLOSED = ['hired', 'rejected', 'withdrawn']
const MAX_ANSWER = 2000
const DISCLAIMER = 'Generated from the written answers only, using job-related criteria. It can be wrong. Review the answers yourself; this is not a hiring decision.'

const sessions = []
let nextSessionId = 1
let nextQuestionId = 1

const iso = () => new Date().toISOString()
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

const appById = (id) => applications.find((a) => a.id === Number(id))

const BEHAVIORAL = [
  { competency: 'Teamwork', text: 'Describe a time you worked with a team to deliver something. What was your role and what was the outcome?' },
  { competency: 'Time management', text: 'Tell us about a time you had to meet a tight deadline. How did you prioritise your work?' },
  { competency: 'Problem solving', text: 'Describe a difficult problem you solved at work or in school. What steps did you take?' },
  { competency: 'Communication', text: 'Give an example of explaining something complex to someone unfamiliar with it. How did you approach it?' },
  { competency: 'Adaptability', text: 'Tell us about a time you had to learn something new quickly for a task. How did you go about it?' },
  { competency: 'Handling feedback', text: 'Describe feedback that was hard to hear. What did you change afterwards?' },
]

function makeQuestions(job, technical, behavioral) {
  const skills = job.required_skills.length ? job.required_skills : ['this role']
  const out = []
  for (let i = 0; i < technical; i++) {
    const skill = skills[i % skills.length]
    const round = Math.floor(i / skills.length)
    out.push({
      id: nextQuestionId++,
      kind: 'technical',
      competency: skill,
      parent_id: null,
      text: round === 0
        ? `Explain how you have used ${skill} in a project or task, and describe one challenge you faced.`
        : `What practices do you follow when working with ${skill}, and why do you follow them?`,
    })
  }
  for (let i = 0; i < behavioral; i++) {
    const item = BEHAVIORAL[i % BEHAVIORAL.length]
    out.push({ id: nextQuestionId++, kind: 'behavioral', competency: item.competency, parent_id: null, text: item.text })
  }
  return out
}

const wordsOf = (text) => text.trim().split(/\s+/).filter(Boolean)
const answeredIds = (s) => new Set(s.answers.map((a) => a.question_id))
const currentQuestion = (s) => {
  const done = answeredIds(s)
  return s.questions.find((q) => !done.has(q.id)) ?? null
}

function maybeFollowUp(s, question, text) {
  const followUps = s.questions.filter((q) => q.kind === 'follow_up').length
  if (question.kind === 'follow_up' || wordsOf(text).length >= 20 || followUps >= 2) return
  const followUp = {
    id: nextQuestionId++,
    kind: 'follow_up',
    competency: question.competency,
    parent_id: question.id,
    text: question.kind === 'technical'
      ? `Can you walk through a specific example of ${question.competency} in practice, including what you did and the result?`
      : 'Can you share a specific example, including what you did and what the result was?',
  }
  const index = s.questions.findIndex((q) => q.id === question.id)
  s.questions.splice(index + 1, 0, followUp)
}

// ---------- placeholder evaluation ----------
const CRITERIA = [
  ['relevance', 'Relevance'],
  ['technical_accuracy', 'Technical accuracy'],
  ['problem_solving', 'Problem-solving approach'],
  ['communication', 'Communication clarity'],
  ['completeness', 'Completeness of answer'],
]
const clamp = (x) => Math.max(1, Math.min(5, Math.round(x)))
const round1 = (x) => Math.round(x * 10) / 10

function scoreAnswer(q, text) {
  const n = wordsOf(text).length
  const lower = text.toLowerCase()
  const reasoning = (lower.match(/\b(because|so that|first|then|instead|result|trade-?off|decided|chose|therefore)\b/g) ?? []).length
  const mentions = lower.includes(q.competency.toLowerCase())
  return {
    relevance: clamp(1 + (n >= 10 ? 1 : 0) + (n >= 30 ? 1 : 0) + (mentions || q.kind === 'behavioral' ? 1 : 0) + (reasoning >= 1 ? 1 : 0)),
    technical_accuracy: q.kind === 'behavioral' ? null : clamp(1 + (mentions ? 2 : 0) + (n >= 30 ? 1 : 0) + (reasoning >= 2 ? 1 : 0)),
    problem_solving: clamp(1 + Math.min(3, reasoning) + (n >= 40 ? 1 : 0)),
    communication: clamp(2 + (n >= 15 ? 1 : 0) + (n >= 40 ? 1 : 0) - (n < 6 ? 1 : 0)),
    completeness: clamp(1 + Math.floor(n / 20)),
  }
}

function evaluate(s) {
  const rows = s.answers.map((a) => {
    const q = s.questions.find((x) => x.id === a.question_id)
    return { q, a, scores: scoreAnswer(q, a.answer) }
  })
  const avg = (key) => {
    const values = rows.map((r) => r.scores[key]).filter((v) => v !== null)
    return values.length ? round1(values.reduce((p, c) => p + c, 0) / values.length) : null
  }
  const criteria = CRITERIA.map(([key, label]) => ({ key, label, score: avg(key) }))
  const valid = criteria.map((c) => c.score).filter((v) => v !== null)
  const overall = valid.length ? round1(valid.reduce((p, c) => p + c, 0) / valid.length) : null

  const strengths = criteria.filter((c) => c.score !== null && c.score >= 4)
    .map((c) => `${c.label} was consistently solid (average ${c.score}/5).`)
  const concerns = criteria.filter((c) => c.score !== null && c.score <= 2.5)
    .map((c) => `${c.label} was weak in several answers (average ${c.score}/5).`)
  rows.filter((r) => wordsOf(r.a.answer).length < 10)
    .forEach((r) => concerns.push(`The answer on "${r.q.competency}" was very brief.`))
  const suggestions = [...new Set(rows.filter((r) => r.scores.completeness <= 2).map((r) => r.q.competency))]
    .map((c) => `Ask the candidate to elaborate on ${c} with a concrete example.`)

  return {
    generated_at: iso(),
    model: 'mock-evaluator (placeholder)',
    criteria,
    overall,
    answers: rows.map((r) => {
      const snippet = r.a.answer.trim().replace(/\s+/g, ' ')
      return {
        question_id: r.q.id,
        summary: `Candidate wrote ${wordsOf(r.a.answer).length} words. Opening: "${snippet.length > 140 ? `${snippet.slice(0, 137)}...` : snippet}"`,
        scores: r.scores,
      }
    }),
    strengths,
    concerns,
    suggestions,
    disclaimer: DISCLAIMER,
  }
}

// ---------- state helpers ----------
function sync(s) {
  if (s.status === 'generating' && Date.now() - s.created_ms >= GENERATE_MS) {
    s.status = 'ready'
    const invitedApp = appById(s.application_id)
    notify(invitedApp.applicant_email, {
      type: 'ai_interview_invited',
      title: 'AI interview invitation',
      body: `You have been invited to a short written interview for ${invitedApp.job.title}.`,
      data: { application_id: invitedApp.id, session_id: s.id },
    })
  }
}

function evalStatus(s) {
  if (!s.eval_started) return 'none'
  if (Date.now() - s.eval_started < EVAL_MS) return 'processing'
  return s.force_fail ? 'failed' : 'completed'
}

const presentQuestion = (q) => (q ? { id: q.id, kind: q.kind, competency: q.competency, text: q.text, parent_id: q.parent_id } : null)

function presentRecruiter(s) {
  sync(s)
  const app = appById(s.application_id)
  const status = evalStatus(s)
  if (status === 'completed' && !s.evaluation) s.evaluation = evaluate(s)
  return {
    id: s.id,
    application_id: s.application_id,
    applicant: { name: app.applicant_name },
    job: { title: app.job.title },
    status: s.status,
    created_at: s.created_at,
    started_at: s.started_at,
    submitted_at: s.submitted_at,
    question_count: s.questions.filter((q) => q.kind !== 'follow_up').length,
    questions: s.questions.map(presentQuestion),
    answers: s.answers.map((a) => ({ ...a })),
    evaluation_status: status,
    evaluation: status === 'completed' ? s.evaluation : null,
    reviewed_at: s.reviewed_at,
    reviewed_by: s.reviewed_by,
    recruiter_comment: s.recruiter_comment,
  }
}

function presentApplicant(s) {
  sync(s)
  const app = appById(s.application_id)
  return {
    id: s.id,
    application_id: s.application_id,
    job: { title: app.job.title },
    status: s.status,
    question_count: s.questions.filter((q) => q.kind !== 'follow_up').length,
    answered_count: s.answers.length,
  }
}

const present = (s, v) => (v.role === 'recruiter' ? presentRecruiter(s) : presentApplicant(s))

// Applicants only see sessions that are ready or later, and only their own.
function visibleTo(v, s) {
  sync(s)
  if (v.role === 'recruiter') return true
  const app = appById(s.application_id)
  return app?.applicant_email === v.email && !['generating', 'generation_failed'].includes(s.status)
}

const findVisible = (v, id) => {
  const s = sessions.find((x) => x.id === Number(id))
  return s && visibleTo(v, s) ? s : null
}

// ---------- seed: one completed interview so the review page can be tried right away ----------
const bianca = applications.find((a) => a.applicant_name === 'Bianca Torres')
if (bianca) {
  const job = jobs.find((j) => j.id === bianca.job.id)
  const questions = makeQuestions(job, 2, 2)
  const texts = [
    'I wrote the test plan for our last release. First I listed the risky features, then I decided which flows needed regression coverage because those had caused most of our bugs. We reviewed it with the developers before testing started.',
    'I used Cypress to automate login and checkout flows.',
    'In my capstone group I handled testing while others built features. I set up a shared bug list and we met twice a week, which helped us fix the main issues before the demo.',
    'I made a schedule with milestones and tested the most important parts first.',
  ]
  const day = 86400000
  sessions.push({
    id: nextSessionId++,
    application_id: bianca.id,
    status: 'submitted',
    created_ms: Date.now() - 3 * day,
    created_at: new Date(Date.now() - 3 * day).toISOString(),
    started_at: new Date(Date.now() - 2 * day).toISOString(),
    submitted_at: new Date(Date.now() - day).toISOString(),
    questions,
    answers: questions.map((q, i) => ({ question_id: q.id, answer: texts[i], answered_at: new Date(Date.now() - day).toISOString() })),
    eval_started: Date.now() - day,
    force_fail: false,
    evaluation: null,
    reviewed_at: null,
    reviewed_by: null,
    recruiter_comment: '',
  })
}

export const aiInterviewHandlers = [
  http.get('/api/interview-sessions', ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'admin') return forbidden()
    const applicationId = new URL(request.url).searchParams.get('application_id')
    const rows = sessions
      .filter((s) => visibleTo(v, s))
      .filter((s) => !applicationId || s.application_id === Number(applicationId))
    return HttpResponse.json({ data: rows.map((s) => present(s, v)) })
  }),

  http.get('/api/interview-sessions/:id', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'admin') return forbidden()
    const s = findVisible(v, params.id)
    return s ? HttpResponse.json({ data: present(s, v) }) : notFound()
  }),

  http.post('/api/ai/interview/generate', async ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const body = await request.json()
    const t = Number(body.technical_count)
    const b = Number(body.behavioral_count)

    const errors = {}
    if (!Number.isInteger(t) || t < 0 || t > 6) errors.technical_count = ['Technical questions must be a whole number from 0 to 6.']
    if (!Number.isInteger(b) || b < 0 || b > 6) errors.behavioral_count = ['Behavioral questions must be a whole number from 0 to 6.']
    if (!errors.technical_count && !errors.behavioral_count && (t + b < 1 || t + b > 8)) {
      errors.total = ['Choose between 1 and 8 questions in total.']
    }
    const app = appById(body.application_id)
    if (!app) errors.application_id = ['Application not found.']
    else if (CLOSED.includes(app.status)) errors.application_id = ['AI interviews are only available for active applications.']
    if (Object.keys(errors).length) return invalid(errors)

    if (sessions.some((s) => s.application_id === app.id)) {
      return conflict('An AI interview already exists for this application.')
    }

    const job = jobs.find((j) => j.id === app.job.id)
    const s = {
      id: nextSessionId++,
      application_id: app.id,
      status: 'generating',
      created_ms: Date.now(),
      created_at: iso(),
      started_at: null,
      submitted_at: null,
      questions: makeQuestions(job, t, b),
      answers: [],
      eval_started: null,
      force_fail: false,
      evaluation: null,
      reviewed_at: null,
      reviewed_by: null,
      recruiter_comment: '',
    }
    sessions.push(s)
    return HttpResponse.json({ data: presentRecruiter(s) }, { status: 202 })
  }),

  http.post('/api/ai/interview/evaluate', async ({ request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const { session_id } = await request.json()
    const s = sessions.find((x) => x.id === Number(session_id))
    if (!s) return notFound()
    if (s.status !== 'submitted') return conflict('Only submitted interviews can be evaluated.')
    const status = evalStatus(s)
    if (status === 'processing') return conflict('The evaluation is already running.')
    if (status === 'completed') return conflict('This interview has already been evaluated.')
    s.force_fail = false
    s.evaluation = null
    s.eval_started = Date.now()
    return HttpResponse.json({ data: presentRecruiter(s) }, { status: 202 })
  }),

  http.delete('/api/interview-sessions/:id', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const s = sessions.find((x) => x.id === Number(params.id))
    if (!s) return notFound()
    sync(s)
    if (!['ready', 'generation_failed'].includes(s.status)) {
      return conflict('Only interviews that have not started can be discarded.')
    }
    sessions.splice(sessions.indexOf(s), 1)
    return new HttpResponse(null, { status: 204 })
  }),

  http.put('/api/interview-sessions/:id/review', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'recruiter') return forbidden()
    const s = sessions.find((x) => x.id === Number(params.id))
    if (!s) return notFound()
    if (!['submitted', 'abandoned'].includes(s.status)) return conflict('Only finished interviews can be reviewed.')
    const { comment } = await request.json()
    if (comment && comment.length > 1000) return invalid({ comment: ['The comment may not be greater than 1000 characters.'] })
    s.recruiter_comment = (comment ?? '').trim()
    s.reviewed_at = iso()
    s.reviewed_by = v.name
    return HttpResponse.json({ data: presentRecruiter(s) })
  }),

  http.post('/api/interview-sessions/:id/start', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const s = findVisible(v, params.id)
    if (!s) return notFound()
    if (s.status !== 'ready') {
      return conflict(s.status === 'in_progress'
        ? 'This interview has already been started and cannot be resumed.'
        : 'This interview is not available to start.')
    }
    s.status = 'in_progress'
    s.started_at = iso()
    return HttpResponse.json({ data: presentApplicant(s), question: presentQuestion(currentQuestion(s)) })
  }),

  http.post('/api/interview-sessions/:id/answers', async ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const s = findVisible(v, params.id)
    if (!s) return notFound()
    if (s.status !== 'in_progress') return conflict('This interview is not in progress.')

    const { question_id, answer } = await request.json()
    const current = currentQuestion(s)
    if (!current || current.id !== Number(question_id)) return conflict('That is not the current question.')
    if (typeof answer !== 'string' || !answer.trim()) return invalid({ answer: ['Write an answer before continuing.'] })
    if (answer.length > MAX_ANSWER) return invalid({ answer: [`Answers can be at most ${MAX_ANSWER} characters.`] })

    s.answers.push({ question_id: current.id, answer: answer.trim(), answered_at: iso() })
    maybeFollowUp(s, current, answer)
    const next = currentQuestion(s)
    return HttpResponse.json({
      data: { done: !next, question: presentQuestion(next), answered_count: s.answers.length },
    })
  }),

  http.post('/api/interview-sessions/:id/submit', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const s = findVisible(v, params.id)
    if (!s) return notFound()
    if (s.status !== 'in_progress') return conflict('This interview is not in progress.')
    if (currentQuestion(s)) return conflict('Answer every question before submitting.')
    s.status = 'submitted'
    s.submitted_at = iso()
    const finishedApp = appById(s.application_id)
    notify(RECRUITER, {
      type: 'ai_interview_submitted',
      title: 'AI interview submitted',
      body: `${finishedApp.applicant_name} finished the AI interview for ${finishedApp.job.title}.`,
      data: { application_id: finishedApp.id, session_id: s.id },
    })
    s.eval_started = Date.now()
    s.force_fail = s.answers.some((a) => /\[fail\]/i.test(a.answer)) // dev trigger to see the failed-evaluation state
    return HttpResponse.json({ data: presentApplicant(s) })
  }),

  http.post('/api/interview-sessions/:id/abandon', ({ params }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role !== 'applicant') return forbidden()
    const s = findVisible(v, params.id)
    if (!s) return notFound()
    if (s.status === 'in_progress') {
      s.status = 'abandoned'
      const endedApp = appById(s.application_id)
      notify(RECRUITER, {
        type: 'ai_interview_abandoned',
        title: 'AI interview ended early',
        body: `${endedApp.applicant_name} did not finish the AI interview for ${endedApp.job.title}.`,
        data: { application_id: endedApp.id, session_id: s.id },
      })
    } // idempotent for every other status
    return HttpResponse.json({ data: presentApplicant(s) })
  }),
]