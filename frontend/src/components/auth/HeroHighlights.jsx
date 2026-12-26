import { useEffect, useState } from 'react'
import { EyeOff, History, ShieldCheck } from 'lucide-react'

const ITEMS = [
  {
    icon: ShieldCheck,
    title: 'AI is advisory, never the decision-maker',
    text: 'Match scores and interview evaluations support the recruiter. Nobody is rejected automatically.',
  },
  {
    icon: EyeOff,
    title: 'Blind review when you need it',
    text: 'Hide names and emails while ranking candidates, so scores rest on skills and experience.',
  },
  {
    icon: History,
    title: 'Every step on the record',
    text: 'Each status change keeps who made it, when it happened and why.',
  },
]

const canRotate = () =>
  typeof window !== 'undefined' &&
  typeof window.matchMedia === 'function' &&
  !window.matchMedia('(prefers-reduced-motion: reduce)').matches

export default function HeroHighlights() {
  const [index, setIndex] = useState(0)
  const [paused, setPaused] = useState(false)

  useEffect(() => {
    if (paused || !canRotate()) return undefined
    const id = setInterval(() => setIndex((i) => (i + 1) % ITEMS.length), 6000)
    return () => clearInterval(id)
  }, [paused])

  const { icon: Icon, title, text } = ITEMS[index]

  return (
    <section
      aria-roledescription="carousel"
      aria-label="Product highlights"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
      className="rounded-xl border border-white/15 bg-white/5 p-5"
    >
      <div key={index} className="animate-fade min-h-28">
        <div className="flex items-center gap-2 text-white">
          <Icon className="h-4 w-4 shrink-0 text-hero-muted" aria-hidden="true" />
          <h3 className="text-sm font-semibold">{title}</h3>
        </div>
        <p className="mt-2 text-sm text-hero-text">{text}</p>
      </div>
      <div className="mt-4 flex gap-2" role="group" aria-label="Choose a highlight">
        {ITEMS.map((item, i) => (
          <button
            key={item.title}
            type="button"
            onClick={() => setIndex(i)}
            aria-label={`Show highlight ${i + 1}: ${item.title}`}
            aria-current={i === index ? 'true' : undefined}
            className={`h-1.5 rounded-full transition-all duration-300 ${i === index ? 'w-6 bg-hero-accent' : 'w-3 bg-white/30 hover:bg-white/50'}`}
          />
        ))}
      </div>
    </section>
  )
}