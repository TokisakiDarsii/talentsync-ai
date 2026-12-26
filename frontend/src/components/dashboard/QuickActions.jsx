import { Link } from 'react-router-dom'
import { ArrowRight, Bell, CalendarDays, ClipboardList, ListOrdered, Plus, Search, TrendingUp, Upload, User, Users } from 'lucide-react'

const ACTIONS = {
  admin: [
    { to: '/admin/reports', title: 'View reports', text: 'Applications, interviews and hiring at a glance.', icon: TrendingUp },
    { to: '/admin/notifications', title: 'Notifications', text: 'Everything that needs your attention.', icon: Bell },
    { to: '/admin/profile', title: 'Your profile', text: 'Update your details and password.', icon: User },
  ],
  recruiter: [
    { to: '/recruiter/jobs/new', title: 'Post a job', text: 'Create a vacancy and publish it when ready.', icon: Plus },
    { to: '/recruiter/applications', title: 'Review applications', text: 'See who applied and move them forward.', icon: Users },
    { to: '/recruiter/ranking', title: 'Rank candidates', text: 'Compare candidates on job-related criteria.', icon: ListOrdered },
    { to: '/recruiter/interviews', title: 'Schedule interviews', text: 'Open the calendar and book a time.', icon: CalendarDays },
  ],
  applicant: [
    { to: '/applicant/jobs', title: 'Browse jobs', text: 'Search by keyword, category and location.', icon: Search },
    { to: '/applicant/resumes', title: 'Upload a resume', text: 'PDF or DOCX, up to 5 MB.', icon: Upload },
    { to: '/applicant/applications', title: 'Track applications', text: 'Every status change, with the recruiter remarks.', icon: ClipboardList },
    { to: '/applicant/interviews', title: 'My interviews', text: 'Dates, times and instructions.', icon: CalendarDays },
  ],
}

export default function QuickActions({ role }) {
  const actions = ACTIONS[role] ?? []
  const columns = actions.length === 4 ? 'sm:grid-cols-2 xl:grid-cols-4' : 'sm:grid-cols-2 lg:grid-cols-3'

  return (
    <section aria-label="Quick actions" className={`grid gap-3 ${columns}`}>
      {actions.map(({ to, title, text, icon: Icon }) => (
        <Link
          key={to}
          to={to}
          className="group flex items-start gap-3 rounded-xl border border-slate-200 bg-surface p-4 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md"
        >
          <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-brand-50 text-brand-700 transition-colors duration-200 group-hover:bg-brand-600 group-hover:text-white">
            <Icon className="h-5 w-5" aria-hidden="true" />
          </span>
          <span className="min-w-0 flex-1">
            <span className="block text-sm font-semibold text-slate-900">{title}</span>
            <span className="mt-0.5 block text-sm text-slate-500">{text}</span>
          </span>
          <ArrowRight className="mt-1 h-4 w-4 shrink-0 text-slate-400 transition duration-200 group-hover:translate-x-1 group-hover:text-brand-700" aria-hidden="true" />
        </Link>
      ))}
    </section>
  )
}