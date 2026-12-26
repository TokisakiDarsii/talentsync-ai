import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Plus } from 'lucide-react'
import { deleteJob, listJobs, setPublished } from '../../api/jobs'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import Select from '../../components/ui/Select'
import Badge from '../../components/ui/Badge'
import DataTable from '../../components/ui/DataTable'
import ConfirmDialog from '../../components/ui/ConfirmDialog'
import { useToast } from '../../components/ui/Toast'
import useDebounce from '../../hooks/useDebounce'
import { employmentLabel, formatDate, isOpen } from '../../utils/jobs'

function StatusBadge({ job }) {
  if (job.status === 'draft') return <Badge>Draft</Badge>
  if (!isOpen(job)) return <Badge tone="amber">Closed</Badge>
  return <Badge tone="green">Published</Badge>
}

export default function RecruiterJobs() {
  const toast = useToast()
  const [filters, setFilters] = useState({ search: '', status: '' })
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [], meta: { current_page: 1, last_page: 1 } })
  const [toDelete, setToDelete] = useState(null)
  const debouncedSearch = useDebounce(filters.search)

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listJobs({ search: debouncedSearch, status: filters.status, page })
      .then((res) => { if (!off) setState({ loading: false, error: null, rows: res.data, meta: res.meta }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [debouncedSearch, filters.status, page, reload])

  const changeFilter = (field) => (e) => {
    setFilters((f) => ({ ...f, [field]: e.target.value }))
    setPage(1)
  }

  const togglePublish = async (job) => {
    const publishing = job.status !== 'published'
    try {
      await setPublished(job.id, publishing)
      toast.success(publishing ? 'Job published.' : 'Job unpublished.')
      setReload((n) => n + 1)
    } catch (err) {
      toast.error(err.errors?.deadline?.[0] || err.message)
    }
  }

  const confirmDelete = async () => {
    try {
      await deleteJob(toDelete.id)
      toast.success('Job deleted.')
      if (state.rows.length === 1 && page > 1) setPage((p) => p - 1)
      setReload((n) => n + 1)
    } catch (err) {
      toast.error(err.message)
    } finally {
      setToDelete(null)
    }
  }

  const columns = [
    {
      key: 'title',
      header: 'Job',
      render: (j) => (
        <div>
          <p className="font-medium text-slate-900">{j.title}</p>
          <p className="text-xs text-slate-500">{j.location}</p>
        </div>
      ),
    },
    { key: 'category', header: 'Category', render: (j) => j.category?.name ?? '-' },
    { key: 'employment_type', header: 'Type', render: (j) => employmentLabel(j.employment_type) },
    { key: 'deadline', header: 'Deadline', render: (j) => formatDate(j.deadline) },
    { key: 'status', header: 'Status', render: (j) => <StatusBadge job={j} /> },
    { key: 'applications_count', header: 'Applicants' },
    {
      key: 'actions',
      header: 'Actions',
      render: (j) => (
        <div className="flex items-center gap-1">
          <Link to={`/recruiter/jobs/${j.id}/edit`} className="rounded-lg px-2 py-1 text-sm font-medium text-brand-700 hover:bg-brand-50">Edit</Link>
          <Button variant="ghost" className="px-2 py-1" onClick={() => togglePublish(j)}>
            {j.status === 'published' ? 'Unpublish' : 'Publish'}
          </Button>
          <Button variant="ghost" className="px-2 py-1 text-red-700 hover:bg-red-50" onClick={() => setToDelete(j)}>Delete</Button>
        </div>
      ),
    },
  ]

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold text-slate-900">Job postings</h1>
        <Link to="/recruiter/jobs/new" className="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-500">
          <Plus className="h-4 w-4" aria-hidden="true" />
          New job
        </Link>
      </div>

      <div className="grid gap-3 sm:grid-cols-3">
        <Input className="sm:col-span-2" label="Search" placeholder="Title, skill or keyword" value={filters.search} onChange={changeFilter('search')} />
        <Select label="Status" value={filters.status} onChange={changeFilter('status')}>
          <option value="">All</option>
          <option value="draft">Draft</option>
          <option value="published">Published</option>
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
          emptyTitle="No job postings found"
          emptyDescription="Create a job or adjust your filters."
          page={state.meta.current_page}
          lastPage={state.meta.last_page}
          onPageChange={setPage}
        />
      )}

      <ConfirmDialog
        open={Boolean(toDelete)}
        danger
        title="Delete job posting?"
        message={toDelete ? `"${toDelete.title}" will be removed from the list. This cannot be undone from the interface.` : ''}
        confirmLabel="Delete"
        onConfirm={confirmDelete}
        onCancel={() => setToDelete(null)}
      />
    </div>
  )
}