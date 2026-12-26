import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { evaluateSession, getSession, reviewSession } from '../../api/aiInterviews'
import EvaluationView from '../../components/ai/EvaluationView'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Spinner from '../../components/ui/Spinner'
import Textarea from '../../components/ui/Textarea'
import { useToast } from '../../components/ui/Toast'
import { CRITERIA, KIND_LABEL, KIND_TONE, SESSION_STATUS } from '../../utils/aiInterview'
import { formatDateTime } from '../../utils/applications'

export default function AiInterviewReview() {
  const { id } = useParams()
  const toast = useToast()
  const [session, setSession] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [comment, setComment] = useState('')
  const [saving, setSaving] = useState(false)

  const load = useCallback(async () => {
    try {
      const s = await getSession(id)
      setSession(s)
      setComment((c) => c || s.recruiter_comment || '')
      setError(null)
    } catch (err) {
      setError(err.status === 404 ? 'Interview not found.' : err.message)
    } finally {
      setLoading(false)
    }
  }, [id])

  useEffect(() => { load() }, [load])

  const evaluating = session ? ['pending', 'processing'].includes(session.evaluation_status) : false
  useEffect(() => {
    if (!evaluating) return
    const timer = setInterval(load, 2000)
    return () => clearInterval(timer)
  }, [evaluating, load])

  const rerun = async () => {
    try {
      await evaluateSession(id)
      await load()
    } catch (err) {
      toast.error(err.message)
    }
  }

  const saveReview = async (e) => {
    e.preventDefault()
    setSaving(true)
    try {
      const s = await reviewSession(id, comment.trim())
      setSession(s)
      toast.success('Review saved.')
    } catch (err) {
      toast.error(err.errors?.comment?.[0] || err.message)
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <div className="grid place-items-center p-12"><Spinner label="Loading interview" /></div>

  if (error) {
    return (
      <div className="space-y-3">
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>
        <Link to="/recruiter/applications" className="text-sm font-medium text-brand-700 hover:underline">Back to applications</Link>
      </div>
    )
  }

  const answers = new Map(session.answers.map((a) => [a.question_id, a]))
  const evalAnswers = new Map((session.evaluation?.answers ?? []).map((a) => [a.question_id, a]))
  const meta = SESSION_STATUS[session.status]
  const canReview = ['submitted', 'abandoned'].includes(session.status)

  return (
    <div className="mx-auto max-w-4xl space-y-5">
      <Link to={`/recruiter/applications/${session.application_id}`} className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Application
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-slate-900">AI interview: {session.applicant.name}</h1>
          <p className="mt-1 text-sm text-slate-500">{session.job.title}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Badge tone={meta.tone}>{meta.label}</Badge>
          {session.reviewed_at && <Badge tone="green">Reviewed</Badge>}
        </div>
      </div>

      {evaluating && (
        <div className="flex items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
          <Spinner label="Evaluating" /> The local AI is evaluating the answers. You can already read them below.
        </div>
      )}

      {session.evaluation_status === 'failed' && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>The AI evaluation failed. The answers below are unaffected.</span>
          <Button variant="secondary" onClick={rerun}>Re-run evaluation</Button>
        </div>
      )}

      {session.status === 'abandoned' && (
        <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
          The applicant did not finish this interview, so no AI evaluation was produced. Answers given so far are shown below.
        </div>
      )}

      {session.evaluation && <EvaluationView evaluation={session.evaluation} />}

      <Card title="Transcript">
        <ol className="space-y-5">
          {session.questions.map((q, i) => {
            const a = answers.get(q.id)
            const ev = evalAnswers.get(q.id)
            return (
              <li key={q.id} className="space-y-2">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-xs text-slate-500">Q{i + 1}</span>
                  <Badge tone={KIND_TONE[q.kind]}>{KIND_LABEL[q.kind]}</Badge>
                  <span className="text-xs text-slate-500">{q.competency}</span>
                </div>
                <p className="font-medium text-slate-900">{q.text}</p>
                {a ? (
                  <p className="whitespace-pre-line rounded-lg bg-slate-50 p-3 text-sm text-slate-800">{a.answer}</p>
                ) : (
                  <p className="text-sm italic text-slate-500">Not answered.</p>
                )}
                {ev && (
                  <div className="space-y-1">
                    <p className="text-xs text-slate-500">{ev.summary}</p>
                    <div className="flex flex-wrap gap-1.5">
                      {CRITERIA.filter((c) => ev.scores[c.key] !== null && ev.scores[c.key] !== undefined).map((c) => (
                        <Badge key={c.key}>{c.short} {ev.scores[c.key]}/5</Badge>
                      ))}
                    </div>
                  </div>
                )}
              </li>
            )
          })}
        </ol>
      </Card>

      {canReview && (
        <Card title="Your review">
          <form onSubmit={saveReview} className="space-y-3">
            <p className="text-sm text-slate-600">
              The AI output is a starting point. Record your own assessment here. Nothing on this page changes the application status.
            </p>
            <Textarea label="Recruiter comment" rows={4} maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)}
              hint="Base your assessment on job-related criteria only." />
            <div className="flex flex-wrap items-center gap-3">
              <Button type="submit" loading={saving}>{session.reviewed_at ? 'Update review' : 'Mark as reviewed'}</Button>
              {session.reviewed_at && (
                <span className="text-xs text-slate-500">Reviewed by {session.reviewed_by} on {formatDateTime(session.reviewed_at)}</span>
              )}
            </div>
          </form>
        </Card>
      )}
    </div>
  )
}