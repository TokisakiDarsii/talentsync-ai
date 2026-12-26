import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { createJob, getJob, updateJob } from '../../api/jobs'
import JobForm from '../../components/jobs/JobForm'
import Spinner from '../../components/ui/Spinner'
import { useToast } from '../../components/ui/Toast'
import useCategories from '../../hooks/useCategories'

export default function JobEdit() {
  const { id } = useParams()
  const editing = Boolean(id)
  const navigate = useNavigate()
  const toast = useToast()
  const categories = useCategories()
  const [job, setJob] = useState(null)
  const [loading, setLoading] = useState(editing)
  const [error, setError] = useState(null)

  useEffect(() => {
    if (!editing) return
    let off = false
    getJob(id)
      .then((j) => { if (!off) setJob(j) })
      .catch((e) => { if (!off) setError(e.message) })
      .finally(() => { if (!off) setLoading(false) })
    return () => { off = true }
  }, [id, editing])

  const save = async (payload) => {
    if (editing) await updateJob(id, payload)
    else await createJob(payload)
    toast.success(editing ? 'Job updated.' : 'Job created as a draft. Publish it when you are ready.')
    navigate('/recruiter/jobs')
  }

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">{editing ? 'Edit job' : 'New job'}</h1>
      {loading && <Spinner label="Loading job" />}
      {error && (
        <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">
          {error} <Link to="/recruiter/jobs" className="font-medium underline">Back to jobs</Link>
        </p>
      )}
      {!loading && !error && (
        <JobForm
          job={job}
          categories={categories}
          onSubmit={save}
          onCancel={() => navigate('/recruiter/jobs')}
          submitLabel={editing ? 'Save changes' : 'Create job'}
        />
      )}
    </div>
  )
}