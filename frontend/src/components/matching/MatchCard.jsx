import { useCallback, useEffect, useState } from 'react'
import { AlertTriangle, Sparkles } from 'lucide-react'
import { clearOverride, getMatch, runMatching, saveOverride } from '../../api/matching'
import Badge from '../ui/Badge'
import Button from '../ui/Button'
import Card from '../ui/Card'
import Select from '../ui/Select'
import Spinner from '../ui/Spinner'
import Textarea from '../ui/Textarea'
import { useToast } from '../ui/Toast'
import { formatDateTime } from '../../utils/applications'
import { LEVELS, MAX_REASON, OVERRIDE_LEVELS, barColor, isRunning, overrideLabel, validateOverride } from '../../utils/matching'

function SkillGroup({ title, matched, missing }) {
  if (!matched.length && !missing.length) return null
  return (
    <div>
      <h3 className="text-xs font-semibold text-slate-500">{title}</h3>
      <ul className="mt-2 flex flex-wrap gap-2">
        {matched.map((s) => <li key={`m-${s}`}><Badge tone="green">{s}</Badge></li>)}
        {missing.map((s) => <li key={`x-${s}`}><Badge tone="amber">Not found: {s}</Badge></li>)}
      </ul>
    </div>
  )
}

function OverridePanel({ match, applicationId, onChanged }) {
  const toast = useToast()
  const [editing, setEditing] = useState(false)
  const [form, setForm] = useState({ level: match.override?.level ?? '', reason: match.override?.reason ?? '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const save = async (e) => {
    e.preventDefault()
    const found = validateOverride(form)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      await saveOverride(applicationId, { level: form.level, reason: form.reason.trim() })
      toast.success('Your assessment was saved.')
      setEditing(false)
      await onChanged()
    } catch (err) {
      const mapped = { level: err.errors?.level?.[0], reason: err.errors?.reason?.[0] }
      setErrors(mapped)
      if (!mapped.level && !mapped.reason) toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await clearOverride(applicationId)
      toast.success('Your assessment was removed.')
      setForm({ level: '', reason: '' })
      await onChanged()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  if (!editing) {
    return match.override ? (
      <div className="rounded-lg border border-blue-200 bg-blue-50 p-3">
        <p className="font-medium text-blue-900">Your assessment: {overrideLabel(match.override.level)}</p>
        <p className="mt-1 whitespace-pre-line text-blue-900">{match.override.reason}</p>
        <p className="mt-1 text-xs text-blue-800">{match.override.by} | {formatDateTime(match.override.at)}</p>
        <div className="mt-2 flex gap-2">
          <Button variant="secondary" onClick={() => setEditing(true)}>Change</Button>
          <Button variant="ghost" loading={busy} onClick={remove}>Remove</Button>
        </div>
      </div>
    ) : (
      <Button variant="secondary" onClick={() => setEditing(true)}>Override with your own assessment</Button>
    )
  }

  return (
    <form onSubmit={save} noValidate className="space-y-3 rounded-lg border border-slate-200 p-3">
      <Select label="Your assessment" value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })} error={errors.level}>
        <option value="">Choose...</option>
        {OVERRIDE_LEVELS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </Select>
      <Textarea
        label="Reason"
        rows={3}
        maxLength={MAX_REASON}
        value={form.reason}
        onChange={(e) => setForm({ ...form, reason: e.target.value })}
        error={errors.reason}
        hint="Base this on job-related evidence. It is saved with your assessment."
      />
      <div className="flex gap-2">
        <Button type="submit" loading={busy}>Save assessment</Button>
        <Button variant="secondary" disabled={busy} onClick={() => setEditing(false)}>Cancel</Button>
      </div>
    </form>
  )
}

