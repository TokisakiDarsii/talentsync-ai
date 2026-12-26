import { useState } from 'react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { Info, UserPlus } from 'lucide-react'
import PasswordInput from '../../components/auth/PasswordInput'
import PasswordStrength from '../../components/auth/PasswordStrength'
import Button from '../../components/ui/Button'
import Input from '../../components/ui/Input'
import { useAuth } from '../../context/AuthContext'
import AuthLayout from '../../layouts/AuthLayout'
import { isEmail } from '../../utils/auth'

function validate(v) {
  const e = {}
  if (!v.name.trim()) e.name = 'Enter your full name.'
  if (!v.email.trim()) e.email = 'Enter your email.'
  else if (!isEmail(v.email)) e.email = 'Enter a valid email address.'
  if (v.password.length < 8) e.password = 'Use at least 8 characters.'
  if (v.password_confirmation !== v.password) e.password_confirmation = 'The passwords do not match.'
  return e
}

export default function Register() {
  const { user, register } = useAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({ name: '', email: '', password: '', password_confirmation: '' })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState(null)
  const [busy, setBusy] = useState(false)

  if (user) return <Navigate to={`/${user.role}`} replace />

  const set = (field) => (e) => {
    setForm((f) => ({ ...f, [field]: e.target.value }))
    setErrors((prev) => ({ ...prev, [field]: undefined }))
  }

  const checkEmail = () => {
    if (form.email && !isEmail(form.email)) setErrors((prev) => ({ ...prev, email: 'Enter a valid email address.' }))
  }

  const submit = async (e) => {
    e.preventDefault()
    setMessage(null)
    const found = validate(form)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      const u = await register({ ...form, name: form.name.trim(), email: form.email.trim() })
      navigate(`/${u.role}`, { replace: true })
    } catch (err) {
      const fieldErrors = Object.fromEntries(Object.entries(err.errors || {}).map(([k, v]) => [k, v[0]]))
      setErrors(fieldErrors)
      if (!Object.keys(fieldErrors).length) setMessage(err.message)
    } finally {
      setBusy(false)
    }
  }

  const matches = form.password_confirmation.length > 0 && form.password_confirmation === form.password

  return (
    <AuthLayout
      icon={UserPlus}
      title="Create your account"
      subtitle="Register as an applicant to browse jobs and apply."
      footer={<>Already registered? <Link to="/login" className="font-medium text-brand-700 hover:underline">Sign in</Link></>}
    >
      <form onSubmit={submit} noValidate className="space-y-4">
        {message && <p role="alert" className="rounded-lg bg-red-50 p-2.5 text-sm text-red-700">{message}</p>}
        <Input label="Full name" autoComplete="name" autoFocus value={form.name} onChange={set('name')} error={errors.name} />
        <Input label="Email" type="email" autoComplete="email" value={form.email} onChange={set('email')} onBlur={checkEmail} error={errors.email} />
        <div>
          <PasswordInput label="Password" autoComplete="new-password" value={form.password} onChange={set('password')} error={errors.password} />
          <PasswordStrength password={form.password} />
        </div>
        <PasswordInput
          label="Confirm password"
          autoComplete="new-password"
          value={form.password_confirmation}
          onChange={set('password_confirmation')}
          error={errors.password_confirmation}
          hint={matches ? 'Passwords match.' : undefined}
        />
        <Button type="submit" loading={busy} className="w-full">{busy ? 'Creating account...' : 'Create account'}</Button>
      </form>
      <p className="mt-4 flex items-start gap-2 text-xs text-slate-500">
        <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
        Recruiter and administrator accounts are created by an administrator.
      </p>
    </AuthLayout>
  )
}