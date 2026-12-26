import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Calendar, MapPin, SearchX } from 'lucide-react'
import { listJobs } from '../../api/jobs'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import EmptyState from '../../components/ui/EmptyState'
import Input from '../../components/ui/Input'
import Select from '../../components/ui/Select'
import Spinner from '../../components/ui/Spinner'
import useCategories from '../../hooks/useCategories'
import useDebounce from '../../hooks/useDebounce'
import { EMPLOYMENT_TYPES, employmentLabel, formatDate } from '../../utils/jobs'

const noFilters = { search: '', category_id: '', employment_type: '', location: '' }

function JobCard({ job }) {
  return (
    <Link to={`/applicant/jobs/${job.id}`} className="block rounded-xl border border-slate-200 bg-surface p-5 shadow-sm group transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md">
      <div className="flex items-start justify-between gap-2">
        <h2 className="text-base font-semibold text-slate-900 transition-colors group-hover:text-brand-700">{job.title}</h2>
        {job.has_applied && <Badge tone="green">Applied</Badge>}
      </div>
      <div className="mt-2 flex flex-wrap gap-2">
        {job.category && <Badge tone="blue">{job.category.name}</Badge>}
        <Badge>{employmentLabel(job.employment_type)}</Badge>
      </div>
      <p className="mt-3 flex items-center gap-1.5 text-sm text-slate-600">
        <MapPin className="h-4 w-4" aria-hidden="true" /> {job.location}
      </p>
      <p className="mt-1 flex items-center gap-1.5 text-sm text-slate-600">
        <Calendar className="h-4 w-4" aria-hidden="true" /> Apply by {formatDate(job.deadline)}
      </p>
      <p className="mt-3 line-clamp-1 text-xs text-slate-500">{job.required_skills.join(' | ')}</p>
    </Link>
  )
}

export default function ApplicantJobs() {
  const categories = useCategories()
  const [filters, setFilters] = useState(noFilters)
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [state, setState] = useState({ loading: true, error: null, rows: [], meta: { current_page: 1, last_page: 1, total: 0 } })
  const debounced = useDebounce(filters)

  useEffect(() => {
    let off = false
    setState((s) => ({ ...s, loading: true, error: null }))
    listJobs({ ...debounced, page })
      .then((res) => { if (!off) setState({ loading: false, error: null, rows: res.data, meta: res.meta }) })
      .catch((err) => { if (!off) setState((s) => ({ ...s, loading: false, error: err.message })) })
    return () => { off = true }
  }, [debounced, page, reload])

  const change = (field) => (e) => {
    setFilters((f) => ({ ...f, [field]: e.target.value }))
    setPage(1)
  }

  const hasFilters = Object.values(filters).some(Boolean)

  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">Browse jobs</h1>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Input label="Keyword" placeholder="Title or skill" value={filters.search} onChange={change('search')} />
        <Select label="Category" value={filters.category_id} onChange={change('category_id')}>
          <option value="">All categories</option>
          {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </Select>
        <Select label="Employment type" value={filters.employment_type} onChange={change('employment_type')}>
          <option value="">All types</option>
          {EMPLOYMENT_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
        </Select>
        <Input label="Location" placeholder="City or Remote" value={filters.location} onChange={change('location')} />
      </div>

      {hasFilters && (
        <Button variant="ghost" onClick={() => { setFilters(noFilters); setPage(1) }}>Clear filters</Button>
      )}

      {state.loading && <div className="grid place-items-center p-12"><Spinner label="Loading jobs" /></div>}

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={() => setReload((n) => n + 1)}>Retry</Button>
        </div>
      )}

      {!state.loading && !state.error && state.rows.length === 0 && (
        <EmptyState icon={SearchX} title="No jobs match your search" description="Try different keywords or clear your filters." />
      )}

      {!state.loading && !state.error && state.rows.length > 0 && (
        <>
          <p className="text-sm text-slate-500">{state.meta.total} job{state.meta.total === 1 ? '' : 's'} found</p>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {state.rows.map((job) => <JobCard key={job.id} job={job} />)}
          </div>
          {state.meta.last_page > 1 && (
            <div className="flex items-center justify-between text-sm text-slate-600">
              <span>Page {state.meta.current_page} of {state.meta.last_page}</span>
              <div className="flex gap-2">
                <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                <Button variant="secondary" disabled={page >= state.meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  )
}