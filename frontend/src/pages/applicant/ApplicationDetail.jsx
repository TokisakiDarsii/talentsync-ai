import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import { getApplication, withdrawApplication } from '../../api/applications'
import StatusBadge from '../../components/applications/StatusBadge'
import Timeline from '../../components/applications/Timeline'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import ConfirmDialog from '../../components/ui/ConfirmDialog'
import Spinner from '../../components/ui/Spinner'
import { useToast } from '../../components/ui/Toast'
import { employmentLabel } from '../../utils/jobs'
import ApplicantAiCard from '../../components/ai/ApplicantAiCard'

export default function ApplicantApplicationDetail() {
  const { id } = useParams()
  const toast = useToast()
  const [app, setApp] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [confirmOpen, setConfirmOpen] = useState(false)

  const load = useCallback(async () => {
    try {
      setApp(await getApplication(id))
      setError(null)
    } catch (err) {
      setError(err.status === 404 ? 'Application not found.' : err.message)
    } finally {
      setLoading(false)
    }
  }, [id])

  useEffect(() => { load() }, [load])

  const withdraw = async () => {
    try {
      await withdrawApplication(id)
      toast.success('Application withdrawn.')
      await load()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setConfirmOpen(false)
    }
  }

  if (loading) return <div className="grid place-items-center p-12"><Spinner label="Loading application" /></div>

  if (error) {
    return (
      <div className="space-y-3">
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>
        <Link to="/applicant/applications" className="text-sm font-medium text-brand-700 hover:underline">Back to my applications</Link>
      </div>
    )
  }

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Link to="/applicant/applications" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> My applications
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-slate-900">{app.job.title}</h1>
          <p className="mt-1 text-sm text-slate-500">
            {app.job.location} | {employmentLabel(app.job.employment_type)}
          </p>
        </div>
        <StatusBadge status={app.status} />
      </div>

      <Card title="Progress">
        <Timeline history={app.history} />
      </Card>

      <Card title="Your application">
        <dl className="space-y-3 text-sm">
          <div>
            <dt className="text-xs text-slate-500">Resume</dt>
            <dd className="mt-0.5 font-medium text-slate-900">{app.resume.original_name}</dd>
          </div>
          <div>
            <dt className="text-xs text-slate-500">Cover letter</dt>
            <dd className="mt-0.5 whitespace-pre-line text-slate-700">{app.cover_letter || 'None provided.'}</dd>
          </div>
        </dl>
      </Card>

      <ApplicantAiCard applicationId={app.id} />

      {app.can_withdraw && (
        <div>
          <Button variant="danger" onClick={() => setConfirmOpen(true)}>Withdraw application</Button>
        </div>
      )}

      <ConfirmDialog
        open={confirmOpen}
        danger
        title="Withdraw application?"
        message="The recruiter will see that you withdrew. You cannot re-apply to this job afterwards."
        confirmLabel="Withdraw"
        onConfirm={withdraw}
        onCancel={() => setConfirmOpen(false)}
      />
    </div>
  )
}