import { useEffect, useState } from 'react'
import { changePassword, getProfile, updateProfile } from '../api/profile'
import Button from '../components/ui/Button'
import Card from '../components/ui/Card'
import Input from '../components/ui/Input'
import Spinner from '../components/ui/Spinner'
import { useToast } from '../components/ui/Toast'
import { useAuth } from '../context/AuthContext'
import { roleLabels } from '../layouts/navigation'
import { validatePassword, validateProfile } from '../utils/profile'

const ROLE_FIELDS = {
  applicant: [{ key: 'headline', label: 'Professional headline', hint: 'For example "Junior web developer".' }],
  recruiter: [{ key: 'company', label: 'Company' }, { key: 'job_title', label: 'Job title' }],
  admin: [],
}

const firstErrors = (errors = {}) => Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]]))

function DetailsForm({ initial, role, onSaved }) {
  const toast = useToast()
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (field) => (e) => setValues((v) => ({ ...v, [field]: e.target.value }))

  const submit = async (e) => {
    e.preventDefault()
    const found = validateProfile(values)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      await updateProfile(values)
      toast.success('Profile saved.')
      await onSaved()
    } catch (err) {
      const mapped = firstErrors(err.errors)
      setErrors(mapped)
      if (!Object.keys(mapped).length) toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <Input label="Full name" autoComplete="name" value={values.name} onChange={set('name')} error={errors.name} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Input label="Phone" autoComplete="tel" value={values.phone} onChange={set('phone')} error={errors.phone} />
        <Input label="Location" value={values.location} onChange={set('location')} error={errors.location} />
      </div>
      {ROLE_FIELDS[role].map((f) => (
        <Input key={f.key} label={f.label} hint={f.hint} value={values[f.key] ?? ''} onChange={set(f.key)} error={errors[f.key]} />
      ))}
      <Button type="submit" loading={busy}>Save changes</Button>
    </form>
  )
}

function PasswordForm() {
  const toast = useToast()
  const empty = { current_password: '', password: '', password_confirmation: '' }
  const [values, setValues] = useState(empty)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (field) => (e) => setValues((v) => ({ ...v, [field]: e.target.value }))

  const submit = async (e) => {
    e.preventDefault()
    const found = validatePassword(values)
    setErrors(found)
    if (Object.keys(found).length) return
    setBusy(true)
    try {
      await changePassword(values)
      toast.success('Password changed.')
      setValues(empty)
    } catch (err) {
      const mapped = firstErrors(err.errors)
      setErrors(mapped)
      if (!Object.keys(mapped).length) toast.error(err.message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <Input label="Current password" type="password" autoComplete="current-password" value={values.current_password}
        onChange={set('current_password')} error={errors.current_password} />
      <Input label="New password" type="password" autoComplete="new-password" value={values.password}
        onChange={set('password')} error={errors.password} hint="At least 8 characters." />
      <Input label="Confirm new password" type="password" autoComplete="new-password" value={values.password_confirmation}
        onChange={set('password_confirmation')} error={errors.password_confirmation} />
      <Button type="submit" loading={busy}>Change password</Button>
    </form>
  )
}

export default function Profile() {
  const { user, refresh } = useAuth()
  const [state, setState] = useState({ loading: true, error: null, data: null })
  const [version, setVersion] = useState(0)

  useEffect(() => {
    let off = false
    getProfile()
      .then((data) => { if (!off) setState({ loading: false, error: null, data }) })
      .catch((err) => { if (!off) setState({ loading: false, error: err.message, data: null }) })
    return () => { off = true }
  }, [version])

  const saved = async () => {
    await refresh()
    setVersion((n) => n + 1)
  }

  if (state.loading) return <div className="grid place-items-center p-12"><Spinner label="Loading profile" /></div>
  if (state.error) return <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{state.error}</p>

  const { profile } = state.data
  const initial = { name: user.name, phone: '', location: '', headline: '', company: '', job_title: '', ...profile }

  return (
    <div className="mx-auto max-w-2xl space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-slate-900">Your profile</h1>
        <p className="mt-1 text-sm text-slate-500">{user.email} | {roleLabels[user.role]}</p>
      </div>
      <Card title="Personal details">
        <DetailsForm key={version} initial={initial} role={user.role} onSaved={saved} />
      </Card>
      <Card title="Change password">
        <PasswordForm />
      </Card>
    </div>
  )
}