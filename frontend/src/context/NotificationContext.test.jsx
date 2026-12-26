import { act, renderHook } from '@testing-library/react'
import { vi } from 'vitest'
import {
  listNotifications,
  markNotificationRead,
  markAllNotificationsRead,
} from '../api/notifications'
import { useAuth } from './AuthContext'
import { createEcho } from '../lib/createEcho'
import {
  NotificationProvider,
  useNotifications,
} from './NotificationContext'

vi.mock('../api/notifications', () => ({
  listNotifications: vi.fn(),
  markNotificationRead: vi.fn(),
  markAllNotificationsRead: vi.fn(),
}))

vi.mock('./AuthContext', () => ({
  useAuth: vi.fn(),
}))

vi.mock('../lib/createEcho', () => ({
  createEcho: vi.fn(),
}))

const notifications = [
  {
    id: 'notification-1',
    type: 'application_status_changed',
    title: 'Application update',
    body: 'Your application was reviewed.',
    data: { application_id: 5 },
    read_at: null,
    created_at: '2026-12-16T08:00:00.000Z',
  },
  {
    id: 'notification-2',
    type: 'interview_scheduled',
    title: 'Interview scheduled',
    body: 'Your interview is scheduled.',
    data: {},
    read_at: '2026-12-16T08:10:00.000Z',
    created_at: '2026-12-16T08:00:00.000Z',
  },
]

const response = {
  data: notifications,
  meta: {
    current_page: 1,
    last_page: 1,
    per_page: 6,
    total: 2,
    unread_count: 1,
  },
}

let notificationHandler
let echoMock
let channelMock

const wrapper = ({ children }) => (
  <NotificationProvider>{children}</NotificationProvider>
)

beforeEach(() => {
  vi.useFakeTimers()
  vi.clearAllMocks()

  notificationHandler = undefined

  channelMock = {
    notification: vi.fn((callback) => {
      notificationHandler = callback
      return channelMock
    }),
  }

  echoMock = {
    private: vi.fn(() => channelMock),
    leave: vi.fn(),
    disconnect: vi.fn(),
  }

  useAuth.mockReturnValue({ user: { id: 42 } })
  createEcho.mockReturnValue(echoMock)

  listNotifications.mockResolvedValue(response)
  markNotificationRead.mockResolvedValue(notifications[0])
  markAllNotificationsRead.mockResolvedValue({ data: { updated: 1 } })
})

afterEach(() => {
  vi.useRealTimers()
})

describe('NotificationProvider', () => {
  it('loads notifications and the unread count on mount', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(listNotifications).toHaveBeenCalledWith({ per_page: 6 })
    expect(result.current.items).toEqual(notifications)
    expect(result.current.unread).toBe(1)
  })

  it('refreshes notifications every 15 seconds', async () => {
    renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(listNotifications).toHaveBeenCalledTimes(1)

    await act(async () => {
      await vi.advanceTimersByTimeAsync(15000)
    })

    expect(listNotifications).toHaveBeenCalledTimes(2)
  })

  it('subscribes to the signed-in user private notification channel', async () => {
    renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(createEcho).toHaveBeenCalledTimes(1)
    expect(echoMock.private).toHaveBeenCalledWith('App.Models.User.42')
    expect(channelMock.notification).toHaveBeenCalledTimes(1)
    expect(notificationHandler).toEqual(expect.any(Function))
  })

  it('adds a real-time notification and increments the unread count', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    const incoming = {
      id: 'notification-live',
      type: 'application_received',
      title: 'New application',
      body: 'A new applicant has applied.',
      data: { application_id: 99 },
      read_at: null,
      created_at: '2026-12-16T09:00:00.000Z',
    }

    await act(async () => {
      notificationHandler(incoming)
    })

    expect(result.current.items[0]).toEqual(incoming)
    expect(result.current.unread).toBe(2)
  })

  it('receives real-time interview reminder notifications', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    const incoming = {
      id: 'interview-reminder-live',
      type: 'interview_reminder',
      title: 'Interview reminder',
      body: 'Your interview is coming up.',
      data: { interview_id: 25 },
      read_at: null,
      created_at: '2026-12-26T09:00:00.000Z',
    }

    await act(async () => {
      notificationHandler(incoming)
    })

    expect(result.current.items[0]).toEqual(incoming)
    expect(result.current.unread).toBe(2)
  })

  it('does not add the same real-time notification twice', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    const incoming = {
      id: 'notification-live',
      type: 'application_received',
      title: 'New application',
      body: 'A new applicant has applied.',
      data: {},
      read_at: null,
      created_at: '2026-12-16T09:00:00.000Z',
    }

    await act(async () => {
      notificationHandler(incoming)
      notificationHandler(incoming)
    })

    expect(result.current.items.filter((item) => item.id === incoming.id)).toHaveLength(1)
    expect(result.current.unread).toBe(2)
  })

  it('marks one notification as read and refreshes the list', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    await act(async () => {
      await result.current.markRead('notification-1')
    })

    expect(markNotificationRead).toHaveBeenCalledWith('notification-1')
    expect(listNotifications).toHaveBeenCalledTimes(2)
    expect(result.current.items).toEqual(notifications)
  })

  it('marks all notifications as read and refreshes the list', async () => {
    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    await act(async () => {
      await result.current.markAllRead()
    })

    expect(markAllNotificationsRead).toHaveBeenCalledTimes(1)
    expect(listNotifications).toHaveBeenCalledTimes(2)
  })

  it('keeps the previous state when loading fails', async () => {
    listNotifications.mockRejectedValue(new Error('Server unavailable'))

    const { result } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(result.current.items).toEqual([])
    expect(result.current.unread).toBe(0)
  })

  it('pauses polling while the tab is hidden and refreshes when visible', async () => {
    const originalHidden = Object.getOwnPropertyDescriptor(document, 'hidden')

    Object.defineProperty(document, 'hidden', {
      configurable: true,
      value: true,
    })

    try {
      renderHook(() => useNotifications(), { wrapper })

      await act(async () => {
        await Promise.resolve()
      })

      expect(listNotifications).toHaveBeenCalledTimes(1)

      await act(async () => {
        await vi.advanceTimersByTimeAsync(30000)
      })

      expect(listNotifications).toHaveBeenCalledTimes(1)

      Object.defineProperty(document, 'hidden', {
        configurable: true,
        value: false,
      })

      await act(async () => {
        document.dispatchEvent(new Event('visibilitychange'))
        await Promise.resolve()
      })

      expect(listNotifications).toHaveBeenCalledTimes(2)
    } finally {
      if (originalHidden) {
        Object.defineProperty(document, 'hidden', originalHidden)
      } else {
        delete document.hidden
      }
    }
  })

  it('cleans up the polling timer and Echo connection when unmounted', async () => {
    const { unmount } = renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(listNotifications).toHaveBeenCalledTimes(1)

    unmount()

    expect(echoMock.leave).toHaveBeenCalledWith('App.Models.User.42')
    expect(echoMock.disconnect).toHaveBeenCalledTimes(1)

    await act(async () => {
      await vi.advanceTimersByTimeAsync(30000)
    })

    expect(listNotifications).toHaveBeenCalledTimes(1)
  })

  it('does not create an Echo connection when no user is signed in', async () => {
    useAuth.mockReturnValue({ user: null })

    renderHook(() => useNotifications(), { wrapper })

    await act(async () => {
      await Promise.resolve()
    })

    expect(createEcho).not.toHaveBeenCalled()
  })
})

