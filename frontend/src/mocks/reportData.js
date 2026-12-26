import { applications } from './applicationStore'
import { interviews } from './interviews'
import { jobs } from './jobs'
import { STATUS_META } from '../utils/applications'
import { nowLocal, todayKey } from '../utils/calendar'
import { formatMonth, lastMonths, percent } from '../utils/reports'

// Dev-only report calculations over the mock data. Follows docs/api-contract.md. Removed in phase I1.
const RECRUITER_ID = 2
const STAGES = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled', 'interview_completed', 'for_final_evaluation', 'offered', 'hired']

const reached = (app, stage) => app.history.some((h) => h.to_status === stage)
const monthOfIso = (iso) => {
  const d = new Date(iso)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}
const hireEntry = (app) => app.history.find((h) => h.to_status === 'hired')
export const isActiveVacancy = (job) => job.status === 'published' && job.deadline >= todayKey()
const jobState = (job) => (job.status === 'draft' ? 'Draft' : isActiveVacancy(job) ? 'Published' : 'Closed')

// Recruiters see data for their own jobs, admins see everything, applicants see only their own applications.
export function scopeFor(v) {
  if (v.role === 'applicant') {
    const apps = applications.filter((a) => a.applicant_email === v.email)
    const ids = new Set(apps.map((a) => a.id))
    return { jobs: [], apps, ints: interviews.filter((i) => ids.has(i.application_id)) }
  }
  const myJobs = v.role === 'recruiter' ? jobs.filter((j) => j.recruiter_id === RECRUITER_ID) : jobs
  const jobIds = new Set(myJobs.map((j) => j.id))
  const apps = applications.filter((a) => jobIds.has(a.job.id))
  const appIds = new Set(apps.map((a) => a.id))
  return { jobs: myJobs, apps, ints: interviews.filter((i) => appIds.has(i.application_id)) }
}

export const upcomingOf = (ints) =>
  ints
    .filter((i) => i.status === 'scheduled' && i.end > nowLocal())
    .sort((a, b) => (a.start < b.start ? -1 : 1))

export function statusDistribution(apps) {
  return Object.entries(STATUS_META).map(([status, meta]) => {
    const count = apps.filter((a) => a.status === status).length
    return { status, label: meta.label, count, share: percent(count, apps.length) }
  })
}

export function monthlyActivity(apps, ints, months) {
  return lastMonths(months).map((key) => ({
    month: formatMonth(key),
    applications: apps.filter((a) => monthOfIso(a.created_at) === key).length,
    interviews: ints.filter((i) => i.status === 'scheduled' && i.start.slice(0, 7) === key).length,
    hires: apps.filter((a) => hireEntry(a) && monthOfIso(hireEntry(a).created_at) === key).length,
  }))
}

export const REPORT_BUILDERS = {
  'applications-per-job': {
    columns: [
      { key: 'job', label: 'Job', type: 'text' },
      { key: 'state', label: 'Status', type: 'text' },
      { key: 'applications', label: 'Applications', type: 'number' },
      { key: 'shortlisted', label: 'Reached shortlist', type: 'number' },
      { key: 'hired', label: 'Hired', type: 'number' },
    ],
    rows: ({ jobs: js, apps }) =>
      js
        .map((j) => {
          const mine = apps.filter((a) => a.job.id === j.id)
          return {
            job: j.title,
            state: jobState(j),
            applications: mine.length,
            shortlisted: mine.filter((a) => reached(a, 'shortlisted')).length,
            hired: mine.filter((a) => a.status === 'hired').length,
          }
        })
        .sort((a, b) => b.applications - a.applications || a.job.localeCompare(b.job)),
  },

  'status-distribution': {
    columns: [
      { key: 'label', label: 'Status', type: 'text' },
      { key: 'count', label: 'Applications', type: 'number' },
      { key: 'share', label: 'Share of all applications', type: 'percent' },
    ],
    rows: ({ apps }) => statusDistribution(apps),
  },

  'monthly-activity': {
    columns: [
      { key: 'month', label: 'Month', type: 'text' },
      { key: 'applications', label: 'Applications received', type: 'number' },
      { key: 'interviews', label: 'Interviews scheduled', type: 'number' },
      { key: 'hires', label: 'Hires', type: 'number' },
    ],
    rows: ({ apps, ints, months }) => monthlyActivity(apps, ints, months),
  },

  conversion: {
    columns: [
      { key: 'stage', label: 'Stage reached', type: 'text' },
      { key: 'count', label: 'Applications', type: 'number' },
      { key: 'from_previous', label: 'Of previous stage', type: 'percent' },
      { key: 'from_start', label: 'Of all applications', type: 'percent' },
    ],
    rows: ({ apps }) => {
      const counts = STAGES.map((s) => apps.filter((a) => reached(a, s)).length)
      return STAGES.map((s, i) => ({
        stage: STATUS_META[s].label,
        count: counts[i],
        from_previous: i === 0 ? null : percent(counts[i], counts[i - 1]),
        from_start: percent(counts[i], counts[0]),
      }))
    },
  },

  interviews: {
    columns: [
      { key: 'outcome', label: 'Outcome', type: 'text' },
      { key: 'count', label: 'Interviews', type: 'number' },
      { key: 'share', label: 'Share of all interviews', type: 'percent' },
    ],
    rows: ({ ints }) => {
      const now = nowLocal()
      const c = { Upcoming: 0, Attended: 0, 'No-show': 0, 'Awaiting attendance record': 0, Cancelled: 0 }
      for (const i of ints) {
        if (i.status === 'cancelled') c.Cancelled++
        else if (i.attendance === 'attended') c.Attended++
        else if (i.attendance === 'no_show') c['No-show']++
        else if (i.end > now) c.Upcoming++
        else c['Awaiting attendance record']++
      }
      return Object.entries(c).map(([outcome, count]) => ({ outcome, count, share: percent(count, ints.length) }))
    },
  },

  hiring: {
    columns: [
      { key: 'job', label: 'Job', type: 'text' },
      { key: 'positions', label: 'Open positions', type: 'number' },
      { key: 'offers', label: 'Offers made', type: 'number' },
      { key: 'hired', label: 'Hired', type: 'number' },
      { key: 'fill_rate', label: 'Fill rate', type: 'percent' },
      { key: 'avg_days_to_hire', label: 'Avg. time to hire', type: 'days' },
    ],
    rows: ({ jobs: js, apps }) =>
      js
        .filter((j) => apps.some((a) => a.job.id === j.id))
        .map((j) => {
          const mine = apps.filter((a) => a.job.id === j.id)
          const hires = mine.filter((a) => a.status === 'hired')
          const days = hires.map((a) => (new Date(hireEntry(a).created_at) - new Date(a.created_at)) / 86400000)
          return {
            job: j.title,
            positions: j.positions,
            offers: mine.filter((a) => reached(a, 'offered')).length,
            hired: hires.length,
            fill_rate: percent(hires.length, j.positions),
            avg_days_to_hire: days.length ? Math.round((days.reduce((p, c) => p + c, 0) / days.length) * 10) / 10 : null,
          }
        })
        .sort((a, b) => b.hired - a.hired || a.job.localeCompare(b.job)),
  },
}