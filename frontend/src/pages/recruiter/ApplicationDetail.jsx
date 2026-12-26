import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { AlertTriangle, ArrowLeft } from 'lucide-react'
import { addNote, getApplication, updateStatus } from '../../api/applications'
import StatusBadge from '../../components/applications/StatusBadge'
import Timeline from '../../components/applications/Timeline'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import ConfirmDialog from '../../components/ui/ConfirmDialog'
import Select from '../../components/ui/Select'
import Spinner from '../../components/ui/Spinner'
import Textarea from '../../components/ui/Textarea'
import { useToast } from '../../components/ui/Toast'
import { formatDateTime, statusLabel } from '../../utils/applications'
import AiInterviewCard from '../../components/ai/AiInterviewCard'
import MatchCard from '../../components/matching/MatchCard'

function Profile({ extraction }) {
  const x = extraction
  return (
    <div className="space-y-4 text-sm">
      <div className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-amber-900">
        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
        <p>
          Extracted automatically from the resume and may contain mistakes. The applicant has {x.verified ? '' : 'not '}confirmed these details.
        </p>
      </div>
      {x.summary && <p className="text-slate-700">{x.summary}</p>}
      {x.skills.length > 0 && (
        <div>
          <h3 className="text-xs font-semibold text-slate-500">Skills</h3>
          <ul className="mt-2 flex flex-wrap gap-2">{x.skills.map((s) => <li key={s}><Badge tone="purple">{s}</Badge></li>)}</ul>
        </div>
      )}
      {x.experience.length > 0 && (
        <div>
          <h3 className="text-xs font-semibold text-slate-500">Experience</h3>
          <ul className="mt-2 space-y-2">
            {x.experience.map((e, i) => (
              <li key={i}>
                <p className="font-medium text-slate-900">{e.title}{e.company ? `, ${e.company}` : ''}</p>
                <p className="text-xs text-slate-500">{e.period}</p>
                {e.description && <p className="text-slate-700">{e.description}</p>}
              </li>
            ))}
          </ul>
        </div>
      )}
      {x.education.length > 0 && (
        <div>
          <h3 className="text-xs font-semibold text-slate-500">Education</h3>
          <ul className="mt-2 space-y-1">
            {x.education.map((e, i) => (
              <li key={i} className="text-slate-700">
                {[e.degree, e.field].filter(Boolean).join(' in ')}{e.institution ? `, ${e.institution}` : ''}{e.year ? ` (${e.year})` : ''}
              </li>
            ))}
          </ul>
        </div>
      )}
      {x.certifications.length > 0 && (
        <div>
          <h3 className="text-xs font-semibold text-slate-500">Certifications</h3>
          <ul className="mt-2 flex flex-wrap gap-2">{x.certifications.map((c) => <li key={c}><Badge>{c}</Badge></li>)}</ul>
        </div>
      )}
    </div>
  )
}

