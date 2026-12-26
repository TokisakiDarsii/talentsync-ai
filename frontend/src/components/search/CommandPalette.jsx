import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Briefcase, ClipboardList, Search } from 'lucide-react'
import { listApplications } from '../../api/applications'
import { listJobs } from '../../api/jobs'
import { useAuth } from '../../context/AuthContext'
import useDebounce from '../../hooks/useDebounce'
import { navigation } from '../../layouts/navigation'
import { statusLabel } from '../../utils/applications'

const EMPTY = { q: '', jobs: [], apps: [] }

function Palette({ onClose }) {
  const { user } = useAuth()
  const navigate = useNavigate()
  const inputRef = useRef(null)
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(0)
  const [remote, setRemote] = useState(EMPTY)
  const term = useDebounce(query.trim(), 250)
  const searchable = user.role !== 'admin' && term.length >= 2

  useEffect(() => {
    const previous = document.activeElement
    inputRef.current?.focus()
    return () => previous?.focus?.()
  }, [])

  useEffect(() => {
    if (!searchable) return undefined
    let off = false
    Promise.allSettled([
      listJobs({ search: term, per_page: 5 }),
      listApplications({ search: term, per_page: 5 }),
    ]).then(([jobs, apps]) => {
      if (off) return
      setRemote({
        q: term,
        jobs: jobs.status === 'fulfilled' ? jobs.value.data : [],
        apps: apps.status === 'fulfilled' ? apps.value.data : [],
      })
    })
    return () => { off = true }
  }, [term, searchable])

  const fresh = searchable && remote.q === term
  const loading = searchable && !fresh
  const needle = query.trim().toLowerCase()

  const entries = useMemo(() => {
    const pages = (navigation[user.role] ?? [])
      .filter((item) => !needle || item.label.toLowerCase().includes(needle))
      .map((item) => ({ id: `page-${item.to}`, group: 'Pages', label: item.label, hint: '', icon: item.icon, to: item.to }))
    if (!fresh) return pages

    const jobs = remote.jobs.map((j) => ({
      id: `job-${j.id}`,
      group: 'Jobs',
      label: j.title,
      hint: j.location,
      icon: Briefcase,
      to: user.role === 'recruiter' ? `/recruiter/jobs/${j.id}/edit` : `/applicant/jobs/${j.id}`,
    }))
    const apps = remote.apps.map((a) => ({
      id: `app-${a.id}`,
      group: 'Applications',
      label: user.role === 'recruiter' ? (a.applicant?.name ?? 'Applicant') : a.job.title,
      hint: user.role === 'recruiter' ? a.job.title : statusLabel(a.status),
      icon: ClipboardList,
      to: `/${user.role}/applications/${a.id}`,
    }))
    return [...pages, ...jobs, ...apps]
  }, [needle, fresh, remote, user.role])

  const current = Math.min(active, Math.max(entries.length - 1, 0))

  useEffect(() => {
    document.getElementById(`palette-opt-${current}`)?.scrollIntoView?.({ block: 'nearest' })
  }, [current])

  const go = (entry) => {
    navigate(entry.to)
    onClose()
  }

  const onKeyDown = (e) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      setActive(Math.min(current + 1, entries.length - 1))
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setActive(Math.max(current - 1, 0))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      if (entries[current]) go(entries[current])
    } else if (e.key === 'Escape') {
      e.preventDefault()
      onClose()
    }
  }

  return (
    <div
      className="animate-fade fixed inset-0 z-50 grid place-items-start justify-items-center bg-black/40 p-4 pt-[12vh] backdrop-blur-sm"
      onMouseDown={(e) => { if (e.target === e.currentTarget) onClose() }}
    >
      <div role="dialog" aria-modal="true" aria-label="Search" className="animate-pop w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-surface shadow-2xl">
        <div className="flex items-center gap-3 border-b border-slate-200 px-4">
          <Search className="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
          <input
            ref={inputRef}
            role="combobox"
            aria-expanded="true"
            aria-controls="palette-list"
            aria-activedescendant={entries.length ? `palette-opt-${current}` : undefined}
            aria-label="Search pages, jobs and applications"
            value={query}
            onChange={(e) => { setQuery(e.target.value); setActive(0) }}
            onKeyDown={onKeyDown}
            placeholder={user.role === 'admin' ? 'Search pages' : 'Search pages, jobs and applications'}
            className="h-12 w-full bg-transparent text-sm outline-none placeholder:text-slate-400"
          />
        </div>

        <ul id="palette-list" role="listbox" aria-label="Results" className="max-h-80 overflow-y-auto p-2">
          {entries.map((entry, i) => {
            const Icon = entry.icon
            const selected = i === current
            return (
              <Fragment key={entry.id}>
                {(i === 0 || entries[i - 1].group !== entry.group) && (
                  <li role="presentation" className="px-3 pb-1 pt-2 text-xs font-medium text-slate-500">{entry.group}</li>
                )}
                <li
                  id={`palette-opt-${i}`}
                  role="option"
                  aria-selected={selected}
                  onMouseMove={() => setActive(i)}
                  onClick={() => go(entry)}
                  className={`flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm ${selected ? 'bg-brand-50 text-brand-700' : 'text-slate-700'}`}
                >
                  <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                  <span className="truncate font-medium">{entry.label}</span>
                  {entry.hint && <span className="ml-auto shrink-0 truncate text-xs text-slate-500">{entry.hint}</span>}
                </li>
              </Fragment>
            )
          })}
          {loading && <li role="presentation" className="px-3 py-3 text-sm text-slate-500">Searching...</li>}
          {!loading && entries.length === 0 && (
            <li role="presentation" className="px-3 py-6 text-center text-sm text-slate-500">No matches.</li>
          )}
        </ul>

        <p className="border-t border-slate-200 px-4 py-2 text-xs text-slate-500">
          Arrow keys to move, Enter to open, Esc to close.
        </p>
      </div>
    </div>
  )
}

// Mounted only while open, so every visit starts with an empty search.
export default function CommandPalette({ open, onClose }) {
  if (!open) return null
  return <Palette onClose={onClose} />
}