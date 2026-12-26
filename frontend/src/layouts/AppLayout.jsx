import { Suspense, useEffect, useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { WifiOff } from 'lucide-react'
import Sidebar from './Sidebar'
import Topbar from './Topbar'
import EmailVerificationBanner from '../components/auth/EmailVerificationBanner'
import BackToTop from '../components/ui/BackToTop'
import ErrorBoundary from '../components/ui/ErrorBoundary'
import Spinner from '../components/ui/Spinner'
import { useAuth } from '../context/AuthContext'
import { NotificationProvider } from '../context/NotificationContext'
import { navigation } from './navigation'

function useOnline() {
  const [online, setOnline] = useState(() => (typeof navigator === 'undefined' ? true : navigator.onLine))
  useEffect(() => {
    const on = () => setOnline(true)
    const off = () => setOnline(false)
    window.addEventListener('online', on)
    window.addEventListener('offline', off)
    return () => {
      window.removeEventListener('online', on)
      window.removeEventListener('offline', off)
    }
  }, [])
  return online
}

const PageLoader = () => <div className="grid place-items-center p-12"><Spinner label="Loading page" /></div>

export default function AppLayout() {
  const { user } = useAuth()
  const { pathname } = useLocation()
  const [menuOpen, setMenuOpen] = useState(false)
  const online = useOnline()

  useEffect(() => { window.scrollTo(0, 0) }, [pathname])

  if (!user) return null

  const skip = (e) => {
    e.preventDefault()
    document.getElementById('main')?.focus()
  }

  return (
    <NotificationProvider>
      <div className="min-h-screen">
        {/* A thin progress line that runs across the top whenever you change page. */}
        <div key={pathname} aria-hidden="true" className="route-bar pointer-events-none fixed left-0 top-0 z-[70] h-0.5 bg-brand-500" />
        <a
          href="#main"
          onClick={skip}
          className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-white"
        >
          Skip to content
        </a>
        <Sidebar items={navigation[user.role] ?? []} open={menuOpen} onClose={() => setMenuOpen(false)} />
        <div className="lg:pl-64">
          <Topbar onMenu={() => setMenuOpen(true)} />
          <EmailVerificationBanner />
          {!online && (
            <div role="alert" className="flex items-center justify-center gap-2 bg-amber-100 px-4 py-2 text-sm text-amber-900">
              <WifiOff className="h-4 w-4" aria-hidden="true" />
              You are offline. Changes may not be saved until your connection returns.
            </div>
          )}
          <main id="main" tabIndex={-1} className="p-4 outline-none sm:p-6 lg:p-8">
            <div key={pathname} className="animate-fade">
              <ErrorBoundary resetKey={pathname}>
                <Suspense fallback={<PageLoader />}>
                  <Outlet />
                </Suspense>
              </ErrorBoundary>
            </div>
          </main>
        </div>
        <BackToTop />
      </div>
    </NotificationProvider>
  )
}