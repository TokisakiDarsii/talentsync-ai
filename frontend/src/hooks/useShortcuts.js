import { useEffect, useRef } from 'react'

const isTyping = (el) => Boolean(el) && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))

// ?  opens help, T  toggles the theme, G then a letter goes to a page.
// Ignored while typing in a field or when Ctrl, Cmd or Alt is held (so browser shortcuts keep working).
export default function useShortcuts({ routes = {}, onHelp, onTheme, onNavigate }) {
  const waitingForSecondKey = useRef(0)

  useEffect(() => {
    const onKey = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey || isTyping(e.target)) return
      const key = e.key.toLowerCase()

      if (waitingForSecondKey.current && Date.now() < waitingForSecondKey.current) {
        waitingForSecondKey.current = 0
        if (routes[key]) {
          e.preventDefault()
          onNavigate?.(routes[key])
        }
        return
      }

      if (e.key === '?') {
        e.preventDefault()
        onHelp?.()
      } else if (key === 't') {
        onTheme?.()
      } else if (key === 'g') {
        waitingForSecondKey.current = Date.now() + 1500
      }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [routes, onHelp, onTheme, onNavigate])
}