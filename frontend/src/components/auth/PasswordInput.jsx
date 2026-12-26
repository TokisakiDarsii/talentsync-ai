import { useId, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'

export default function PasswordInput({ label, error, hint, className = '', onKeyUp, onKeyDown, onBlur, ...props }) {
  const id = useId()
  const [visible, setVisible] = useState(false)
  const [caps, setCaps] = useState(false)
  const track = (e) => setCaps(Boolean(e.getModifierState?.('CapsLock')))

  return (
    <div className={className}>
      <label htmlFor={id} className="block text-sm font-medium text-slate-700">{label}</label>
      <div className="relative mt-1">
        <input
          id={id}
          type={visible ? 'text' : 'password'}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
          onKeyUp={(e) => { track(e); onKeyUp?.(e) }}
          onKeyDown={(e) => { track(e); onKeyDown?.(e) }}
          onBlur={(e) => { setCaps(false); onBlur?.(e) }}
          className={`w-full rounded-lg border py-2 pl-3 pr-10 text-sm shadow-sm focus:outline-2 focus:outline-brand-500 ${error ? 'border-red-400' : 'border-slate-300'}`}
          {...props}
        />
        <button
          type="button"
          onClick={() => setVisible((v) => !v)}
          aria-label={visible ? 'Hide password' : 'Show password'}
          aria-pressed={visible}
          className="absolute inset-y-0 right-0 grid w-10 place-items-center rounded-r-lg text-slate-500 transition-colors hover:text-slate-800"
        >
          {visible ? <EyeOff className="h-4 w-4" aria-hidden="true" /> : <Eye className="h-4 w-4" aria-hidden="true" />}
        </button>
      </div>
      {caps && <p role="status" className="mt-1 text-xs text-amber-700">Caps Lock is on.</p>}
      {hint && !error && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
      {error && <p id={`${id}-error`} className="mt-1 text-xs text-red-600">{error}</p>}
    </div>
  )
}