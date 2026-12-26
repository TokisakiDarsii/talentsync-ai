import { Bell, Briefcase, CalendarDays, ClipboardList, FileText, LayoutDashboard, ListOrdered, Search, TrendingUp, User, Users } from 'lucide-react'

// Each phase adds its own entries. Only pages that exist and work are listed.
export const navigation = {
  admin: [
    { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: '/admin/recruiters', label: 'Manage Recruiters', icon: Users },
    { to: '/admin/reports', label: 'Reports', icon: TrendingUp },
    { to: '/admin/notifications', label: 'Notifications', icon: Bell },
    { to: '/admin/profile', label: 'Profile', icon: User },
  ],
  recruiter: [
    { to: '/recruiter', label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: '/recruiter/jobs', label: 'Job postings', icon: Briefcase },
    { to: '/recruiter/applications', label: 'Applications', icon: Users },
    { to: '/recruiter/ranking', label: 'Candidate ranking', icon: ListOrdered },
    { to: '/recruiter/interviews', label: 'Interviews', icon: CalendarDays },
    { to: '/recruiter/reports', label: 'Reports', icon: TrendingUp },
    { to: '/recruiter/notifications', label: 'Notifications', icon: Bell },
    { to: '/recruiter/profile', label: 'Profile', icon: User },
  ],
  applicant: [
    { to: '/applicant', label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: '/applicant/jobs', label: 'Browse jobs', icon: Search },
    { to: '/applicant/resumes', label: 'My resumes', icon: FileText },
    { to: '/applicant/applications', label: 'My applications', icon: ClipboardList },
    { to: '/applicant/interviews', label: 'My interviews', icon: CalendarDays },
    { to: '/applicant/notifications', label: 'Notifications', icon: Bell },
    { to: '/applicant/profile', label: 'Profile', icon: User },
  ],
}

export const roleLabels = {
  admin: 'Administrator',
  recruiter: 'Recruiter / HR',
  applicant: 'Applicant',
}
// "G then a letter" jumps to a page. Used by the keyboard shortcuts and listed in the help dialog.
export const goShortcuts = {
  admin: { d: '/admin', m: '/admin/recruiters', r: '/admin/reports', n: '/admin/notifications', p: '/admin/profile' },
  recruiter: {
    d: '/recruiter',
    j: '/recruiter/jobs',
    a: '/recruiter/applications',
    c: '/recruiter/ranking',
    i: '/recruiter/interviews',
    r: '/recruiter/reports',
    n: '/recruiter/notifications',
    p: '/recruiter/profile',
  },
  applicant: {
    d: '/applicant',
    j: '/applicant/jobs',
    r: '/applicant/resumes',
    a: '/applicant/applications',
    i: '/applicant/interviews',
    n: '/applicant/notifications',
    p: '/applicant/profile',
  },
}
