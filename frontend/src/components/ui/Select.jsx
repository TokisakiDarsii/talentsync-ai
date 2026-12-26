import { useId } from 'react'

export default function Select({ label, error, children, className = '', ...props }) {
  const id = useId()
  return (
    <div className={className}>
      <label htmlFor={id} className="block text-sm font-medium text-slate-700">{label}</label>
      <select
        id={id}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        className={`mt-1 w-full rounded-lg border bg-surface px-3 py-2 text-sm shadow-sm focus:outline-2 focus:outline-brand-500 ${error ? 'border-red-400' : 'border-slate-300'}`}
        {...props}
      >
        {children}
      </select>
      {error && <p id={`${id}-error`} className="mt-1 text-xs text-red-700">{error}</p>}
    </div>
  )
}