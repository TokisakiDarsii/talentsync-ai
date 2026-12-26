import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listApplications } from '../../api/applications'
import { listJobs } from '../../api/jobs'
import StatusBadge from '../../components/applications/StatusBadge'
import Button from '../../components/ui/Button'
import DataTable from '../../components/ui/DataTable'
import Input from '../../components/ui/Input'
import Select from '../../components/ui/Select'
import useDebounce from '../../hooks/useDebounce'
import { STATUS_OPTIONS, formatDateTime } from '../../utils/applications'

export default function RecruiterApplications() {
  const [filters, setFilters] = useState({ search: '', job_id: '', status: '' })
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [jobs, setJobs] = useState([])
  const [state, setState] = useState({ loading: true, error: null, rows: [], meta: { current_page: 1, last_page: 1 } })
  const debouncedSearch = useDebounce(filters.search)

  useEffect(() => {
    listJobs({ per_page: 50 }).then((res) => setJobs(res.data)).catch(() => {})
  }, [])

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listApplications({ search: debouncedSearch, job_id: filters.job_id, status: filters.status, page })
      .then((res) => { if (!off) setState({ loading: false, error: null, rows: res.data, meta: res.meta }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [debouncedSearch, filters.job_id, filters.status, page, reload])

  const change = (field) => (e) => {
    setFilters((f) => ({ ...f, [field]: e.target.value }))
    setPage(1)
  }

  const columns = [
    {
      key: 'applicant',
      header: 'Applicant',
      render: (a) => (
        <div>
          <p className="font-medium text-slate-900">{a.applicant.name}</p>
          <p className="text-xs text-slate-500">{a.applicant.email}</p>
        </div>
      ),
    },
    { key: 'job', header: 'Job', render: (a) => a.job.title },
    { key: 'status', header: 'Status', render: (a) => <StatusBadge status={a.status} /> },
    { key: 'created_at', header: 'Applied', render: (a) => formatDateTime(a.created_at) },
    {
      key: 'actions',
      header: '',
      render: (a) => (
        <Link to={`/recruiter/applications/${a.id}`} className="rounded-lg px-2 py-1 text-sm font-medium text-brand-700 hover:bg-brand-50">
          Review
        </Link>
      ),
    },
  ]

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">Applications</h1>

      <div className="grid gap-3 sm:grid-cols-3">
        <Input label="Search" placeholder="Name, email or job" value={filters.search} onChange={change('search')} />
        <Select label="Job" value={filters.job_id} onChange={change('job_id')}>
          <option value="">All jobs</option>
          {jobs.map((j) => <option key={j.id} value={j.id}>{j.title}</option>)}
        </Select>
        <Select label="Status" value={filters.status} onChange={change('status')}>
          <option value="">All statuses</option>
          {STATUS_OPTIONS.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
        </Select>
      </div>

      {state.error ? (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => setReload((n) => n + 1)}>Retry</Button>
        </div>
      ) : (
        <DataTable
          columns={columns}
          rows={state.rows}
          loading={state.loading}
          emptyTitle="No applications found"
          emptyDescription="Applications appear here when applicants apply to your jobs."
          page={state.meta.current_page}
          lastPage={state.meta.last_page}
          onPageChange={setPage}
        />
      )}
    </div>
  )
}