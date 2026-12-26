import StatusBadge from './StatusBadge'
import { formatDateTime, statusLabel } from '../../utils/applications'

export default function Timeline({ history }) {
  return (
    <ol className="relative space-y-5 border-l border-slate-200 pl-6">
      {history.map((h) => (
        <li key={h.id} className="relative">
          <span className="absolute -left-[31px] top-1 h-3 w-3 rounded-full border-2 border-surface bg-brand-500 ring-1 ring-brand-200" aria-hidden="true" />
          <div className="flex flex-wrap items-center gap-2">
            <StatusBadge status={h.to_status} />
            <span className="text-xs text-slate-500">{formatDateTime(h.created_at)}</span>
          </div>
          <p className="mt-1 text-xs text-slate-500">
            {h.from_status ? `From ${statusLabel(h.from_status)} | ` : ''}by {h.changed_by.name}
          </p>
          {h.remarks && <p className="mt-1 text-sm text-slate-700">{h.remarks}</p>}
        </li>
      ))}
    </ol>
  )
}