function Result({ match, applicationId, onChanged, onRerun, rerunning }) {
  const level = match.level ? LEVELS[match.level] : null
  return (
    <div className="space-y-5 text-sm">
      <div role="note" className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-900">
        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
        <p><strong>Decision support only.</strong> {match.disclaimer}</p>
      </div>

      <div>
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-slate-500">Match score</p>
            <p>
              <span className="text-4xl font-semibold tabular-nums text-slate-900">{match.overall ?? '-'}</span>
              <span className="ml-1 text-slate-500">/ 100</span>
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {level && <Badge tone={level.tone}>{level.label}</Badge>}
            {match.override && <Badge tone="blue">Your assessment: {overrideLabel(match.override.level)}</Badge>}
          </div>
        </div>
        {match.overall !== null && (
          <div className="mt-3 h-2 rounded-full bg-slate-100">
            <div className={`h-2 rounded-full ${barColor(match.overall)}`} style={{ width: `${match.overall}%` }} />
          </div>
        )}
      </div>

      <ul className="space-y-3">
        {match.criteria.map((c) => (
          <li key={c.key}>
            <div className="flex items-center justify-between">
              <span className="font-medium text-slate-800">
                {c.label} <span className="font-normal text-slate-500">({c.weight}% of score)</span>
              </span>
              <span className="text-slate-700">{c.score === null ? 'N/A' : `${c.score}%`}</span>
            </div>
            {c.score !== null && (
              <div className="mt-1 h-1.5 rounded-full bg-slate-100">
                <div className={`h-1.5 rounded-full ${barColor(c.score)}`} style={{ width: `${c.score}%` }} />
              </div>
            )}
            <p className="mt-1 text-xs text-slate-500">{c.detail}</p>
          </li>
        ))}
      </ul>

      <SkillGroup title="Required skills" matched={match.matching_skills} missing={match.missing_skills} />
      <SkillGroup title="Preferred skills" matched={match.preferred_matching} missing={match.preferred_missing} />

      <div className="space-y-2">
        <h3 className="text-xs font-semibold text-slate-500">Summary of the resume</h3>
        <p className="text-slate-700">{match.analysis.summary}</p>
        <p className="text-slate-700">{match.explanation}</p>
      </div>

      {match.analysis.review_points.length > 0 && (
        <div>
          <h3 className="text-xs font-semibold text-slate-500">Needs your review</h3>
          <ul className="mt-2 list-disc space-y-1 pl-5 text-slate-700">
            {match.analysis.review_points.map((p) => <li key={p}>{p}</li>)}
          </ul>
        </div>
      )}

      <OverridePanel key={match.override?.at ?? 'none'} match={match} applicationId={applicationId} onChanged={onChanged} />

      <details className="rounded-lg border border-slate-200 p-3">
        <summary className="cursor-pointer font-medium text-slate-700">How this score is calculated</summary>
        <div className="mt-2 space-y-2 text-slate-600">
          <p>Weights: {match.criteria.map((c) => `${c.label} ${c.weight}%`).join(', ')}. Criteria that do not apply to the job or cannot be read from the resume are left out and the rest are rescaled.</p>
          <p>Levels: Strong match is {match.thresholds.strong} or higher, Partial match is {match.thresholds.partial} to {match.thresholds.strong - 1}, below that is Weak match.</p>
          <p>Only job-related criteria are scored. Names, photos and personal details are never part of the score, and nobody is rejected automatically.</p>
        </div>
      </details>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs text-slate-500">
        <span>Generated {formatDateTime(match.generated_at)} | {match.model}</span>
        <Button variant="ghost" loading={rerunning} onClick={onRerun}>Re-run analysis</Button>
      </div>
    </div>
  )
}

export default function MatchCard({ applicationId }) {
  const toast = useToast()
  const [state, setState] = useState({ loading: true, error: null, match: null })
  const [busy, setBusy] = useState(false)

  const load = useCallback(async () => {
    try {
      setState({ loading: false, error: null, match: await getMatch(applicationId) })
    } catch (err) {
      setState((s) => ({ ...s, loading: false, error: err.message }))
    }
  }, [applicationId])

  useEffect(() => { load() }, [load])

  const running = isRunning(state.match)
  useEffect(() => {
    if (!running) return undefined
    const timer = setInterval(load, 2000)
    return () => clearInterval(timer)
  }, [running, load])

  const run = async () => {
    setBusy(true)
    try {
      await runMatching({ application_id: applicationId })
      await load()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  const { match } = state
  let body
  if (state.loading) {
    body = <Spinner label="Loading analysis" />
  } else if (state.error) {
    body = (
      <div role="alert" className="flex items-center justify-between text-sm text-red-700">
        <span>{state.error}</span>
        <Button variant="secondary" onClick={load}>Retry</Button>
      </div>
    )
  } else if (!match) {
    body = (
      <div className="space-y-3 text-sm text-slate-600">
        <p>
          Compare this candidate&apos;s resume details with the job&apos;s requirements. You get a transparent score for each
          criterion, the skills found and missing, and points to check yourself. It supports your decision; it never makes one.
        </p>
        <Button loading={busy} onClick={run}>
          <Sparkles className="h-4 w-4" aria-hidden="true" />
          Run AI analysis
        </Button>
      </div>
    )
  } else if (running) {
    body = (
      <div className="flex items-center gap-3 text-sm text-slate-600">
        <Spinner label="Analysing" /> Analysing the resume against the job requirements...
      </div>
    )
  } else if (match.status === 'failed') {
    body = (
      <div role="alert" className="flex flex-wrap items-center justify-between gap-3 text-sm text-red-700">
        <span>{match.error ?? 'The analysis failed.'} Nothing was changed on this application.</span>
        <Button variant="secondary" loading={busy} onClick={run}>Try again</Button>
      </div>
    )
  } else {
    body = <Result match={match} applicationId={applicationId} onChanged={load} onRerun={run} rerunning={busy} />
  }

  return <Card title="AI candidate analysis">{body}</Card>
}