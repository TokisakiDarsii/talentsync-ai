import { useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { ShieldCheck } from 'lucide-react'
import { api, ensureCsrfCookie } from '../../api/client'
import PasswordInput from '../../components/auth/PasswordInput'
import PasswordStrength from '../../components/auth/PasswordStrength'
import Button from '../../components/ui/Button'
import { useToast } from '../../components/ui/Toast'
import AuthLayout from '../../layouts/AuthLayout'

export default function ResetPassword() {
  const { token } = useParams()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const toast = useToast()
  const [form, setForm] = useState({ password: '', password_confirmation: '' })
  const [errors, setErrors] = useState({})
  const [linkError, setLinkError] = useState(null)
  const [message, setMessage] = useState(null)
  const [busy, setBusy] = useState(false)

  const set = (field) => (e) => {
    setForm((f) => ({ ...f, [field]: e.target.value }))
    setErrors((prev) => ({ ...prev, [field]: undefined }))
  }

  const submit = async (e) => {
    e.preventDefault()
    setMessage(null)
    const found = {}
    if (form.password.length < 8) found.password = 'Use at least 8 characters.'
    if (form.password_confirmation !== form.password) found.password_confirmation = 'The passwords do not match.'
    setErrors(found)
    if (Object.keys(found).length) return

    setBusy(true)
    try {
      await ensureCsrfCookie()
      await api.post('/reset-password', { token, email: params.get('email') || '', ...form })
      toast.success('Password reset. You can now sign in.')
      navigate('/login', { replace: true })
    } catch (err) {
      const fieldErrors = Object.fromEntries(Object.entries(err.errors || {}).map(([k, v]) => [k, v[0]]))
      if (fieldErrors.email) {
        setLinkError(fieldErrors.email)
      } else {
        setErrors(fieldErrors)
        if (!Object.keys(fieldErrors).length) setMessage(err.message)
      }
    } finally {
      setBusy(false)
    }
  }

  const backToSignIn = <Link to="/login" className="font-medium text-brand-700 hover:underline">Back to sign in</Link>

  if (linkError) {
    return (
      <AuthLayout icon={ShieldCheck} title="This link no longer works" footer={backToSignIn}>
        <div role="alert" className="space-y-4 text-sm text-slate-700">
          <p>{linkError}</p>
          <Link to="/forgot-password" className="inline-flex rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-500">
            Request a new link
          </Link>
        </div>
      </AuthLayout>
    )
  }

  return (
    <AuthLayout icon={ShieldCheck} title="Choose a new password" subtitle="Pick something you do not use anywhere else." footer={backToSignIn}>
      <form onSubmit={submit} noValidate className="space-y-4">
        {message && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{message}</p>}
        <div>
          <PasswordInput label="New password" autoComplete="new-password" autoFocus value={form.password} onChange={set('password')} error={errors.password} />
          <PasswordStrength password={form.password} />
        </div>
        <PasswordInput
          label="Confirm new password"
          autoComplete="new-password"
          value={form.password_confirmation}
          onChange={set('password_confirmation')}
          error={errors.password_confirmation}
        />
        <Button type="submit" loading={busy} className="w-full">Reset password</Button>
      </form>
    </AuthLayout>
  )
}