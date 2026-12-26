import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ArrowLeft, CheckCircle2 } from 'lucide-react'
import { applyToJob, getJob } from '../../api/jobs'
import { listResumes } from '../../api/resumes'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Modal from '../../components/ui/Modal'
import Select from '../../components/ui/Select'
import Spinner from '../../components/ui/Spinner'
import Textarea from '../../components/ui/Textarea'
import { useToast } from '../../components/ui/Toast'
import { educationLabel, employmentLabel, formatDate, isOpen } from '../../utils/jobs'

function Fact({ label, children }) {
  return (
    <div>
      <dt className="text-xs text-slate-500">{label}</dt>
      <dd className="mt-0.5 text-sm font-medium text-slate-900">{children}</dd>
    </div>
  )
}

export default function JobDetail() {
  const { id } = useParams()
  const toast = useToast()
  const [job, setJob] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [applyOpen, setApplyOpen] = useState(false)
  const [resumes, setResumes] = useState([])
  const [resumesLoading, setResumesLoading] = useState(false)
  const [resumeId, setResumeId] = useState('')
  const [coverLetter, setCoverLetter] = useState('')
  const [applying, setApplying] = useState(false)

  useEffect(() => {
    let off = false
    getJob(id)
      .then((j) => { if (!off) setJob(j) })
      .catch((e) => { if (!off) setError(e.status === 404 ? 'This job is no longer available.' : e.message) })
      .finally(() => { if (!off) setLoading(false) })
    return () => { off = true }
  }, [id])

  const openApply = async () => {
    setApplyOpen(true)
    setResumesLoading(true)
    try {
      const ready = (await listResumes()).filter((r) => r.parse_status === 'parsed')
      setResumes(ready)
      setResumeId((prev) => prev || (ready[0] ? String(ready[0].id) : ''))
    } catch (err) {
      toast.error(err.message)
      setApplyOpen(false)
    } finally {
      setResumesLoading(false)
    }
  }

  const apply = async () => {
    setApplying(true)
    try {
      await applyToJob(job.id, Number(resumeId), coverLetter.trim())
      setJob((j) => ({ ...j, has_applied: true }))
      toast.success('Application submitted. Good luck!')
      setApplyOpen(false)
      setCoverLetter('')
    } catch (err) {
      if (err.status === 409) setJob((j) => ({ ...j, has_applied: true }))
      toast.error(err.errors?.resume_id?.[0] || err.message)
      setApplyOpen(false)
    } finally {
      setApplying(false)
    }
  }

  if (loading) return <div className="grid place-items-center p-12"><Spinner label="Loading job" /></div>

  if (error) {
    return (
      <div className="space-y-3">
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>
        <Link to="/applicant/jobs" className="text-sm font-medium text-brand-700 hover:underline">Back to jobs</Link>
      </div>
    )
  }

  const open = isOpen(job)

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Link to="/applicant/jobs" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> All jobs
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-slate-900">{job.title}</h1>
          <div className="mt-2 flex flex-wrap gap-2">
            {job.category && <Badge tone="blue">{job.category.name}</Badge>}
            <Badge>{employmentLabel(job.employment_type)}</Badge>
            {!open && <Badge tone="amber">Closed</Badge>}
          </div>
        </div>
        {job.has_applied ? (
          <p className="inline-flex items-center gap-2 rounded-lg bg-green-50 px-3 py-2 text-sm font-medium text-green-800">
            <CheckCircle2 className="h-4 w-4" aria-hidden="true" /> You have applied
          </p>
        ) : (
          <Button disabled={!open} onClick={openApply}>Apply now</Button>
        )}
      </div>

      <Card>
        <dl className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          <Fact label="Location">{job.location}</Fact>
          <Fact label="Deadline">{formatDate(job.deadline)}</Fact>
          <Fact label="Open positions">{job.positions}</Fact>
          <Fact label="Education">{educationLabel(job.education_level)}</Fact>
          <Fact label="Experience">{job.min_experience_years === 0 ? 'No minimum' : `${job.min_experience_years}+ years`}</Fact>
        </dl>
      </Card>

      <Card title="About the role">
        <p className="whitespace-pre-line text-sm leading-relaxed text-slate-700">{job.description}</p>
      </Card>

      <Card title="Skills">
        <h3 className="text-xs font-semibold text-slate-500">Required</h3>
        <ul className="mt-2 flex flex-wrap gap-2">
          {job.required_skills.map((s) => <li key={s}><Badge tone="purple">{s}</Badge></li>)}
        </ul>
        {job.preferred_skills.length > 0 && (
          <>
            <h3 className="mt-4 text-xs font-semibold text-slate-500">Preferred</h3>
            <ul className="mt-2 flex flex-wrap gap-2">
              {job.preferred_skills.map((s) => <li key={s}><Badge>{s}</Badge></li>)}
            </ul>
          </>
        )}
      </Card>

      <Modal
        open={applyOpen}
        onClose={() => !applying && setApplyOpen(false)}
        title={`Apply for ${job.title}`}
        footer={
          <>
            <Button variant="secondary" onClick={() => setApplyOpen(false)} disabled={applying}>Cancel</Button>
            <Button loading={applying} disabled={resumesLoading || !resumeId} onClick={apply}>Submit application</Button>
          </>
        }
      >
        {resumesLoading ? (
          <div className="grid place-items-center p-4"><Spinner label="Loading your resumes" /></div>
        ) : resumes.length === 0 ? (
          <p className="text-sm text-slate-600">
            You need a ready resume to apply.{' '}
            <Link to="/applicant/resumes" className="font-medium text-brand-700 hover:underline">Upload one here</Link>
            , wait for extraction to finish, then come back.
          </p>
        ) : (
          <div className="space-y-4">
            <Select label="Resume" value={resumeId} onChange={(e) => setResumeId(e.target.value)}>
              {resumes.map((r) => (
                <option key={r.id} value={r.id}>{r.original_name}{r.verified_at ? '' : ' (not reviewed yet)'}</option>
              ))}
            </Select>
            <Textarea label="Cover letter (optional)" rows={5} maxLength={1000} value={coverLetter}
              onChange={(e) => setCoverLetter(e.target.value)} />
          </div>
        )}
      </Modal>
    </div>
  )
}