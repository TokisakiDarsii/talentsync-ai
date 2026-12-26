import { useState } from 'react'
import { createRecruiter } from '../../api/recruiters'
import Button from '../../components/ui/Button'
import Card from '../../components/ui/Card'
import Input from '../../components/ui/Input'
import { useToast } from '../../components/ui/Toast'

const EMPTY_FORM = {
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  company: '',
  job_title: '',
}

const firstErrors = (errors = {}) =>
  Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0]]))

function validate(values) {
  const errors = {}

  if (!values.name.trim()) errors.name = 'Full name is required.'
  if (!values.email.trim()) errors.email = 'Email is required.'
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) errors.email = 'Enter a valid email address.'

  if (!values.password) errors.password = 'Password is required.'
  else if (values.password.length < 8) errors.password = 'Password must be at least 8 characters.'
  else if (values.password.length > 64) errors.password = 'Password must not exceed 64 characters.'

  if (values.password_confirmation !== values.password) {
    errors.password_confirmation = 'Passwords do not match.'
  }

  if (values.company.length > 100) errors.company = 'Company must not exceed 100 characters.'
  if (values.job_title.length > 100) errors.job_title = 'Job title must not exceed 100 characters.'

  return errors
}

export default function Recruiters() {
  const toast = useToast()
  const [values, setValues] = useState(EMPTY_FORM)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [created, setCreated] = useState(null)

  const set = (field) => (event) => {
    setValues((current) => ({ ...current, [field]: event.target.value }))
    setErrors((current) => ({ ...current, [field]: undefined }))
  }

  const submit = async (event) => {
    event.preventDefault()

    const found = validate(values)
    setErrors(found)
    setCreated(null)

    if (Object.keys(found).length) return

    setBusy(true)

    try {
      const recruiter = await createRecruiter({
        name: values.name.trim(),
        email: values.email.trim().toLowerCase(),
        password: values.password,
        password_confirmation: values.password_confirmation,
        company: values.company.trim() || null,
        job_title: values.job_title.trim() || null,
      })

      setCreated(recruiter)
      setValues(EMPTY_FORM)
      setErrors({})
      toast.success('Recruiter account created successfully.')
    } catch (error) {
      const mapped = firstErrors(error.errors)
      setErrors(mapped)

      if (!Object.keys(mapped).length) {
        toast.error(error.message || 'Unable to create recruiter account.')
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <div>
        <h1 className="text-2xl font-semibold text-slate-900">Manage Recruiters</h1>
        <p className="mt-1 text-sm text-slate-500">
          Create and manage access for your recruitment team.
        </p>
      </div>

      {created && (
        <div role="status" className="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800">
          <p className="font-semibold">Recruiter account created.</p>
          <p className="mt-1">{created.name} ({created.email}) can now sign in after verifying their email.</p>
          <p className="mt-1 text-xs">A verification email has been requested. The password is not displayed again.</p>
        </div>
      )}

      <Card title="Create recruiter account">
        <form onSubmit={submit} noValidate className="space-y-4">
          <Input
            label="Full name"
            autoComplete="name"
            value={values.name}
            onChange={set('name')}
            error={errors.name}
            maxLength={100}
            required
          />

          <Input
            label="Email address"
            type="email"
            autoComplete="email"
            value={values.email}
            onChange={set('email')}
            error={errors.email}
            maxLength={255}
            required
          />

          <div className="grid gap-4 sm:grid-cols-2">
            <Input
              label="Password"
              type="password"
              autoComplete="new-password"
              value={values.password}
              onChange={set('password')}
              error={errors.password}
              hint="At least 8 characters."
              maxLength={64}
              required
            />
            <Input
              label="Confirm password"
              type="password"
              autoComplete="new-password"
              value={values.password_confirmation}
              onChange={set('password_confirmation')}
              error={errors.password_confirmation}
              maxLength={64}
              required
            />
          </div>

          <div className="border-t border-slate-200 pt-4">
            <h3 className="mb-3 text-sm font-semibold text-slate-800">Recruiter details (optional)</h3>
            <div className="grid gap-4 sm:grid-cols-2">
              <Input
                label="Company"
                value={values.company}
                onChange={set('company')}
                error={errors.company}
                maxLength={100}
              />
              <Input
                label="Job title"
                value={values.job_title}
                onChange={set('job_title')}
                error={errors.job_title}
                maxLength={100}
              />
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-3 pt-2">
            <Button type="submit" loading={busy}>
              Create recruiter
            </Button>
            <Button
              type="button"
              variant="secondary"
              disabled={busy}
              onClick={() => {
                setValues(EMPTY_FORM)
                setErrors({})
                setCreated(null)
              }}
            >
              Clear form
            </Button>
          </div>
        </form>
      </Card>

      <Card title="Access and security">
        <ul className="list-disc space-y-2 pl-5 text-sm text-slate-600">
          <li>Only an Administrator can create recruiter accounts.</li>
          <li>Recruiters cannot create other recruiter or administrator accounts.</li>
          <li>New recruiters must verify their email address.</li>
          <li>Passwords are never displayed after account creation.</li>
        </ul>
      </Card>
    </div>
  )
}