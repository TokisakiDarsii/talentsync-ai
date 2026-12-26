import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { listNotifications, markAllNotificationsRead, markNotificationRead } from '../api/notifications'
import { useAuth } from './AuthContext'
import { createEcho } from '../lib/createEcho'

export const NotificationContext = createContext(null)

const POLL_MS = 15000
const MAX_ITEMS = 6

export function NotificationProvider({ children }) {
  const { user } = useAuth()
  const userId = user?.id

  const [state, setState] = useState({ items: [], unread: 0 })

  const refresh = useCallback(async () => {
    try {
      const res = await listNotifications({ per_page: MAX_ITEMS })
      setState({ items: res.data, unread: res.meta.unread_count })
    } catch {
      // Keep the last known state; the next poll tries again.
    }
  }, [])

  // Initial load and polling fallback.
  useEffect(() => {
    refresh()

    const timer = setInterval(() => {
      if (!document.hidden) refresh()
    }, POLL_MS)

    const onVisible = () => {
      if (!document.hidden) refresh()
    }

    document.addEventListener('visibilitychange', onVisible)

    return () => {
      clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisible)
    }
  }, [refresh])

  // Subscribe to the signed-in user's private Laravel notification channel.
  useEffect(() => {
    if (userId == null) return undefined

    const echo = createEcho()
    if (!echo) return undefined

    const channelName = `App.Models.User.${userId}`

    echo.private(channelName).notification((notification) => {
      if (!notification?.id) return

      const incoming = {
        id: notification.id,
        type: notification.type || '',
        title: notification.title || '',
        body: notification.body || '',
        data: notification.data || {},
        read_at: notification.read_at || null,
        created_at: notification.created_at || new Date().toISOString(),
      }

      setState((current) => {
        // Avoid duplicate entries and duplicate unread-count increments.
        if (current.items.some((item) => item.id === incoming.id)) {
          return current
        }

        return {
          items: [incoming, ...current.items].slice(0, MAX_ITEMS),
          unread: current.unread + (incoming.read_at ? 0 : 1),
        }
      })
    })

    return () => {
      echo.leave(channelName)
      echo.disconnect()
    }
  }, [userId])

  const markRead = useCallback(async (id) => {
    const stamp = new Date().toISOString()

    setState((current) => {
      const target = current.items.find((item) => item.id === id)

      return {
        ...current,
        items: current.items.map((item) => (
          item.id === id && !item.read_at
            ? { ...item, read_at: stamp }
            : item
        )),
        unread: target && !target.read_at
          ? Math.max(0, current.unread - 1)
          : current.unread,
      }
    })

    try {
      await markNotificationRead(id)
    } catch {
      // The refresh below restores the server state.
    }

    await refresh()
  }, [refresh])

  const markAllRead = useCallback(async () => {
    try {
      await markAllNotificationsRead()
    } catch {
      // The refresh below restores the server state.
    }

    await refresh()
  }, [refresh])

  const value = useMemo(
    () => ({ ...state, refresh, markRead, markAllRead }),
    [state, refresh, markRead, markAllRead],
  )

  return (
    <NotificationContext.Provider value={value}>
      {children}
    </NotificationContext.Provider>
  )
}

export const useNotifications = () => useContext(NotificationContext)
