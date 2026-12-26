import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { FileText } from 'lucide-react'
import { deleteResume, listResumes, parseResume, uploadResume } from '../../api/resumes'
import Badge from '../../components/ui/Badge'
import Button from '../../components/ui/Button'
import ConfirmDialog from '../../components/ui/ConfirmDialog'
import EmptyState from '../../components/ui/EmptyState'
import Spinner from '../../components/ui/Spinner'
import { useToast } from '../../components/ui/Toast'
import { formatSize, isPending, statusMeta, validateFile } from '../../utils/resumes'

export default function Resumes() {
  const toast = useToast()
  const inputRef = useRef(null)
  const [state, setState] = useState({ loading: true, error: null, rows: [] })
  const [uploading, setUploading] = useState(false)
  const [toDelete, setToDelete] = useState(null)

  const load = useCallback(async () => {
    try {
      const rows = await listResumes()
      setState({ loading: false, error: null, rows })
    } catch (err) {
      setState((s) => ({ ...s, loading: false, error: err.message }))
    }
  }, [])

  useEffect(() => { load() }, [load])

  const waiting = state.rows.some(isPending)
  useEffect(() => {
    if (!waiting) return
    const timer = setInterval(load, 2000)
    return () => clearInterval(timer)
  }, [waiting, load])

  const onFile = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    const problem = validateFile(file)
    if (problem) {
      toast.error(problem)
      return
    }
    setUploading(true)
    try {
      await uploadResume(file)
      toast.success('Resume uploaded. Extracting details...')
      await load()
    } catch (err) {
      toast.error(err.errors?.file?.[0] || err.message)
    } finally {
      setUploading(false)
    }
  }

  const retry = async (resume) => {
    try {
      await parseResume(resume.id)
      await load()
    } catch (err) {
      toast.error(err.message)
    }
  }

  const confirmDelete = async () => {
    try {
      await deleteResume(toDelete.id)
      toast.success('Resume deleted.')
      await load()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setToDelete(null)
    }
  }

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <h1 className="text-2xl font-semibold text-slate-900">My resumes</h1>

      <div className="rounded-xl border border-slate-200 bg-surface p-5 shadow-sm">
        <label htmlFor="resume-file" className="block text-sm font-medium text-slate-700">Upload a resume</label>
        <input
          id="resume-file"
          ref={inputRef}
          type="file"
          accept=".pdf,.docx"
          disabled={uploading}
          onChange={onFile}
          className="mt-2 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-600 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-brand-700 disabled:opacity-60"
        />
        <p className="mt-2 text-xs text-slate-500">PDF or DOCX, up to 5 MB. Details are extracted automatically and you can correct them.</p>
        {uploading && <div className="mt-3"><Spinner label="Uploading" /></div>}
      </div>

      {state.loading && <div className="grid place-items-center p-8"><Spinner label="Loading resumes" /></div>}

      {state.error && (
        <div role="alert" className="flex items-center justify-between rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <span>{state.error}</span>
          <Button variant="secondary" onClick={load}>Retry</Button>
        </div>
      )}

      {!state.loading && !state.error && state.rows.length === 0 && (
        <EmptyState icon={FileText} title="No resumes yet" description="Upload a PDF or DOCX resume to apply for jobs." />
      )}

      <ul className="space-y-3">
        {state.rows.map((r) => {
          const meta = statusMeta[r.parse_status]
          return (
            <li key={r.id} className="rounded-xl border border-slate-200 bg-surface p-4 shadow-sm">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="truncate font-medium text-slate-900">{r.original_name}</p>
                  <p className="text-xs text-slate-500">
                    {formatSize(r.size)} | uploaded {new Date(r.created_at).toLocaleDateString()}
                  </p>
                  {r.parse_status === 'failed' && <p className="mt-1 text-sm text-red-700">{r.error}</p>}
                </div>
                <div className="flex items-center gap-2">
                  <Badge tone={meta.tone}>{meta.label}</Badge>
                  {r.parse_status === 'parsed' && (r.verified_at ? <Badge tone="green">Verified</Badge> : <Badge tone="amber">Needs review</Badge>)}
                </div>
              </div>
              <div className="mt-3 flex flex-wrap gap-1 border-t border-slate-100 pt-3">
                {r.parse_status === 'parsed' && (
                  <Link to={`/applicant/resumes/${r.id}`} className="rounded-lg px-3 py-1.5 text-sm font-medium text-brand-700 hover:bg-brand-50">
                    Review details
                  </Link>
                )}
                {r.parse_status === 'failed' && (
                  <Button variant="ghost" className="px-3 py-1.5" onClick={() => retry(r)}>Retry extraction</Button>
                )}
                <Button variant="ghost" className="px-3 py-1.5 text-red-700 hover:bg-red-50" onClick={() => setToDelete(r)}>Delete</Button>
              </div>
            </li>
          )
        })}
      </ul>

      <ConfirmDialog
        open={Boolean(toDelete)}
        danger
        title="Delete resume?"
        message={toDelete ? `"${toDelete.original_name}" and its extracted details will be removed.` : ''}
        confirmLabel="Delete"
        onConfirm={confirmDelete}
        onCancel={() => setToDelete(null)}
      />
    </div>
  )
}