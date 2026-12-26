import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import EmailVerificationBanner from './EmailVerificationBanner'

const mocks = vi.hoisted(() => ({
  post: vi.fn(),
  refresh: vi.fn(),
  success: vi.fn(),
  error: vi.fn(),
  info: vi.fn(),
  user: null,
}))

vi.mock('../../api/client', () => ({
  api: { post: mocks.post },
}))

vi.mock('../../context/AuthContext', () => ({
  useAuth: () => ({
    user: mocks.user,
    refresh: mocks.refresh,
  }),
}))

vi.mock('../ui/Toast', () => ({
  useToast: () => ({
    success: mocks.success,
    error: mocks.error,
    info: mocks.info,
  }),
}))

describe('EmailVerificationBanner', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.user = {
      id: 1,
      email: 'applicant@example.com',
      email_verified_at: null,
    }
    mocks.refresh.mockResolvedValue(undefined)
  })

  it('does not appear when the email is already verified', () => {
    mocks.user.email_verified_at = '2026-12-26T01:00:00.000000Z'

    render(<EmailVerificationBanner />)

    expect(screen.queryByText('Verify your email address')).not.toBeInTheDocument()
  })

  it('appears when the email is not verified', () => {
    render(<EmailVerificationBanner />)

    expect(screen.getByText('Verify your email address')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Resend verification email' })).toBeInTheDocument()
  })

  it('sends a verification email and shows success feedback', async () => {
    mocks.post.mockResolvedValue({
      data: { message: 'Verification link sent.' },
    })

    render(<EmailVerificationBanner />)

    fireEvent.click(screen.getByRole('button', { name: 'Resend verification email' }))

    await waitFor(() => {
      expect(mocks.post).toHaveBeenCalledWith('/email/verification-notification')
      expect(mocks.refresh).toHaveBeenCalled()
      expect(mocks.success).toHaveBeenCalledWith('Verification link sent.')
    })
  })

  it('shows an error when sending fails', async () => {
    mocks.post.mockRejectedValue(new Error('Unable to send email.'))

    render(<EmailVerificationBanner />)

    fireEvent.click(screen.getByRole('button', { name: 'Resend verification email' }))

    await waitFor(() => {
      expect(mocks.error).toHaveBeenCalledWith('Unable to send email.')
    })
  })

  it('disables the button while the request is pending', async () => {
    let resolveRequest
    mocks.post.mockReturnValue(new Promise((resolve) => {
      resolveRequest = resolve
    }))

    render(<EmailVerificationBanner />)

    fireEvent.click(screen.getByRole('button', { name: 'Resend verification email' }))

    expect(screen.getByRole('button', { name: 'Sending...' })).toBeDisabled()

    resolveRequest({ data: { message: 'Verification link sent.' } })

    await waitFor(() => {
      expect(screen.getByRole('button', { name: 'Resend verification email' })).toBeEnabled()
    })
  })
})