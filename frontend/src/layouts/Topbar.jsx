import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { ChevronDown, Keyboard, LogOut, Menu, Search, User } from 'lucide-react'
import { useAuth } from '../context/AuthContext'
import { useTheme } from '../context/ThemeContext'
import { useToast } from '../components/ui/Toast'
import NotificationBell from '../components/notifications/NotificationBell'
import CommandPalette from '../components/search/CommandPalette'
import ShortcutsDialog from '../components/ui/ShortcutsDialog'
import ThemeToggle from '../components/ui/ThemeToggle'
import useShortcuts from '../hooks/useShortcuts'
import { goShortcuts, roleLabels } from './navigation'

const shortcut = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform) ? 'Cmd K' : 'Ctrl K'
const menuItem = 'flex w-full items-center gap-2 px-3 py-2 text-sm text-slate-700 transition-colors hover:bg-slate-50'

export default function Topbar({ onMenu }) {
  const { user, logout } = useAuth()
  const { toggle } = useTheme()
  const toast = useToast()
  const navigate = useNavigate()
  const [menuOpen, setMenuOpen] = useState(false)
  const [searchOpen, setSearchOpen] = useState(false)
  const [helpOpen, setHelpOpen] = useState(false)
  const ref = useRef(null)
  const routes = useMemo(() => goShortcuts[user?.role] ?? {}, [user?.role])

  useShortcuts({ routes, onHelp: () => setHelpOpen(true), onTheme: toggle, onNavigate: navigate })

  useEffect(() => {
    const onClick = (e) => { if (ref.current && !ref.current.contains(e.target)) setMenuOpen(false) }
    const onKey = (e) => {
      if (e.key === 'Escape') setMenuOpen(false)
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault()
        setSearchOpen((open) => !open)
      }
    }
    document.addEventListener('mousedown', onClick)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onClick)
      document.removeEventListener('keydown', onKey)
    }
  }, [])

  if (!user) return null

  const initials = user.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  const signOut = async () => {
    try {
      await logout()
    } catch (err) {
      toast.error(err.message)
    }
  }

  return (
    <>
      <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 border-b border-slate-200/70 px-4 sm:px-6 lg:px-8">
        {/* The frosted layer is a sibling, so it does not affect the dropdowns inside the header. */}
        <div aria-hidden="true" className="absolute inset-0 -z-10 bg-surface/75 backdrop-blur-md" />

        <div className="flex items-center gap-2">
          <button type="button" onClick={onMenu} aria-label="Open menu" className="rounded p-2 text-slate-600 hover:bg-slate-100 lg:hidden">
            <Menu className="h-5 w-5" aria-hidden="true" />
          </button>
          <button
            type="button"
            onClick={() => setSearchOpen(true)}
            aria-label="Search"
            className="group flex items-center gap-2 rounded-lg border border-slate-200 bg-surface/70 px-3 py-1.5 text-sm text-slate-500 transition-colors hover:border-brand-300 hover:text-slate-800"
          >
            <Search className="h-4 w-4 transition-transform duration-200 group-hover:scale-110" aria-hidden="true" />
            <span className="hidden sm:inline">Search</span>
            <kbd className="hidden rounded border border-slate-200 px-1.5 text-[11px] text-slate-400 md:inline">{shortcut}</kbd>
          </button>
        </div>

        <div className="flex items-center gap-1">
          <span className="mr-2 hidden text-sm text-slate-500 xl:block">{roleLabels[user.role]}</span>
          <ThemeToggle />
          <NotificationBell />
          <div className="relative" ref={ref}>
            <button
              type="button"
              onClick={() => setMenuOpen((v) => !v)}
              aria-haspopup="menu"
              aria-expanded={menuOpen}
              data-tip="Account"
              data-tip-align="end"
              className="group relative flex items-center gap-2 rounded-lg p-1.5 transition-colors hover:bg-slate-100"
            >
              <span className="grid h-8 w-8 place-items-center rounded-full bg-brand-600 text-xs font-semibold text-white ring-2 ring-transparent transition duration-200 group-hover:ring-brand-200">{initials}</span>
              <span className="hidden text-sm font-medium text-slate-700 sm:block">{user.name}</span>
              <ChevronDown className={`h-4 w-4 text-slate-500 transition-transform duration-200 ${menuOpen ? 'rotate-180' : ''}`} aria-hidden="true" />
            </button>
            {menuOpen && (
              <div role="menu" className="animate-pop absolute right-0 mt-2 w-60 overflow-hidden rounded-lg border border-slate-200 bg-surface py-1 shadow-lg">
                <div className="border-b border-slate-100 px-3 py-2">
                  <p className="truncate text-sm font-medium text-slate-900">{user.name}</p>
                  <p className="truncate text-xs text-slate-500">{user.email}</p>
                </div>
                <Link to={`/${user.role}/profile`} role="menuitem" onClick={() => setMenuOpen(false)} className={menuItem}>
                  <User className="h-4 w-4" aria-hidden="true" />
                  Your profile
                </Link>
                <button type="button" role="menuitem" onClick={() => { setMenuOpen(false); setHelpOpen(true) }} className={menuItem}>
                  <Keyboard className="h-4 w-4" aria-hidden="true" />
                  Keyboard shortcuts
                </button>
                <button type="button" role="menuitem" onClick={signOut} className={`${menuItem} border-t border-slate-100`}>
                  <LogOut className="h-4 w-4" aria-hidden="true" />
                  Sign out
                </button>
              </div>
            )}
          </div>
        </div>
      </header>
      <CommandPalette open={searchOpen} onClose={() => setSearchOpen(false)} />
      <ShortcutsDialog open={helpOpen} onClose={() => setHelpOpen(false)} role={user.role} />
    </>
  )
}