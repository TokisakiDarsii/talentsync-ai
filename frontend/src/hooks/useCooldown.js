import { useCallback, useEffect, useState } from 'react'

// A countdown in whole seconds, used for retry locks (too many attempts, resend email).
export default function useCooldown() {
  const [endsAt, setEndsAt] = useState(0)
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (!endsAt) return undefined
    const tick = () => {
      const t = Date.now()
      setNow(t)
      if (t >= endsAt) setEndsAt(0)
    }
    tick()
    const id = setInterval(tick, 250)
    return () => clearInterval(id)
  }, [endsAt])

  const remaining = endsAt ? Math.max(0, Math.ceil((endsAt - now) / 1000)) : 0

  const start = useCallback((seconds) => {
    const t = Date.now()
    setNow(t)
    setEndsAt(t + seconds * 1000)
  }, [])

  return { remaining, start }
}