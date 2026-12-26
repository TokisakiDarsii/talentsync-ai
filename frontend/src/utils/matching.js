export const LEVELS = {
  strong: { label: 'Strong match', tone: 'green' },
  partial: { label: 'Partial match', tone: 'amber' },
  weak: { label: 'Weak match', tone: 'gray' },
}

export const OVERRIDE_LEVELS = [
  { value: 'strong', label: 'Strong fit' },
  { value: 'partial', label: 'Possible fit' },
  { value: 'weak', label: 'Weak fit' },
]
export const overrideLabel = (value) => OVERRIDE_LEVELS.find((o) => o.value === value)?.label ?? value

export const THRESHOLDS = { strong: 75, partial: 50 }
export const levelOf = (score) => (score >= THRESHOLDS.strong ? 'strong' : score >= THRESHOLDS.partial ? 'partial' : 'weak')
export const barColor = (score) => (score >= THRESHOLDS.strong ? 'bg-green-500' : score >= THRESHOLDS.partial ? 'bg-amber-500' : 'bg-slate-400')

export const isRunning = (match) => Boolean(match) && ['pending', 'processing'].includes(match.status)

export const MAX_REASON = 500

export function validateOverride(v) {
  const e = {}
  if (!OVERRIDE_LEVELS.some((o) => o.value === v.level)) e.level = 'Choose your assessment.'
  if (!v.reason.trim()) e.reason = 'Explain your reasoning. It is saved with your assessment.'
  else if (v.reason.length > MAX_REASON) e.reason = `The reason can be at most ${MAX_REASON} characters.`
  return e
}