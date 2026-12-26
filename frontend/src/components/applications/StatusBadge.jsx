import Badge from '../ui/Badge'
import { STATUS_META } from '../../utils/applications'

export default function StatusBadge({ status }) {
  const meta = STATUS_META[status] ?? { label: status, tone: 'gray' }
  return <Badge tone={meta.tone}>{meta.label}</Badge>
}