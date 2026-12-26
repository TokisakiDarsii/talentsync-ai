import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Briefcase, CalendarDays, CheckCircle2, ClipboardList, Eye, Gift, Star, Users } from 'lucide-react'
import { getDashboard } from '../api/dashboard'
import ReportChart from '../components/charts/ReportChart'
import GettingStarted from '../components/dashboard/GettingStarted'
import QuickActions from '../components/dashboard/QuickActions'
import RecentActivity from '../components/dashboard/RecentActivity'
import StatCard from '../components/dashboard/StatCard'
import UpcomingList from '../components/interviews/UpcomingList'
import Button from '../components/ui/Button'
import Card from '../components/ui/Card'
import Skeleton from '../components/ui/Skeleton'
import { useAuth } from '../context/AuthContext'
import { roleLabels } from '../layouts/navigation'

const CARDS = {
  admin: [
    { key: 'total_users', label: 'Total users', icon: Users },
    { key: 'recruiters', label: 'Recruiters', icon: Users },
    { key: 'applicants', label: 'Applicants', icon: Users },
    { key: 'job_postings', label: 'Job postings', icon: Briefcase },
    { key: 'active_vacancies', label: 'Active vacancies', icon: Briefcase },
    { key: 'applications', label: 'Applications', icon: ClipboardList },
    { key: 'hired', label: 'Hired candidates', icon: CheckCircle2 },
  ],
  recruiter: [
    { key: 'active_jobs', label: 'Active job postings', icon: Briefcase, to: '/recruiter/jobs' },
    { key: 'applications', label: 'Total applications', icon: ClipboardList, to: '/recruiter/applications' },
    { key: 'under_review', label: 'Under review', icon: Eye, to: '/recruiter/applications' },
    { key: 'shortlisted', label: 'Shortlisted', icon: Star, to: '/recruiter/applications' },
    { key: 'upcoming_interviews', label: 'Upcoming interviews', icon: CalendarDays, to: '/recruiter/interviews' },
    { key: 'hired', label: 'Hired applicants', icon: CheckCircle2, to: '/recruiter/applications' },
  ],
  applicant: [
    { key: 'applications', label: 'My applications', icon: ClipboardList, to: '/applicant/applications' },
    { key: 'active_applications', label: 'Active applications', icon: Eye, to: '/applicant/applications' },
    { key: 'upcoming_interviews', label: 'Upcoming interviews', icon: CalendarDays, to: '/applicant/interviews' },
    { key: 'offers', label: 'Offers received', icon: Gift, to: '/applicant/applications' },
  ],
}

const greeting = () => {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'
}
const today = () => new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' })

const statusSeries = [{ key: 'count', label: 'Applications' }]
const monthSeries = [{ key: 'applications', label: 'Applications' }]
const labelOf = (i) => i.applicant?.name ?? i.job.title

export default function Dashboard() {
  const { user } = useAuth()
  const [state, setState] = useState({ loading: true, error: null, data: null })

  const load = useCallback(async () => {
    setState((s) => ({ ...s, loading: true, error: null }))
    try {
      setState({ loading: false, error: null, data: await getDashboard() })
    } catch (err) {
      setState({ loading: false, error: err.message, data: null })
    }
  }, [])

  useEffect(() => { load() }, [load])

  const header = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 className="text-2xl font-semibold text-slate-900">{greeting()}, {user.name.split(' ')[0]}</h1>
        <p className="text-sm text-slate-500">{today()} | {roleLabels[user.role]}</p>
      </div>
      {user.role !== 'applicant' && (
        <Link to={`/${user.role}/reports`} className="rounded-lg border border-slate-300 bg-surface px-4 py-2 text-sm font-medium text-slate-700 transition-colors hover:border-slate-400 hover:bg-slate-100">
          View reports
        </Link>
      )}
    </div>
  )

  let body
  if (state.loading) {
    body = (
      <div role="status" aria-label="Loading dashboard" className="space-y-6">
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><Skeleton className="h-24" /><Skeleton className="h-24" /><Skeleton className="h-24" /></div>
        <Skeleton className="h-72" />
      </div>
    )
  } else if (state.error) {
    body = (
      <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
        <span>{state.error}</span>
        <Button variant="secondary" onClick={load}>Retry</Button>
      </div>
    )
  } else {
    const { stats, charts, upcoming_interviews: upcoming } = state.data
    body = (
      <>
        <div className={`grid gap-4 sm:grid-cols-2 ${user.role === 'admin' ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>
          {CARDS[user.role].map((c) => (
            <StatCard key={c.key} label={c.label} value={stats[c.key] ?? 0} icon={c.icon} to={c.to} />
          ))}
        </div>

        {user.role === 'admin' && (
          <div className="grid gap-5 lg:grid-cols-2">
            <Card title="Applications by status">
              <ReportChart kind="barh" data={charts.status_distribution} x="label" series={statusSeries}
                label="Bar chart of applications by status. The full table is on the Reports page." />
            </Card>
            <Card title="Applications by month">
              <ReportChart kind="line" data={charts.monthly} x="month" series={monthSeries}
                label="Line chart of applications received per month. The full table is on the Reports page." />
            </Card>
          </div>
        )}

        {user.role === 'recruiter' && (
          <div className="grid gap-5 lg:grid-cols-3">
            <Card title="Applications by status" className="lg:col-span-2">
              <ReportChart kind="barh" data={charts.status_distribution} x="label" series={statusSeries}
                label="Bar chart of applications by status. The full table is on the Reports page." />
            </Card>
            <UpcomingList items={upcoming} labelOf={labelOf} />
          </div>
        )}

        {user.role === 'applicant' && (
          <div className="grid gap-5 lg:grid-cols-2">
            <UpcomingList items={upcoming} labelOf={labelOf} />
            <RecentActivity />
          </div>
        )}
      </>
    )
  }

  return (
    <div className="space-y-6">
      {header}
      {user.role === 'applicant' && <GettingStarted />}
      <QuickActions role={user.role} />
      {body}
      {user.role !== 'applicant' && <RecentActivity />}
    </div>
  )
}