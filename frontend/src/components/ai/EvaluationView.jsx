import { AlertTriangle } from 'lucide-react'
import Card from '../ui/Card'
import ScoreBar from './ScoreBar'

function ListCard({ title, items, empty }) {
  return (
    <Card title={title}>
      {items.length === 0 ? (
        <p className="text-sm text-slate-500">{empty}</p>
      ) : (
        <ul className="list-disc space-y-2 pl-5 text-sm text-slate-700">
          {items.map((item) => <li key={item}>{item}</li>)}
        </ul>
      )}
    </Card>
  )
}

export default function EvaluationView({ evaluation }) {
  return (
    <div className="space-y-5">
      <div className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
        <p>
          <strong>Advisory only.</strong> {evaluation.disclaimer}
        </p>
      </div>

      <Card title="AI evaluation draft">
        <div className="flex items-baseline gap-2">
          <span className="text-3xl font-semibold text-slate-900">{evaluation.overall ?? '-'}</span>
          <span className="text-sm text-slate-500">/ 5 overall</span>
        </div>
        <div className="mt-4 grid gap-4 sm:grid-cols-2">
          {evaluation.criteria.map((c) => <ScoreBar key={c.key} label={c.label} score={c.score} />)}
        </div>
      </Card>

      <div className="grid gap-5 md:grid-cols-3">
        <ListCard title="Strengths" items={evaluation.strengths} empty="None highlighted." />
        <ListCard title="Areas to review" items={evaluation.concerns} empty="None highlighted." />
        <ListCard title="Suggested follow-ups" items={evaluation.suggestions} empty="No specific follow-ups suggested." />
      </div>
    </div>
  )
}