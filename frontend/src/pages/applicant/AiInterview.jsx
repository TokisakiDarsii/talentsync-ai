import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ArrowLeft, CheckCircle2, Info } from 'lucide-react'
import { abandonSession, answerQuestion, getSession, startSession, submitSession } from '../../api/aiInterviews'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Spinner from '../../components/ui/Spinner'
import Textarea from '../../components/ui/Textarea'
import { useToast } from '../../components/ui/Toast'
import { KIND_LABEL, KIND_TONE, MAX_ANSWER, validateAnswer } from '../../utils/aiInterview'

export default function AiInterview() {
  const { id } = useParams()
  const toast = useToast()
  const [session, setSession] = useState(null)
  const [question, setQuestion] = useState(null)
  const [answer, setAnswer] = useState('')
  const [fieldError, setFieldError] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const [active, setActive] = useState(false)
  const activeRef = useRef(false)

  const setRunning = (value) => {
    activeRef.current = value
    setActive(value)
  }

  // Opening an interview that is already in progress (for example after a refresh) ends it: sessions are one-shot.
  useEffect(() => {
    let off = false
    ;(async () => {
      try {
        let s = await getSession(id)
        if (s.status === 'in_progress') s = await abandonSession(id)
        if (!off) setSession(s)
      } catch (err) {
        if (!off) setError(err.status === 404 ? 'Interview not found.' : err.message)
      } finally {
        if (!off) setLoading(false)
      }
    })()
    return () => { off = true }
  }, [id])

  // Leaving the page while the interview runs ends it.
  useEffect(() => () => {
    if (activeRef.current) abandonSession(id).catch(() => {})
  }, [id])

  useEffect(() => {
    if (!active) return
    const warn = (e) => { e.preventDefault(); e.returnValue = '' }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [active])

  const start = async () => {
    setBusy(true)
    try {
      const res = await startSession(id)
      setSession(res.data)
      setQuestion(res.question)
      setAnswer('')
      setRunning(true)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  const submitAnswer = async (e) => {
    e.preventDefault()
    const problem = validateAnswer(answer)
    setFieldError(problem)
    if (problem) return
    setBusy(true)
    try {
      const res = await answerQuestion(id, question.id, answer.trim())
      if (res.done) {
        const finished = await submitSession(id)
        setRunning(false)
        setQuestion(null)
        setSession(finished)
      } else {
        setSession((s) => ({ ...s, answered_count: res.answered_count }))
        setQuestion(res.question)
        setAnswer('')
      }
    } catch (err) {
      setFieldError(err.errors?.answer?.[0] || null)
      if (!err.errors?.answer) toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  const back = (
    <Link to="/applicant/applications" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
      <ArrowLeft className="h-4 w-4" aria-hidden="true" /> My applications
    </Link>
  )

  if (loading) return <div className="grid place-items-center p-12"><Spinner label="Loading interview" /></div>

  if (error) {
    return (
      <div className="mx-auto max-w-2xl space-y-3">
        {back}
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>
      </div>
    )
  }

  return (
    <div className="mx-auto max-w-2xl space-y-5">
      {!active && back}
      <h1 className="text-2xl font-semibold text-slate-900">AI-assisted interview: {session.job.title}</h1>

      {session.status === 'ready' && (
        <Card title="Before you begin">
          <ul className="list-disc space-y-2 pl-5 text-sm text-slate-700">
            <li>This is a written interview with {session.question_count} questions. A short answer may lead to a follow-up question.</li>
            <li>You see one question at a time. You cannot go back or change an answer once it is submitted.</li>
            <li><strong>It cannot be paused or restarted.</strong> Refreshing, closing or leaving this page ends the interview.</li>
            <li>Answer in your own words, based on your real experience.</li>
            <li>The recruiter reads your answers. An AI may give the recruiter a suggested evaluation, but it does not decide anything.</li>
          </ul>
          <div className="mt-5">
            <Button loading={busy} onClick={start}>Start interview</Button>
          </div>
        </Card>
      )}

      {session.status === 'in_progress' && question && (
        <form onSubmit={submitAnswer} noValidate className="space-y-4 rounded-xl border border-slate-200 bg-surface p-5 shadow-sm">
          <div className="flex items-center justify-between">
            <p className="text-sm font-medium text-slate-500">Question {session.answered_count + 1}</p>
            <Badge tone={KIND_TONE[question.kind]}>{KIND_LABEL[question.kind]}</Badge>
          </div>
          <p className="text-lg text-slate-900" aria-live="polite">{question.text}</p>
          <Textarea
            label="Your answer"
            rows={8}
            maxLength={MAX_ANSWER}
            value={answer}
            onChange={(e) => setAnswer(e.target.value)}
            error={fieldError}
            hint={`${answer.length}/${MAX_ANSWER} characters. Answers cannot be changed after you submit.`}
          />
          <div className="flex items-start gap-2 text-xs text-slate-500">
            <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
            <span>Leaving this page ends the interview.</span>
          </div>
          <div className="flex justify-end">
            <Button type="submit" loading={busy}>Submit answer</Button>
          </div>
        </form>
      )}

      {session.status === 'submitted' && (
        <div className="flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 p-5 text-sm text-green-900">
          <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
          <div>
            <p className="font-medium">Interview submitted. Thank you!</p>
            <p className="mt-1">The recruiter will review your answers and contact you about next steps.</p>
          </div>
        </div>
      )}

      {session.status === 'abandoned' && (
        <div role="status" className="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
          <p className="font-medium">This interview has ended.</p>
          <p className="mt-1">It was interrupted and cannot be restarted. Answers you gave were saved. Contact the recruiter if this was a mistake.</p>
        </div>
      )}
    </div>
  )
}