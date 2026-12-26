import { useState } from 'react'
import { Link } from 'react-router-dom'
import { KeyRound, MailCheck } from 'lucide-react'
import { api, ensureCsrfCookie } from '../../api/client'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import useCooldown from '../../hooks/useCooldown'
import AuthLayout from '../../layouts/AuthLayout'
import { isEmail } from '../../utils/auth'

const showDemo = import.meta.env.DEV && import.meta.env.VITE_USE_MOCKS !== 'false'
const backToSignIn = <Link to="/login" className="font-medium text-brand-700 hover:underline">Back to sign in</Link>

export default function ForgotPassword() {
  const [email, setEmail] = useState('')
  const [fieldError, setFieldError] = useState(null)
  const [error, setError] = useState(null)
  const [sentTo, setSentTo] = useState(null)
  const [busy, setBusy] = useState(false)
  const cooldown = useCooldown()

  const send = async (address) => {
    setBusy(true)
    setError(null)
    try {
      await ensureCsrfCookie()
      await api.post('/forgot-password', { email: address })
      setSentTo(address)
      cooldown.start(60)
    } catch (err) {
      setError(err.errors?.email?.[0] || err.message)
    } finally {
      setBusy(false)
    }
  }

  const submit = (e) => {
    e.preventDefault()
    const value = email.trim()
    if (!value) return setFieldError('Enter your email.')
    if (!isEmail(value)) return setFieldError('Enter a valid email address.')
    setFieldError(null)
    return send(value)
  }

  if (sentTo) {
    return (
      <AuthLayout icon={MailCheck} title="Check your email" footer={backToSignIn}>
        <div role="status" className="space-y-4 text-sm text-slate-700">
          <p>
            If <strong className="break-all">{sentTo}</strong> is registered, a link to reset your password is on its way.
            It can take a minute, and it may land in your spam folder.
          </p>
          {error && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-red-700">{error}</p>}
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" loading={busy} disabled={cooldown.remaining > 0} onClick={() => send(sentTo)}>
              {cooldown.remaining > 0 ? `Resend in ${cooldown.remaining}s` : 'Resend email'}
            </Button>
            <Button variant="ghost" onClick={() => { setSentTo(null); setError(null) }}>Use a different email</Button>
          </div>
          {showDemo && (
            <p className="rounded-lg bg-slate-50 p-2.5 text-xs text-slate-500">
              Preview only: no real email is sent yet.{' '}
              <Link to={`/reset-password/demo?email=${encodeURIComponent(sentTo)}`} className="font-medium text-brand-700 hover:underline">
                Open the reset page directly
              </Link>
            </p>
          )}
        </div>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout
      icon={KeyRound}
      title="Forgot your password?"
      subtitle="Enter your email and we will send you a reset link."
      footer={backToSignIn}
    >
      <form onSubmit={submit} noValidate className="space-y-4">
        {error && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{error}</p>}
        <Input
          label="Email"
          type="email"
          autoComplete="email"
          autoFocus
          value={email}
          onChange={(e) => { setEmail(e.target.value); setFieldError(null) }}
          error={fieldError}
        />
        <Button type="submit" loading={busy} className="w-full">Send reset link</Button>
      </form>
    </AuthLayout>
  )
}