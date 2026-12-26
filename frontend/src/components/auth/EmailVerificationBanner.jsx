import { useState } from 'react'
import { api } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import { useToast } from '../ui/Toast'

export default function EmailVerificationBanner() {
  const { user, refresh } = useAuth()
  const toast = useToast()
  const [sending, setSending] = useState(false)

  if (!user || user.email_verified_at) return null

  const handleResend = async () => {
    setSending(true)

    try {
      const { data } = await api.post('/email/verification-notification')
      await refresh()

      if (data.message?.toLowerCase().includes('already verified')) {
        toast.info(data.message)
      } else {
        toast.success(data.message || 'Verification email sent. Please check your inbox.')
      }
    } catch (error) {
      toast.error(error.message || 'Unable to send the verification email. Please try again.')
    } finally {
      setSending(false)
    }
  }

  return (
    <div className="border-b border-amber-200 bg-amber-50 px-4 py-3 text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
      <div className="mx-auto flex max-w-7xl flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p className="text-sm font-semibold">Verify your email address</p>
          <p className="mt-1 text-sm">
            Please verify your email to help secure your account.
          </p>
        </div>

        <button
          type="button"
          onClick={handleResend}
          disabled={sending}
          className="inline-flex shrink-0 items-center justify-center rounded-lg bg-amber-700 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-amber-600 dark:hover:bg-amber-500"
        >
          {sending ? 'Sending...' : 'Resend verification email'}
        </button>
      </div>
    </div>
  )
}