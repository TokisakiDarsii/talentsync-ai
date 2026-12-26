import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Check, ChevronRight, PartyPopper } from 'lucide-react'
import { listApplications } from '../../api/applications'
import { getProfile } from '../../api/profile'
import { listResumes } from '../../api/resumes'
import Card from '../ui/Card'

export function buildSteps({ resumes, applicationsTotal, profile }) {
  return [
    { key: 'resume', title: 'Upload your resume', text: 'PDF or DOCX, up to 5 MB.', to: '/applicant/resumes', done: resumes.length > 0 },
    { key: 'verify', title: 'Check the extracted details', text: 'Fix anything the extraction got wrong.', to: '/applicant/resumes', done: resumes.some((r) => r.verified_at) },
    { key: 'profile', title: 'Complete your profile', text: 'Add your phone number and location.', to: '/applicant/profile', done: Boolean(profile?.phone && profile?.location) },
    { key: 'apply', title: 'Apply to a job', text: 'Find a role that fits and apply.', to: '/applicant/jobs', done: applicationsTotal > 0 },
  ]
}

export default function GettingStarted() {
  const [steps, setSteps] = useState(null)

  useEffect(() => {
    let off = false
    Promise.allSettled([listResumes(), listApplications({ per_page: 1 }), getProfile()]).then(([resumes, apps, profile]) => {
      if (off) return
      // If anything failed to load, stay quiet instead of showing wrong advice.
      if ([resumes, apps, profile].some((r) => r.status === 'rejected')) return
      setSteps(buildSteps({
        resumes: resumes.value,
        applicationsTotal: apps.value.meta?.total ?? apps.value.data.length,
        profile: profile.value.profile,
      }))
    })
    return () => { off = true }
  }, [])

  if (!steps) return null

  const done = steps.filter((s) => s.done).length
  const next = steps.find((s) => !s.done)

  if (!next) {
    return (
      <div role="status" className="flex items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800">
        <PartyPopper className="h-5 w-5 shrink-0" aria-hidden="true" />
        <p>You are all set. Your resume and profile are ready, and you have applied. Good luck!</p>
      </div>
    )
  }

  return (
    <Card title="Getting started">
      <div className="flex items-center gap-3">
        <div
          className="h-2 flex-1 rounded-full bg-slate-100"
          role="progressbar"
          aria-valuemin={0}
          aria-valuemax={steps.length}
          aria-valuenow={done}
          aria-label="Getting started progress"
        >
          <div className="h-2 rounded-full bg-brand-500 transition-all duration-500" style={{ width: `${(done / steps.length) * 100}%` }} />
        </div>
        <span className="text-sm text-slate-500">{done} of {steps.length} steps done</span>
      </div>

      <ul className="mt-4 grid gap-2 sm:grid-cols-2">
        {steps.map((s) => (
          <li key={s.key}>
            <Link
              to={s.to}
              className={`group flex items-center gap-3 rounded-lg border p-3 transition-colors hover:border-brand-300 hover:bg-brand-50/60 ${s.key === next.key ? 'border-brand-200 bg-brand-50/40' : 'border-slate-200'}`}
            >
              <span className={`grid h-6 w-6 shrink-0 place-items-center rounded-full border ${s.done ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-300 text-transparent'}`}>
                <Check className="h-3.5 w-3.5" aria-hidden="true" />
              </span>
              <span className="min-w-0 flex-1">
                <span className={`block text-sm font-medium ${s.done ? 'text-slate-500' : 'text-slate-900'}`}>
                  {s.title}
                  <span className="sr-only">{s.done ? ' (done)' : ' (to do)'}</span>
                </span>
                <span className="block text-xs text-slate-500">{s.text}</span>
              </span>
              <ChevronRight className="h-4 w-4 shrink-0 text-slate-400 transition duration-200 group-hover:translate-x-0.5 group-hover:text-brand-700" aria-hidden="true" />
            </Link>
          </li>
        ))}
      </ul>
    </Card>
  )
}