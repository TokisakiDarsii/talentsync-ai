import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { discardSession, evaluateSession, generateInterview, listSessions } from '../../api/aiInterviews'
import Badge from '../ui/Badge'
import Button from '../ui/Button'
import Card from '../ui/Card'
import ConfirmDialog from '../ui/ConfirmDialog'
import Input from '../ui/Input'
import Spinner from '../ui/Spinner'
import { useToast } from '../ui/Toast'
import { KIND_LABEL, KIND_TONE, SESSION_STATUS, isActive, validateGenerate } from '../../utils/aiInterview'

const CLOSED = ['hired', 'rejected', 'withdrawn']

export default function AiInterviewCard({ applicationId, status }) {
  const toast = useToast()
  const [state, setState] = useState({ loading: true, error: null, session: null })
  const [form, setForm] = useState({ technical_count: 3, behavioral_count: 2 })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [discardOpen, setDiscardOpen] = useState(false)

  const load = useCallback(async () => {
    try {
      const rows = await listSessions(applicationId)
      setState({ loading: false, error: null, session: rows[0] ?? null })
    } catch (err) {
      setState((s) => ({ ...s, loading: false, error: err.message }))
    }
  }, [applicationId])

  useEffect(() => { load() }, [load])

  const session = state.session
  const polling = session ? isActive(session) : false
  useEffect(() => {
    if (!polling) return
    const timer = setInterval(load, 2000)
    return () => clearInterval(timer)
  }, [polling, load])

  const setCount = (field) => (e) => setForm((f) => ({ ...f, [field]: e.target.value }))

  const generate = async (e) => {
    e.preventDefault()
    const found = validateGenerate(form)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      const created = await generateInterview({
        application_id: applicationId,
        technical_count: Number(form.technical_count),
        behavioral_count: Number(form.behavioral_count),
      })
      setState({ loading: false, error: null, session: created })
    } catch (err) {
      const f = err.errors || {}
      const mapped = {
        technical_count: f.technical_count?.[0],
        behavioral_count: f.behavioral_count?.[0],
        total: f.total?.[0],
      }
      setErrors(mapped)
      if (!Object.values(mapped).some(Boolean)) toast.error(f.application_id?.[0] || err.message)
    } finally {
      setBusy(false)
    }
  }

  const rerun = async () => {
    try {
      await evaluateSession(session.id)
      await load()
    } catch (err) {
      toast.error(err.message)
    }
  }

  const discard = async () => {
    try {
      await discardSession(session.id)
      setState({ loading: false, error: null, session: null })
      toast.success('AI interview discarded.')
    } catch (err) {
      toast.error(err.message)
    } finally {
      setDiscardOpen(false)
    }
  }

  const reviewLink = session && (
    <Link to={`/recruiter/ai-interviews/${session.id}`} className="font-medium text-brand-700 hover:underline">
      Review answers and evaluation
    </Link>
  )

  let body
  if (state.loading) {
    body = <Spinner label="Loading AI interview" />
  } else if (state.error) {
    body = (
      <div role="alert" className="flex items-center justify-between text-sm text-red-700">
        <span>{state.error}</span>
        <Button variant="secondary" onClick={load}>Retry</Button>
      </div>
    )
  } else if (!session) {
    body = CLOSED.includes(status) ? (
      <p className="text-sm text-slate-500">AI interviews are only available for active applications.</p>
    ) : (
      <form onSubmit={generate} noValidate className="space-y-4">
        <p className="text-sm text-slate-600">
          Generate interview questions from this job&apos;s requirements using the local AI. The applicant answers once,
          one question at a time. You review the answers; the AI never makes hiring decisions.
        </p>
        <div className="grid gap-4 sm:grid-cols-2">
          <Input label="Technical questions" type="number" min="0" max="6" value={form.technical_count}
            onChange={setCount('technical_count')} error={errors.technical_count} />
          <Input label="Behavioral questions" type="number" min="0" max="6" value={form.behavioral_count}
            onChange={setCount('behavioral_count')} error={errors.behavioral_count} />
        </div>
        {errors.total && <p role="alert" className="text-sm text-red-700">{errors.total}</p>}
        <Button type="submit" loading={busy}>Generate interview questions</Button>
      </form>
    )
  } else {
    const meta = SESSION_STATUS[session.status]
    body = (
      <div className="space-y-4 text-sm">
        <div className="flex flex-wrap items-center gap-2">
          <Badge tone={meta.tone}>{meta.label}</Badge>
          {session.reviewed_at && <Badge tone="green">Reviewed</Badge>}
        </div>

        {session.status === 'generating' && (
          <div className="flex items-center gap-2 text-slate-600">
            <Spinner label="Generating" /> Generating questions with the local AI. This can take a moment.
          </div>
        )}

        {session.status === 'generation_failed' && (
          <div role="alert" className="space-y-3 text-red-700">
            <p>Question generation failed. Nothing was sent to the applicant.</p>
            <Button variant="secondary" onClick={() => setDiscardOpen(true)}>Discard and try again</Button>
          </div>
        )}

        {session.status === 'ready' && (
          <>
            <p className="text-slate-600">
              The applicant can start from their application page. Once started, the interview cannot be restarted or resumed.
            </p>
            <ol className="space-y-2">
              {session.questions.map((q, i) => (
                <li key={q.id} className="rounded-lg border border-slate-200 p-3">
                  <div className="mb-1 flex flex-wrap items-center gap-2">
                    <span className="text-xs text-slate-500">Q{i + 1}</span>
                    <Badge tone={KIND_TONE[q.kind]}>{KIND_LABEL[q.kind]}</Badge>
                    <span className="text-xs text-slate-500">{q.competency}</span>
                  </div>
                  <p className="text-slate-800">{q.text}</p>
                </li>
              ))}
            </ol>
            <Button variant="secondary" onClick={() => setDiscardOpen(true)}>Discard interview</Button>
          </>
        )}

        {session.status === 'in_progress' && (
          <div className="flex items-center gap-2 text-slate-600">
            <Spinner label="In progress" /> The applicant is taking the interview now.
          </div>
        )}

        {session.status === 'submitted' && (
          <>
            {['pending', 'processing'].includes(session.evaluation_status) && (
              <div className="flex items-center gap-2 text-slate-600">
                <Spinner label="Evaluating" /> Evaluating answers with the local AI...
              </div>
            )}
            {session.evaluation_status === 'failed' && (
              <div role="alert" className="flex flex-wrap items-center gap-3 text-red-700">
                <span>The AI evaluation failed. You can still read the answers.</span>
                <Button variant="secondary" onClick={rerun}>Re-run evaluation</Button>
              </div>
            )}
            {reviewLink}
          </>
        )}

        {session.status === 'abandoned' && (
          <>
            <p className="text-slate-600">The interview ended before it was finished. Answers given so far were saved.</p>
            {reviewLink}
          </>
        )}
      </div>
    )
  }

  return (
    <>
      <Card title="AI-assisted interview">{body}</Card>
      <ConfirmDialog
        open={discardOpen}
        danger
        title="Discard AI interview?"
        message="The generated questions will be deleted. You can generate a new set afterwards."
        confirmLabel="Discard"
        onConfirm={discard}
        onCancel={() => setDiscardOpen(false)}
      />
    </>
  )
}