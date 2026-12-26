import Card from '../ui/Card'
import { formatRange, typeLabel } from '../../utils/interviews'

export default function UpcomingList({ items, labelOf }) {
  return (
    <Card title="Upcoming interviews">
      {items.length === 0 ? (
        <p className="text-sm text-slate-500">Nothing scheduled.</p>
      ) : (
        <ul className="space-y-3">
          {items.map((i) => (
            <li key={i.id} className="text-sm">
              <p className="font-medium text-slate-900">{labelOf(i)}</p>
              <p className="text-slate-600">{formatRange(i.start, i.end)}</p>
              <p className="text-xs text-slate-500">{typeLabel(i.type)} | {i.job.title}</p>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}