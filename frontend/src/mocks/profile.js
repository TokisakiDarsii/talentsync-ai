import { http, HttpResponse } from 'msw'
import { accounts } from './accountStore'

// Dev-only mock of the profile API. Follows docs/api-contract.md. Removed in phase I1.
const KEY = 'mock_session_email'
const PHONE = /^[0-9+()\-\s]{7,20}$/
const FIELDS = {
  applicant: ['phone', 'location', 'headline'],
  recruiter: ['phone', 'location', 'company', 'job_title'],
  admin: ['phone', 'location'],
}
const MAX = { name: 100, location: 100, headline: 120, company: 100, job_title: 100 }

const profiles = {
  'recruiter@example.com': { phone: '', location: 'Manila', company: 'Northwind Staffing', job_title: 'HR Recruiter' },
}

const unauthenticated = () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
const invalid = (errors) => HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })

function account() {
  const email = sessionStorage.getItem(KEY)
  return email ? accounts[email] : null
}

const stored = (email) => {
  if (!profiles[email]) profiles[email] = {}
  return profiles[email]
}

const presentProfile = (acc) => {
  const saved = stored(acc.email)
  return Object.fromEntries(FIELDS[acc.role].map((k) => [k, saved[k] ?? '']))
}

export const profileHandlers = [
  http.get('/api/profile', () => {
    const acc = account()
    if (!acc) return unauthenticated()
    return HttpResponse.json({
      data: { user: { id: acc.id, name: acc.name, email: acc.email, role: acc.role }, profile: presentProfile(acc) },
    })
  }),

  http.put('/api/profile', async ({ request }) => {
    const acc = account()
    if (!acc) return unauthenticated()
    const body = await request.json()

    const errors = {}
    if (!body.name?.trim()) errors.name = ['The name field is required.']
    else if (body.name.trim().length > MAX.name) errors.name = [`The name may not be greater than ${MAX.name} characters.`]
    if (body.phone && !PHONE.test(body.phone.trim())) errors.phone = ['Enter a valid phone number.']
    for (const key of FIELDS[acc.role]) {
      if (MAX[key] && (body[key] ?? '').length > MAX[key]) errors[key] = [`The ${key.replace('_', ' ')} may not be greater than ${MAX[key]} characters.`]
    }
    if (Object.keys(errors).length) return invalid(errors)

    acc.name = body.name.trim()
    const saved = stored(acc.email)
    FIELDS[acc.role].forEach((k) => { saved[k] = (body[k] ?? '').trim() })
    return HttpResponse.json({
      data: { user: { id: acc.id, name: acc.name, email: acc.email, role: acc.role }, profile: presentProfile(acc) },
    })
  }),

  http.put('/api/profile/password', async ({ request }) => {
    const acc = account()
    if (!acc) return unauthenticated()
    const { current_password, password, password_confirmation } = await request.json()
    if (current_password !== acc.password) return invalid({ current_password: ['The current password is incorrect.'] })
    if (!password || password.length < 8) return invalid({ password: ['The password must be at least 8 characters.'] })
    if (password === current_password) return invalid({ password: ['Choose a password that is different from your current one.'] })
    if (password !== password_confirmation) return invalid({ password_confirmation: ['The password confirmation does not match.'] })
    acc.password = password
    return HttpResponse.json({ data: { changed: true } })
  }),
]