import { Link, NavLink } from 'react-router-dom'
import { Briefcase, ChevronRight, X } from 'lucide-react'
import { useAuth } from '../context/AuthContext'
import { roleLabels } from './navigation'

export default function Sidebar({ items, open, onClose }) {
  const { user } = useAuth()
  const initials = user ? user.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() : ''

  return (
    <>
      {open && <div className="animate-fade fixed inset-0 z-30 bg-black/40 backdrop-blur-sm lg:hidden" onClick={onClose} aria-hidden="true" />}
      <aside
        aria-label="Sidebar"
        className={`fixed inset-y-0 left-0 z-40 flex w-64 transform flex-col border-r border-slate-200/70 bg-surface/90 backdrop-blur-xl transition-transform duration-300 lg:translate-x-0 ${open ? 'translate-x-0' : '-translate-x-full'}`}
      >
        <div className="flex h-16 items-center justify-between px-5">
          <div className="flex items-center gap-2.5 text-lg font-semibold text-slate-900">
            <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white">
              <Briefcase className="h-4 w-4" aria-hidden="true" />
            </span>
            RecruitAI
          </div>
          <button type="button" onClick={onClose} aria-label="Close menu" className="rounded p-1 text-slate-500 hover:bg-slate-100 lg:hidden">
            <X className="h-5 w-5" aria-hidden="true" />
          </button>
        </div>

        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-2" aria-label="Main">
          {items.map(({ to, label, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              onClick={onClose}
              className={({ isActive }) =>
                `group relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${isActive ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'}`
              }
            >
              {({ isActive }) => (
                <>
                  <span
                    aria-hidden="true"
                    className={`absolute left-0 top-1/2 h-5 w-1 -translate-y-1/2 rounded-r-full bg-brand-600 transition-opacity duration-200 ${isActive ? 'opacity-100' : 'opacity-0 group-hover:opacity-40'}`}
                  />
                  <Icon className="h-5 w-5 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                  {label}
                </>
              )}
            </NavLink>
          ))}
        </nav>

        {user && (
          <Link
            to={`/${user.role}/profile`}
            onClick={onClose}
            className="group m-3 flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50/70 p-3 transition-colors hover:border-brand-300 hover:bg-brand-50/60"
          >
            <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-600 text-xs font-semibold text-white ring-2 ring-transparent transition duration-200 group-hover:ring-brand-200">{initials}</span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-medium text-slate-900">{user.name}</span>
              <span className="block truncate text-xs text-slate-500">{roleLabels[user.role]}</span>
            </span>
            <ChevronRight className="h-4 w-4 shrink-0 text-slate-400 transition duration-200 group-hover:translate-x-0.5 group-hover:text-brand-700" aria-hidden="true" />
          </Link>
        )}
      </aside>
    </>
  )
}