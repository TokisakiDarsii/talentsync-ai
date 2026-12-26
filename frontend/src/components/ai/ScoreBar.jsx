const color = (s) => (s >= 4 ? 'bg-green-500' : s >= 3 ? 'bg-amber-500' : 'bg-red-500')

export default function ScoreBar({ label, score }) {
  const missing = score === null || score === undefined
  return (
    <div>
      <div className="flex items-center justify-between text-sm">
        <span className="text-slate-700">{label}</span>
        <span className="font-medium text-slate-900">{missing ? 'N/A' : `${score}/5`}</span>
      </div>
      <div
        className="mt-1 h-2 rounded-full bg-slate-100"
        role="img"
        aria-label={missing ? `${label}: not applicable` : `${label}: ${score} out of 5`}
      >
        {!missing && <div className={`h-2 rounded-full ${color(score)}`} style={{ width: `${(score / 5) * 100}%` }} />}
      </div>
    </div>
  )
}