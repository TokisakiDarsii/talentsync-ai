import { Loader2 } from 'lucide-react'

const SHINE =
  'before:pointer-events-none before:absolute before:inset-0 before:-translate-x-full before:bg-linear-to-r before:from-transparent before:via-white/25 before:to-transparent before:transition-transform before:duration-700 hover:before:translate-x-full disabled:before:hidden'
const LIFT = 'hover:-translate-y-px hover:shadow-md disabled:hover:translate-y-0 disabled:hover:shadow-sm'

const variants = {
  primary: `bg-brand-600 text-white shadow-sm hover:bg-brand-500 focus-visible:outline-brand-600 ${LIFT} ${SHINE}`,
  secondary: 'border border-slate-300 bg-surface text-slate-700 hover:border-slate-400 hover:bg-slate-100 focus-visible:outline-slate-400',
  danger: `bg-red-600 text-white shadow-sm hover:bg-red-500 focus-visible:outline-red-600 ${LIFT}`,
  ghost: 'text-slate-700 hover:bg-slate-100 focus-visible:outline-slate-400',
}

export default function Button({
  variant = 'primary',
  loading = false,
  disabled = false,
  type = 'button',
  className = '',
  children,
  ...props
}) {
  return (
    <button
      type={type}
      disabled={disabled || loading}
      className={`relative inline-flex items-center justify-center gap-2 overflow-hidden rounded-lg px-4 py-2 text-sm font-medium transition duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60 disabled:active:scale-100 ${variants[variant]} ${className}`}
      {...props}
    >
      {loading && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />}
      {children}
    </button>
  )
}