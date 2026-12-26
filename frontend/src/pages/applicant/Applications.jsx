import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listApplications } from '../../api/applications'
import StatusBadge from '../../components/applications/StatusBadge'
import Button from '../../components/ui/Button'
import DataTable from '../../components/ui/DataTable'
import Select from '../../components/ui/Select'
import { STATUS_OPTIONS, formatDateTime } from '../../utils/applications'

export default function MyApplications() {
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [], meta: { current_page: 1, last_page: 1 } })

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listApplications({ status, page })
      .then((res) => { if (!off) setState({ loading: false, error: null, rows: res.data, meta: res.meta }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [status, page, reload])

  const columns = [
    {
      key: 'job',
      header: 'Job',
      render: (a) => (
        <div>
          <p className="font-medium text-slate-900">{a.job.title}</p>
          <p className="text-xs text-slate-500">{a.job.location}</p>
        </div>
      ),
    },
    { key: 'status', header: 'Status', render: (a) => <StatusBadge status={a.status} /> },
    { key: 'created_at', header: 'Applied', render: (a) => formatDateTime(a.created_at) },
    {
      key: 'actions',
      header: '',
      render: (a) => (
        <Link to={`/applicant/applications/${a.id}`} className="rounded-lg px-2 py-1 text-sm font-medium text-brand-700 hover:bg-brand-50">
          View progress
        </Link>
      ),
    },
  ]

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">My applications</h1>
      <div className="max-w-xs">
        <Select label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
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
          emptyTitle="No applications yet"
          emptyDescription="Browse jobs and apply to see your progress here."
          page={state.meta.current_page}
          lastPage={state.meta.last_page}
          onPageChange={setPage}
        />
      )}
    </div>
  )
}