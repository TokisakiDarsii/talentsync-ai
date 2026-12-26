import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { AlertTriangle, ArrowLeft } from 'lucide-react'
import { getResume, parseResume, saveExtraction } from '../../api/resumes'
import ExtractionForm from '../../components/resumes/ExtractionForm'
import Button from '../../components/ui/Button'
import Spinner from '../../components/ui/Spinner'
import { useToast } from '../../components/ui/Toast'
import { isPending } from '../../utils/resumes'

export default function ResumeReview() {
  const { id } = useParams()
  const navigate = useNavigate()
  const toast = useToast()
  const [resume, setResume] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const load = useCallback(async () => {
    try {
      setResume(await getResume(id))
      setError(null)
    } catch (err) {
      setError(err.status === 404 ? 'Resume not found.' : err.message)
    } finally {
      setLoading(false)
    }
  }, [id])

  useEffect(() => { load() }, [load])

  const waiting = resume ? isPending(resume) : false
  useEffect(() => {
    if (!waiting) return
    const timer = setInterval(load, 2000)
    return () => clearInterval(timer)
  }, [waiting, load])

  const retry = async () => {
    try {
      await parseResume(id)
      await load()
    } catch (err) {
      toast.error(err.message)
    }
  }

  const save = async (extraction) => {
    await saveExtraction(id, extraction)
    toast.success('Resume details saved and confirmed.')
    navigate('/applicant/resumes')
  }

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <Link to="/applicant/resumes" className="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> My resumes
      </Link>

      {loading && <div className="grid place-items-center p-12"><Spinner label="Loading resume" /></div>}
      {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{error}</p>}

      {resume && (
        <>
          <h1 className="truncate text-2xl font-semibold text-slate-900">{resume.original_name}</h1>

          {waiting && (
            <div className="flex items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
              <Spinner label="Extracting" /> Extracting details from your resume. This can take a moment.
            </div>
          )}

          {resume.parse_status === 'failed' && (
            <div role="alert" className="flex items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
              <span>{resume.error}</span>
              <Button variant="secondary" onClick={retry}>Retry extraction</Button>
            </div>
          )}

          {resume.parse_status === 'parsed' && resume.extraction && (
            <>
              <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                <p>
                  These details were extracted automatically
                  {typeof resume.extraction.confidence === 'number' && ` (confidence ${Math.round(resume.extraction.confidence * 100)}%)`}
                  {' '}and may contain mistakes. Please check each field and fix anything that is wrong or missing before applying.
                </p>
              </div>
              <ExtractionForm initial={resume.extraction} onSubmit={save} onCancel={() => navigate('/applicant/resumes')} />
            </>
          )}
        </>
      )}
    </div>
  )
}