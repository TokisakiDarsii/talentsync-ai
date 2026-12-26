import { Check, Circle } from 'lucide-react'
import { passwordStrength } from '../../utils/auth'

const COLORS = ['bg-red-500', 'bg-red-500', 'bg-amber-500', 'bg-brand-400', 'bg-green-500']
const RULES = [
  { key: 'length', text: 'At least 8 characters' },
  { key: 'mixedCase', text: 'Upper and lower case letters' },
  { key: 'number', text: 'A number' },
  { key: 'symbol', text: 'A symbol (not required, but it helps)' },
]

export default function PasswordStrength({ password }) {
  if (!password) return null
  const { score, label, checks, common } = passwordStrength(password)

  return (
    <div className="mt-2 space-y-2" aria-live="polite">
      <div className="flex items-center gap-3">
        <div className="flex flex-1 gap-1" aria-hidden="true">
          {[1, 2, 3, 4].map((n) => (
            <span key={n} className={`h-1.5 flex-1 rounded-full transition-colors duration-300 ${n <= score ? COLORS[score] : 'bg-slate-200'}`} />
          ))}
        </div>
        <span className="w-16 text-right text-xs font-medium text-slate-600">{label}</span>
      </div>
      {common && <p className="text-xs text-amber-700">This is a very common password. Pick something harder to guess.</p>}
      <ul className="grid gap-1 sm:grid-cols-2">
        {RULES.map((r) => {
          const met = checks[r.key]
          return (
            <li key={r.key} className={`flex items-center gap-1.5 text-xs ${met ? 'text-green-700' : 'text-slate-500'}`}>
              {met ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : <Circle className="h-3.5 w-3.5" aria-hidden="true" />}
              <span>{r.text}</span>
              <span className="sr-only">{met ? ' (met)' : ' (not met)'}</span>
            </li>
          )
        })}
      </ul>
    </div>
  )
}