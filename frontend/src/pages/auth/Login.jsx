import { useEffect, useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { AlertCircle, CheckCircle2, Info, LockKeyhole } from 'lucide-react'
import PasswordInput from '../../components/auth/PasswordInput'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import { useAuth } from '../../context/AuthContext'
import useCooldown from '../../hooks/useCooldown'
import AuthLayout from '../../layouts/AuthLayout'
import { isEmail } from '../../utils/auth'

const REMEMBER_KEY = 'recruitai_email'
const EXPIRED_KEY = 'recruitai_expired'

const read = (store, key) => {
  try {
    return store.getItem(key)
  } catch {
    return null
  }
}

function greeting() {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'
}

export default function Login() {
  const { user, login } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const verificationStatus = new URLSearchParams(location.search).get('verified')
  const cooldown = useCooldown()
  const [remembered] = useState(() => read(localStorage, REMEMBER_KEY) ?? '')
  const [expired] = useState(() => read(sessionStorage, EXPIRED_KEY) === '1')
  const [form, setForm] = useState({ email: remembered, password: '' })
  const [remember, setRemember] = useState(Boolean(remembered))
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const [shaking, setShaking] = useState(false)

  useEffect(() => {
    try { sessionStorage.removeItem(EXPIRED_KEY) } catch { /* nothing to clear */ }
  }, [])

  if (user) return <Navigate to={`/${user.role}`} replace />

  const locked = cooldown.remaining > 0

  const submit = async (e) => {
    e.preventDefault()
    if (locked) return
    const found = {}
    if (!form.email.trim()) found.email = 'Enter your email.'
    else if (!isEmail(form.email)) found.email = 'Enter a valid email address.'
    if (!form.password) found.password = 'Enter your password.'
    setErrors(found)
    if (Object.keys(found).length) return

    setBusy(true)
    setError(null)
    try {
      const email = form.email.trim()
      const u = await login({ email, password: form.password })
      try {
        if (remember) localStorage.setItem(REMEMBER_KEY, email)
        else localStorage.removeItem(REMEMBER_KEY)
      } catch { /* the sign-in itself still worked */ }
      navigate(`/${u.role}`, { replace: true })
    } catch (err) {
      if (err.status === 429) cooldown.start(err.retryAfter ?? 30)
      setError(err.status === 429 ? err.message : err.errors?.email?.[0] || err.message)
      setShaking(true)
    } finally {
      setBusy(false)
    }
  }

  const setField = (field) => (e) => {
    setForm((f) => ({ ...f, [field]: e.target.value }))
    setErrors((prev) => ({ ...prev, [field]: undefined }))
  }

  const checkEmail = () => {
    if (form.email && !isEmail(form.email)) setErrors((prev) => ({ ...prev, email: 'Enter a valid email address.' }))
  }

  return (
    <AuthLayout
      icon={LockKeyhole}
      title="Sign in"
      subtitle={`${greeting()}. Enter your details to continue.`}
      footer={<>New applicant? <Link to="/register" className="font-medium text-brand-700 hover:underline">Create an account</Link></>}
    >
      {verificationStatus === '1' && (
        <p role="status" className="mb-4 flex items-start gap-2 rounded-lg bg-green-50 p-2.5 text-sm text-green-800">
          <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
          Your email address has been verified successfully. You can now sign in.
        </p>
      )}

      {verificationStatus === 'invalid' && (
        <p role="alert" className="mb-4 flex items-start gap-2 rounded-lg bg-red-50 p-2.5 text-sm text-red-700">
          <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
          This verification link is invalid or has expired. Sign in and request a new verification email.
        </p>
      )}

      {expired && (
        <p role="status" className="mb-4 flex items-start gap-2 rounded-lg bg-blue-50 p-2.5 text-sm text-blue-900">
          <Info className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
          Your session expired. Please sign in again.
        </p>
      )}

      <form onSubmit={submit} noValidate className={`space-y-4 ${shaking ? 'animate-shake' : ''}`} onAnimationEnd={() => setShaking(false)}>
        {error && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{error}</p>}

        <Input
          label="Email"
          type="email"
          autoComplete="username"
          autoFocus={!remembered}
          value={form.email}
          onChange={setField('email')}
          onBlur={checkEmail}
          error={errors.email}
        />
        <PasswordInput
          label="Password"
          autoComplete="current-password"
          autoFocus={Boolean(remembered)}
          value={form.password}
          onChange={setField('password')}
          error={errors.password}
        />

        <div className="flex items-center justify-between gap-3">
          <label className="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} className="h-4 w-4 accent-brand-600" />
            Remember my email on this device
          </label>
          <Link to="/forgot-password" className="shrink-0 text-sm text-brand-700 hover:underline">Forgot password?</Link>
        </div>

        <Button type="submit" loading={busy} disabled={locked} className="w-full">
          {locked ? `Try again in ${cooldown.remaining}s` : busy ? 'Signing in...' : 'Sign in'}
        </Button>
      </form>
    </AuthLayout>
  )
}