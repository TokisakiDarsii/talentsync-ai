import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { listSessions } from '../../api/aiInterviews'
import Card from '../ui/Card'

const messages = {
  in_progress: 'This interview was started and cannot be resumed. If you were disconnected, contact the recruiter.',
  submitted: 'Completed. Thank you, the recruiter will review your answers.',
  abandoned: 'This interview ended early and cannot be restarted. If this was a mistake, contact the recruiter.',
}

export default function ApplicantAiCard({ applicationId }) {
  const [session, setSession] = useState(null)

  useEffect(() => {
    let off = false
    listSessions(applicationId)
      .then((rows) => { if (!off) setSession(rows[0] ?? null) })
      .catch(() => {})
    return () => { off = true }
  }, [applicationId])

  if (!session) return null

  return (
    <Card title="AI-assisted interview">
      {session.status === 'ready' ? (
        <div className="space-y-3 text-sm text-slate-700">
          <p>
            The recruiter invited you to a short text interview ({session.question_count} questions). You can take it once,
            and it cannot be paused or restarted.
          </p>
          <Link
            to={`/applicant/ai-interviews/${session.id}`}
            className="inline-flex rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-500"
          >
            Open interview
          </Link>
        </div>
      ) : (
        <p className="text-sm text-slate-700">{messages[session.status]}</p>
      )}
    </Card>
  )
}