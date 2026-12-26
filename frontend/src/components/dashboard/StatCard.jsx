import { Link } from 'react-router-dom'
import useCountUp from '../../hooks/useCountUp'

export default function StatCard({ label, value, icon: Icon, to }) {
  const shown = useCountUp(Number(value) || 0)
  const body = (
    <div className="flex items-center gap-4">
      <span className={`grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-brand-50 text-brand-700 transition-colors duration-200 ${to ? 'group-hover:bg-brand-600 group-hover:text-white' : ''}`}>
        {Icon && <Icon className="h-5 w-5" aria-hidden="true" />}
      </span>
      <div className="min-w-0">
        <p className="text-2xl font-semibold tabular-nums text-slate-900">{shown}</p>
        <p className="truncate text-sm text-slate-500">{label}</p>
      </div>
    </div>
  )
  const base = 'block rounded-xl border border-slate-200 bg-surface p-5 shadow-sm'
  return to ? (
    <Link to={to} className={`group ${base} transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md`}>{body}</Link>
  ) : (
    <div className={base}>{body}</div>
  )
}