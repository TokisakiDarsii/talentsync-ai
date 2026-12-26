import { useEffect, useState } from 'react'

const canAnimate = () =>
  typeof window !== 'undefined' &&
  typeof window.matchMedia === 'function' &&
  !window.matchMedia('(prefers-reduced-motion: reduce)').matches

// Counts from 0 to the target once. Shows the final value immediately when motion is reduced or unavailable.
export default function useCountUp(target, duration = 650) {
  const [value, setValue] = useState(() => (canAnimate() ? 0 : target))

  useEffect(() => {
    if (!canAnimate()) {
      setValue(target)
      return undefined
    }
    let frame
    const start = performance.now()
    const tick = (now) => {
      const progress = Math.min(1, (now - start) / duration)
      setValue(Math.round(target * (1 - (1 - progress) ** 3)))
      if (progress < 1) frame = requestAnimationFrame(tick)
    }
    frame = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(frame)
  }, [target, duration])

  return value
}