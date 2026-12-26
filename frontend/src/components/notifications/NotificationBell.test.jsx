import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { vi } from 'vitest'
import { NotificationContext } from '../../context/NotificationContext'
import NotificationBell from './NotificationBell'

vi.mock('../../context/AuthContext', () => ({ useAuth: () => ({ user: { role: 'applicant' } }) }))

const now = new Date().toISOString()
const items = [
  { id: 1, type: 'application_status_changed', title: 'Application update', body: 'Moved to under review.', data: { application_id: 5 }, read_at: null, created_at: now },
  { id: 2, type: 'interview_scheduled', title: 'Interview scheduled', body: 'See the calendar.', data: {}, read_at: now, created_at: now },
]

function setup(overrides = {}) {
  const value = { items, unread: 1, refresh: vi.fn(), markRead: vi.fn(), markAllRead: vi.fn(), ...overrides }
  render(
    <MemoryRouter>
      <NotificationContext.Provider value={value}>
        <NotificationBell />
      </NotificationContext.Provider>
    </MemoryRouter>,
  )
  return value
}

describe('NotificationBell', () => {
  it('announces the unread count', () => {
    setup()
    expect(screen.getByRole('button', { name: 'Notifications, 1 unread' })).toBeInTheDocument()
  })

  it('marks a notification read when it is opened', async () => {
    const value = setup()
    await userEvent.click(screen.getByRole('button', { name: /Notifications/ }))
    await userEvent.click(screen.getByText('Application update'))
    expect(value.markRead).toHaveBeenCalledWith(1)
  })

  it('marks everything as read', async () => {
    const value = setup()
    await userEvent.click(screen.getByRole('button', { name: /Notifications/ }))
    await userEvent.click(screen.getByRole('button', { name: 'Mark all as read' }))
    expect(value.markAllRead).toHaveBeenCalled()
  })

  it('shows an empty state', async () => {
    setup({ items: [], unread: 0 })
    await userEvent.click(screen.getByRole('button', { name: 'Notifications' }))
    expect(screen.getByText('No notifications yet.')).toBeInTheDocument()
  })
})