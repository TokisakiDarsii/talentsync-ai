import { http, HttpResponse } from 'msw'
import './interviews' // make sure the seeded data exists first
import { accounts } from './accountStore'
import { applications } from './applicationStore'
import { toCsv } from './csv'
import { REPORT_BUILDERS, isActiveVacancy, monthlyActivity, scopeFor, statusDistribution, upcomingOf } from './reportData'
import { jobs } from './jobs'

// Dev-only mock of the dashboard and report API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'
const ACTIVE_STATUSES = ['hired', 'rejected', 'withdrawn']

const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const forbidden = () => HttpResponse.json({ message: 'This action is unauthorized.' }, { status: 403 })
const notFound = () => HttpResponse.json({ message: 'Report not found.' }, { status: 404 })

function viewer() {
  const email = sessionStorage.getItem(KEY)
  const acc = email ? accounts[email] : null
  return acc ? { email, role: acc.role } : null
}

const appOf = (i) => applications.find((a) => a.id === i.application_id)

function presentInterview(i, v) {
  const a = appOf(i)
  return {
    id: i.id,
    start: i.start,
    end: i.end,
    type: i.type,
    job: { id: a.job.id, title: a.job.title },
    ...(v.role !== 'applicant' ? { applicant: { name: a.applicant_name } } : {}),
  }
}

const monthsParam = (url) => {
  const n = Number(url.searchParams.get('months'))
  return [3, 6, 12].includes(n) ? n : 6
}

function buildReport(type, v, url) {
  const builder = REPORT_BUILDERS[type]
  if (!builder) return null
  const { jobs: js, apps, ints } = scopeFor(v)
  return { type, columns: builder.columns, rows: builder.rows({ jobs: js, apps, ints, months: monthsParam(url) }) }
}

export const dashboardHandlers = [
  http.get('/api/dashboard', () => {
    const v = viewer()
    if (!v) return unauthenticated()
    const { jobs: js, apps, ints } = scopeFor(v)
    const upcoming = upcomingOf(ints)
    const hired = apps.filter((a) => a.status === 'hired').length
    const count = (status) => apps.filter((a) => a.status === status).length

    let stats
    if (v.role === 'admin') {
      const users = Object.values(accounts)
      stats = {
        total_users: users.length,
        recruiters: users.filter((u) => u.role === 'recruiter').length,
        applicants: users.filter((u) => u.role === 'applicant').length,
        job_postings: jobs.length,
        active_vacancies: jobs.filter(isActiveVacancy).length,
        applications: apps.length,
        hired,
      }
    } else if (v.role === 'recruiter') {
      stats = {
        active_jobs: js.filter(isActiveVacancy).length,
        applications: apps.length,
        under_review: count('under_review'),
        shortlisted: count('shortlisted'),
        upcoming_interviews: upcoming.length,
        hired,
      }
    } else {
      stats = {
        applications: apps.length,
        active_applications: apps.filter((a) => !ACTIVE_STATUSES.includes(a.status)).length,
        upcoming_interviews: upcoming.length,
        offers: count('offered') + hired,
      }
    }

    const data = { role: v.role, stats, upcoming_interviews: upcoming.slice(0, 5).map((i) => presentInterview(i, v)) }
    if (v.role !== 'applicant') {
      data.charts = {
        status_distribution: statusDistribution(apps).filter((r) => r.count > 0),
        monthly: monthlyActivity(apps, ints, 6),
      }
    }
    return HttpResponse.json({ data })
  }),

  http.get('/api/reports/:type', ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'applicant') return forbidden()
    const report = buildReport(params.type, v, new URL(request.url))
    return report ? HttpResponse.json({ data: report }) : notFound()
  }),

  http.get('/api/reports/:type/export', ({ params, request }) => {
    const v = viewer()
    if (!v) return unauthenticated()
    if (v.role === 'applicant') return forbidden()
    const report = buildReport(params.type, v, new URL(request.url))
    if (!report) return notFound()
    return new HttpResponse(toCsv(report.columns, report.rows), {
      headers: {
        'Content-Type': 'text/csv; charset=utf-8',
        'Content-Disposition': `attachment; filename="${params.type}.csv"`,
      },
    })
  }),
]