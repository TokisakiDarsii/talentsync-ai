import { notificationLink, timeAgo } from './notifications'

describe('notificationLink', () => {
  it('opens the application for the current role', () => {
    const n = { type: 'application_status_changed', data: { application_id: 7 } }
    expect(notificationLink(n, 'applicant')).toBe('/applicant/applications/7')
    expect(notificationLink({ type: 'application_submitted', data: { application_id: 7 } }, 'recruiter')).toBe('/recruiter/applications/7')
  })

  it('opens the interview calendar for interview notifications', () => {
    expect(notificationLink({ type: 'interview_cancelled', data: {} }, 'applicant')).toBe('/applicant/interviews')
  })

  it('opens the AI interview for the right role', () => {
    expect(notificationLink({ type: 'ai_interview_invited', data: { session_id: 3 } }, 'applicant')).toBe('/applicant/ai-interviews/3')
    expect(notificationLink({ type: 'ai_interview_submitted', data: { session_id: 3 } }, 'recruiter')).toBe('/recruiter/ai-interviews/3')
  })

  it('falls back to the role home for unknown types', () => {
    expect(notificationLink({ type: 'something_new', data: {} }, 'admin')).toBe('/admin')
  })
})

describe('timeAgo', () => {
  const now = new Date('2026-12-10T12:00:00Z').getTime()
  const ago = (seconds) => new Date(now - seconds * 1000).toISOString()

  it('formats recent times', () => {
    expect(timeAgo(ago(10), now)).toBe('Just now')
    expect(timeAgo(ago(5 * 60), now)).toBe('5 min ago')
    expect(timeAgo(ago(3 * 3600), now)).toBe('3 hr ago')
    expect(timeAgo(ago(2 * 86400), now)).toBe('2 days ago')
  })
})