export default function RecruiterApplicationDetail() {
  const { id } = useParams()
  const toast = useToast()
  const [app, setApp] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [status, setStatus] = useState('')
  const [remarks, setRemarks] = useState('')
  const [busy, setBusy] = useState(false)
  const [confirmReject, setConfirmReject] = useState(false)
  const [noteBody, setNoteBody] = useState('')
  const [noteBusy, setNoteBusy] = useState(false)

  const load = useCallback(async () => {
    try {
      const a = await getApplication(id)
      setApp(a)
      setStatus(a.allowed_next_statuses[0] ?? '')
      setError(null)
    } catch (err) {
      setError(err.status === 404 ? 'Application not found.' : err.message)
    } finally {
      setLoading(false)
    }
  }, [id])

  useEffect(() => { load() }, [load])

  const applyStatus = async () => {
    setBusy(true)
    try {
      await updateStatus(id, status, remarks.trim())
      toast.success(`Status changed to ${statusLabel(status)}.`)
      setRemarks('')
      await load()
    } catch (err) {
      toast.error(err.errors?.status?.[0] || err.errors?.remarks?.[0] || err.message)
    } finally {
      setBusy(false)
      setConfirmReject(false)
    }
  }

  const submitStatus = (e) => {
    e.preventDefault()
    if (status === 'rejected') setConfirmReject(true)
    else applyStatus()
  }

  const submitNote = async (e) => {
    e.preventDefault()
    if (!noteBody.trim()) return
    setNoteBusy(true)
    try {
      const note = await addNote(id, noteBody.trim())
      setApp((a) => ({ ...a, notes: [...a.notes, note] }))
      setNoteBody('')
    } catch (err) {
      toast.error(err.errors?.body?.[0] || err.message)
    } finally {
      setNoteBusy(false)
    }
  }

  if (loading) return <div className="grid place-items-center p-12"><Spinner label="Loading application" /></div>

  if (error) {
    return (
      <div className="space-y-3">
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>
        <Link to="/recruiter/applications" className="text-sm font-medium text-brand-700 hover:underline">Back to applications</Link>
      </div>
    )
  }

  return (
    <div className="mx-auto max-w-4xl space-y-5">
      <Link to="/recruiter/applications" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Applications
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-slate-900">{app.applicant.name}</h1>
          <p className="mt-1 text-sm text-slate-500">{app.applicant.email} | applied for {app.job.title}</p>
        </div>
        <StatusBadge status={app.status} />
      </div>

      <Card title="Update status">
        {app.allowed_next_statuses.length === 0 ? (
          <p className="text-sm text-slate-600">This application is {statusLabel(app.status).toLowerCase()}, so no further changes are possible.</p>
        ) : (
          <form onSubmit={submitStatus} className="space-y-3">
            <Select label="New status" value={status} onChange={(e) => setStatus(e.target.value)}>
              {app.allowed_next_statuses.map((s) => <option key={s} value={s}>{statusLabel(s)}</option>)}
            </Select>
            <Textarea label="Remarks (optional)" rows={3} maxLength={500} value={remarks} onChange={(e) => setRemarks(e.target.value)}
              hint="Visible to the applicant in their progress timeline." />
            <Button type="submit" loading={busy}>Update status</Button>
          </form>
        )}
      </Card>

      <div className="grid gap-5 lg:grid-cols-2">
        <Card title="Applicant profile">
          <Profile extraction={app.extraction} />
        </Card>

        <div className="space-y-5">
          <Card title="Application">
            <dl className="space-y-3 text-sm">
              <div>
                <dt className="text-xs text-slate-500">Resume file</dt>
                <dd className="mt-0.5 font-medium text-slate-900">{app.resume.original_name}</dd>
                <dd className="text-xs text-slate-500">File download becomes available once the backend is connected.</dd>
              </div>
              <div>
                <dt className="text-xs text-slate-500">Cover letter</dt>
                <dd className="mt-0.5 whitespace-pre-line text-slate-700">{app.cover_letter || 'None provided.'}</dd>
              </div>
            </dl>
          </Card>
          <Card title="Status history">
            <Timeline history={app.history} />
          </Card>
        </div>
      </div>

      <MatchCard applicationId={app.id} />

      <AiInterviewCard applicationId={app.id} status={app.status} />

      <Card title="Private recruiter notes">
        <p className="mb-3 text-xs text-slate-500">Only recruiters can see these notes. Applicants never do.</p>
        {app.notes.length === 0 ? (
          <p className="text-sm text-slate-500">No notes yet.</p>
        ) : (
          <ul className="mb-4 space-y-3">
            {app.notes.map((n) => (
              <li key={n.id} className="rounded-lg bg-slate-50 p-3 text-sm">
                <p className="whitespace-pre-line text-slate-800">{n.body}</p>
                <p className="mt-1 text-xs text-slate-500">{n.author.name} | {formatDateTime(n.created_at)}</p>
              </li>
            ))}
          </ul>
        )}
        <form onSubmit={submitNote} className="space-y-3">
          <Textarea label="Add a note" rows={3} maxLength={1000} value={noteBody} onChange={(e) => setNoteBody(e.target.value)}
            hint="Keep notes job-related." />
          <Button type="submit" loading={noteBusy} disabled={!noteBody.trim()}>Add note</Button>
        </form>
      </Card>

      <ConfirmDialog
        open={confirmReject}
        danger
        title="Reject this application?"
        message={`${app.applicant.name} will be notified of the rejection. Consider adding remarks first.`}
        confirmLabel="Reject"
        onConfirm={applyStatus}
        onCancel={() => setConfirmReject(false)}
      />
    </div>
  )
}