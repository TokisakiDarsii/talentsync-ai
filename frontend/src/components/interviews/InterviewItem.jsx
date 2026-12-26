import Badge from '../ui/Badge'
import { formatTime, typeLabel } from '../../utils/interviews'

const attendanceTone = { attended: 'green', no_show: 'red' }
const attendanceLabel = { attended: 'Attended', no_show: 'No-show' }

export default function InterviewItem({ interview: i, title, actions }) {
  const cancelled = i.status === 'cancelled'
  return (
    <li className="rounded-lg border border-slate-200 p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <p className={`font-medium ${cancelled ? 'text-slate-500 line-through' : 'text-slate-900'}`}>{title}</p>
          <p className="text-sm text-slate-600">
            {formatTime(i.start)} - {formatTime(i.end)}
            {title !== i.job.title ? ` | ${i.job.title}` : ''}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Badge tone="blue">{typeLabel(i.type)}</Badge>
          {cancelled && <Badge tone="red">Cancelled</Badge>}
          {!cancelled && attendanceLabel[i.attendance] && (
            <Badge tone={attendanceTone[i.attendance]}>{attendanceLabel[i.attendance]}</Badge>
          )}
        </div>
      </div>
      {i.instructions && <p className="mt-2 whitespace-pre-line text-sm text-slate-700">{i.instructions}</p>}
      {cancelled && i.cancel_reason && <p className="mt-2 text-sm text-slate-500">Reason: {i.cancel_reason}</p>}
      {actions && <div className="mt-3 flex flex-wrap gap-1 border-t border-slate-100 pt-3">{actions}</div>}
    </li>
  )
}