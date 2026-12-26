import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { EyeOff, Sparkles } from 'lucide-react'
import { listJobs } from '../../api/jobs'
import { getRanking, runMatching } from '../../api/matching'
import StatusBadge from '../../components/applications/StatusBadge'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import DataTable from '../../components/ui/DataTable'
import Select from '../../components/ui/Select'
import Spinner from '../../components/ui/Spinner'
import { useToast } from '../../components/ui/Toast'
import { LEVELS, barColor, overrideLabel } from '../../utils/matching'

const CLOSED = ['hired', 'rejected', 'withdrawn']
const BLIND_KEY = 'recruitai_blind'

function MatchCell({ match }) {
  if (!match) return <span className="text-slate-500">Not analysed</span>
  if (match.status === 'failed') return <Badge tone="red">Analysis failed</Badge>
  if (match.status !== 'completed') {
    return <span className="inline-flex items-center gap-2 text-slate-500"><Spinner label="Analysing" /> Analysing</span>
  }
  const level = match.level ? LEVELS[match.level] : null
  return (
    <div className="flex items-center gap-3">
      <div className="h-2 w-20 rounded-full bg-slate-100">
        {match.overall !== null && <div className={`h-2 rounded-full ${barColor(match.overall)}`} style={{ width: `${match.overall}%` }} />}
      </div>
      <span className="w-8 font-semibold tabular-nums text-slate-900">{match.overall ?? '-'}</span>
      {level && <Badge tone={level.tone}>{level.label}</Badge>}
    </div>
  )
}

export default function Ranking() {
  const toast = useToast()
  const seq = useRef(0)
  const [jobs, setJobs] = useState([])
  const [jobId, setJobId] = useState('')
  const [state, setState] = useState({ loading: true, error: null, data: null })
  const [blind, setBlind] = useState(() => {
    try { return localStorage.getItem(BLIND_KEY) === '1' } catch { return false }
  })
  const [showClosed, setShowClosed] = useState(false)
  const [running, setRunning] = useState(false)

  useEffect(() => {
    let off = false
    listJobs({ per_page: 50 })
      .then((res) => {
        if (off) return
        setJobs(res.data)
        const pick = res.data.find((j) => j.applications_count > 0) ?? res.data[0]
        if (pick) setJobId(String(pick.id))
        else setState({ loading: false, error: null, data: null })
      })
      .catch((err) => { if (!off) setState({ loading: false, error: err.message, data: null }) })
    return () => { off = true }
  }, [])

  const load = useCallback(async (silent = false) => {
    if (!jobId) return
    const mine = ++seq.current
    if (!silent) setState((s) => ({ ...s, loading: true, error: null }))
    try {
      const data = await getRanking(jobId)
      if (mine === seq.current) setState({ loading: false, error: null, data })
    } catch (err) {
      if (mine === seq.current) setState((s) => ({ ...s, loading: false, error: err.message }))
    }
  }, [jobId])

  useEffect(() => { load() }, [load])

  const allRows = state.data?.rows ?? []
  const processing = allRows.some((r) => r.match && ['pending', 'processing'].includes(r.match.status))
  useEffect(() => {
    if (!processing) return undefined
    const timer = setInterval(() => load(true), 2000)
    return () => clearInterval(timer)
  }, [processing, load])

  const toggleBlind = (e) => {
    setBlind(e.target.checked)
    try { localStorage.setItem(BLIND_KEY, e.target.checked ? '1' : '0') } catch { /* the choice still applies for this visit */ }
  }

  const visible = allRows.filter((r) => showClosed || !CLOSED.includes(r.status))
  let rank = 0
  const rows = visible.map((r) => ({ ...r, id: r.application_id, rank: r.match?.status === 'completed' ? ++rank : null }))
  const unscored = visible.filter((r) => !r.match || r.match.status === 'failed').length

  const analyse = async () => {
    setRunning(true)
    try {
      const res = await runMatching({ job_id: Number(jobId) })
      toast.success(res.queued ? `Analysis started for ${res.queued} candidate${res.queued === 1 ? '' : 's'}.` : 'Nothing new to analyse.')
      await load(true)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setRunning(false)
    }
  }

  const columns = [
    { key: 'rank', header: 'Rank', render: (r) => r.rank ?? '-' },
    {
      key: 'candidate',
      header: 'Candidate',
      render: (r) =>
        blind ? (
          <span className="font-medium text-slate-900">Candidate #{r.application_id}</span>
        ) : (
          <div>
            <p className="font-medium text-slate-900">{r.applicant.name}</p>
            <p className="text-xs text-slate-500">{r.applicant.email}</p>
          </div>
        ),
    },
    { key: 'match', header: 'Match', render: (r) => <MatchCell match={r.match} /> },
    {
      key: 'skills',
      header: 'Required skills',
      render: (r) => (r.match?.status === 'completed' ? `${r.match.matching_skills_count} matched, ${r.match.missing_skills_count} missing` : '-'),
    },
    {
      key: 'assessment',
      header: 'Your assessment',
      render: (r) => (r.match?.override_level ? <Badge tone="blue">{overrideLabel(r.match.override_level)}</Badge> : '-'),
    },
    { key: 'status', header: 'Status', render: (r) => <StatusBadge status={r.status} /> },
    {
      key: 'actions',
      header: '',
      render: (r) => (
        <Link to={`/recruiter/applications/${r.application_id}`} className="rounded-lg px-2 py-1 text-sm font-medium text-brand-700 hover:bg-brand-50">
          Review
        </Link>
      ),
    },
  ]

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">Candidate ranking</h1>

      <div role="note" className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <strong>Decision support only.</strong> The order below follows job-related criteria and nothing else. It does not reject
        anyone and it never changes an application status. Always review the application yourself.
      </div>

      <div className="flex flex-wrap items-end gap-3">
        <Select className="w-full sm:w-80" label="Job" value={jobId} onChange={(e) => setJobId(e.target.value)}>
          {jobs.length === 0 && <option value="">No jobs yet</option>}
          {jobs.map((j) => <option key={j.id} value={j.id}>{j.title} ({j.applications_count} applicant{j.applications_count === 1 ? '' : 's'})</option>)}
        </Select>
        <Button loading={running} disabled={!jobId || unscored === 0 || processing} onClick={analyse}>
          <Sparkles className="h-4 w-4" aria-hidden="true" />
          {unscored > 0 ? `Analyse ${unscored} candidate${unscored === 1 ? '' : 's'}` : 'All analysed'}
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-slate-700">
        <label className="inline-flex items-center gap-2">
          <input type="checkbox" checked={blind} onChange={toggleBlind} className="h-4 w-4 accent-brand-600" />
          <EyeOff className="h-4 w-4 text-slate-500" aria-hidden="true" />
          Hide names and emails (blind review)
        </label>
        <label className="inline-flex items-center gap-2">
          <input type="checkbox" checked={showClosed} onChange={(e) => setShowClosed(e.target.checked)} className="h-4 w-4 accent-brand-600" />
          Include hired, rejected and withdrawn
        </label>
      </div>

      {state.error ? (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => load()}>Retry</Button>
        </div>
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          loading={state.loading}
          emptyTitle="No candidates to rank"
          emptyDescription="Candidates appear here when applicants apply to this job."
        />
      )}
    </div>
  )
}