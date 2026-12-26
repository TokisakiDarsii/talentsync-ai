import { Briefcase, Check } from 'lucide-react'
import HeroHighlights from '../components/auth/HeroHighlights'
import ThemeToggle from '../components/ui/ThemeToggle'

const steps = ['Applied', 'Reviewed', 'Shortlisted', 'Interviewed', 'Hired']

function Pipeline() {
  return (
    <ol className="relative space-y-6" aria-label="The hiring pipeline">
      <span aria-hidden="true" className="pipeline-line absolute bottom-3 left-[11px] top-3 w-px bg-white/25" />
      {steps.map((step, i) => {
        const last = i === steps.length - 1
        return (
          <li key={step} className="pipeline-step relative flex items-center gap-4" style={{ animationDelay: `${350 + i * 230}ms` }}>
            <span
              className={`grid h-6 w-6 shrink-0 place-items-center rounded-full border ${last ? 'pipeline-done border-hero-accent bg-hero-accent text-hero' : 'border-white/40 bg-hero'}`}
            >
              {last ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : <span className="h-1.5 w-1.5 rounded-full bg-hero-muted" />}
            </span>
            <span className={`text-sm ${last ? 'font-semibold text-white' : 'text-hero-text'}`}>{step}</span>
          </li>
        )
      })}
    </ol>
  )
}

export default function AuthLayout({ icon: Icon, title, subtitle, children, footer }) {
  const follow = (e) => {
    const box = e.currentTarget.getBoundingClientRect()
    e.currentTarget.style.setProperty('--mx', `${e.clientX - box.left}px`)
    e.currentTarget.style.setProperty('--my', `${e.clientY - box.top}px`)
  }

  return (
    <div className="grid min-h-screen lg:grid-cols-2">
      <aside onMouseMove={follow} className="hero-surface hidden flex-col justify-between gap-10 bg-hero p-12 text-white lg:flex">
        <div className="flex items-center gap-2.5 text-lg font-semibold">
          <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand-600">
            <Briefcase className="h-4 w-4" aria-hidden="true" />
          </span>
          RecruitAI
        </div>

        <div className="max-w-md space-y-8">
          <div className="space-y-3">
            <h2 className="text-3xl font-semibold leading-tight">From first application to final decision, in one place.</h2>
            <p className="text-hero-text">Review resumes, run interviews and track every candidate. The AI suggests. People decide.</p>
          </div>
          <Pipeline />
        </div>

        <div className="max-w-md space-y-4">
          <HeroHighlights />
          <p className="text-sm text-hero-muted">Runs on your own machine. Applicant data stays with you.</p>
        </div>
      </aside>

      <main className="relative grid place-items-center p-4 sm:p-8">
        <div className="absolute right-4 top-4"><ThemeToggle /></div>
        <div className="animate-rise w-full max-w-sm">
          <div className="mb-6 flex items-center justify-center gap-2.5 text-xl font-semibold text-slate-900 lg:hidden">
            <span className="grid h-8 w-8 place-items-center rounded-lg bg-brand-600 text-white">
              <Briefcase className="h-4 w-4" aria-hidden="true" />
            </span>
            RecruitAI
          </div>
          <div className="rounded-xl border border-slate-200 bg-surface p-6 shadow-sm">
            {Icon && (
              <span className="mb-4 grid h-11 w-11 place-items-center rounded-lg bg-brand-50 text-brand-700">
                <Icon className="h-5 w-5" aria-hidden="true" />
              </span>
            )}
            <h1 className="text-xl font-semibold text-slate-900">{title}</h1>
            {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
            <div className="mt-5">{children}</div>
          </div>
          {footer && <p className="mt-4 text-center text-sm text-slate-600">{footer}</p>}
        </div>
      </main>
    </div>
  )
}