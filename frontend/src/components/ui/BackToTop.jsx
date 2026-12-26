import { useEffect, useState } from 'react'
import { ArrowUp } from 'lucide-react'

export default function BackToTop() {
  const [show, setShow] = useState(false)

  useEffect(() => {
    const onScroll = () => setShow(window.scrollY > 480)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  if (!show) return null

  return (
    <button
      type="button"
      onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })}
      aria-label="Back to top"
      data-tip="Back to top"
      data-tip-pos="top"
      data-tip-align="end"
      className="animate-pop fixed bottom-6 right-6 z-30 grid h-11 w-11 place-items-center rounded-full border border-slate-200 bg-surface text-slate-700 shadow-lg transition duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:text-brand-700"
    >
      <ArrowUp className="h-5 w-5" aria-hidden="true" />
    </button>
  )
}