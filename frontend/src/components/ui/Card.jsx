export default function Card({ title, children, className = '' }) {
  return (
    <section className={`rounded-xl border border-slate-200 bg-surface p-5 shadow-sm ${className}`}>
      {title && <h2 className="mb-3 text-base font-semibold text-slate-900">{title}</h2>}
      {children}
    </section>
  )
}