import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react'

const ToastContext = createContext(null)
const icons = { success: CheckCircle2, error: AlertCircle, info: Info }
const colors = {
  success: 'border-green-200 bg-green-50 text-green-800',
  error: 'border-red-200 bg-red-50 text-red-800',
  info: 'border-blue-200 bg-blue-50 text-blue-800',
}
const DURATION = 4500
let nextId = 1

// Each toast counts down on its own and pauses while the pointer or keyboard focus is on it.
function ToastItem({ toast, onDismiss }) {
  const { id, type, message } = toast
  const Icon = icons[type]
  const [paused, setPaused] = useState(false)
  const remaining = useRef(DURATION)

  useEffect(() => {
    if (paused) return undefined
    const startedAt = Date.now()
    const timer = setTimeout(() => onDismiss(id), remaining.current)
    return () => {
      clearTimeout(timer)
      remaining.current = Math.max(0, remaining.current - (Date.now() - startedAt))
    }
  }, [paused, id, onDismiss])

  return (
    <div
      role="status"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
      className={`animate-slide-in relative overflow-hidden rounded-lg border p-3 text-sm shadow-lg ${colors[type]}`}
    >
      <div className="flex items-start gap-2">
        <Icon className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
        <p className="flex-1">{message}</p>
        <button type="button" onClick={() => onDismiss(id)} aria-label="Dismiss notification" className="rounded opacity-70 transition-opacity hover:opacity-100">
          <X className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
      <span
        aria-hidden="true"
        className="toast-bar absolute inset-x-0 bottom-0 h-0.5 bg-current opacity-40"
        style={{ animationDuration: `${DURATION}ms`, animationPlayState: paused ? 'paused' : 'running' }}
      />
    </div>
  )
}

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])

  const dismiss = useCallback((id) => setToasts((t) => t.filter((x) => x.id !== id)), [])
  const push = useCallback((type, message) => setToasts((t) => [...t, { id: nextId++, type, message }]), [])

  const toast = useMemo(() => ({
    success: (m) => push('success', m),
    error: (m) => push('error', m),
    info: (m) => push('info', m),
  }), [push])

  return (
    <ToastContext.Provider value={toast}>
      {children}
      <div className="fixed right-4 top-4 z-[60] flex w-full max-w-sm flex-col gap-2" aria-live="polite">
        {toasts.map((t) => <ToastItem key={t.id} toast={t} onDismiss={dismiss} />)}
      </div>
    </ToastContext.Provider>
  )
}

export const useToast = () => useContext(ToastContext)