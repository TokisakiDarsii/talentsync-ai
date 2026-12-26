import { http, HttpResponse } from 'msw'
import { loginGuardHandlers } from './loginGuard'
import { accounts, nextAccountId } from './accountStore'
import { aiInterviewHandlers } from './aiInterviews'
import { applicationHandlers } from './applications'
import { interviewHandlers } from './interviews'
import { dashboardHandlers } from './dashboard'
import { notificationHandlers } from './notifications'
import { matchingHandlers } from './matching'
import { profileHandlers } from './profile'
import { jobHandlers } from './jobs'
import { resumeHandlers } from './resumes'

const KEY = 'mock_session_email'

const publicUser = ({ id, name, email, role }) => ({ id, name, email, role })
const invalid = (errors) =>
  HttpResponse.json({ message: 'The given data was invalid.', errors }, { status: 422 })

function passwordErrors(password, confirmation) {
  if (!password || password.length < 8) return { password: ['The password must be at least 8 characters.'] }
  if (password !== confirmation) return { password: ['The password confirmation does not match.'] }
  return null
}

export const handlers = [
  ...loginGuardHandlers,
  ...aiInterviewHandlers,
  ...applicationHandlers,
  ...resumeHandlers,
  ...interviewHandlers,
  ...dashboardHandlers,
  ...notificationHandlers,
  ...matchingHandlers,
  ...profileHandlers,
  ...jobHandlers,

  http.get('/sanctum/csrf-cookie', () => new HttpResponse(null, { status: 204 })),

  http.post('/api/login', async ({ request }) => {
    const { email, password } = await request.json()
    const user = accounts[email]
    if (!user || user.password !== password) {
      return HttpResponse.json(
        { message: 'The provided credentials are incorrect.', errors: { email: ['These credentials do not match our records.'] } },
        { status: 422 },
      )
    }
    sessionStorage.setItem(KEY, email)
    return HttpResponse.json({ data: publicUser(user) })
  }),

  http.post('/api/register', async ({ request }) => {
    const { name, email, password, password_confirmation } = await request.json()
    const errors = {}
    if (!name?.trim()) errors.name = ['The name field is required.']
    if (!email?.includes('@')) errors.email = ['Enter a valid email address.']
    else if (accounts[email]) errors.email = ['The email has already been taken.']
    Object.assign(errors, passwordErrors(password, password_confirmation))
    if (Object.keys(errors).length) return invalid(errors)

    const user = { id: nextAccountId(), name: name.trim(), email, role: 'applicant', password }
    accounts[email] = user
    sessionStorage.setItem(KEY, email)
    return HttpResponse.json({ data: publicUser(user) }, { status: 201 })
  }),

  http.post('/api/forgot-password', async () =>
    HttpResponse.json({ message: 'If that email is registered, a reset link has been sent.' }),
  ),

  http.post('/api/reset-password', async ({ request }) => {
    const { token, email, password, password_confirmation } = await request.json()
    if (token === 'expired') {
      return invalid({ email: ['This password reset link is invalid or has expired.'] })
    }
    const errors = passwordErrors(password, password_confirmation)
    if (errors) return invalid(errors)
    if (accounts[email]) accounts[email].password = password
    return HttpResponse.json({ message: 'Your password has been reset.' })
  }),

  http.get('/api/user', () => {
    const user = accounts[sessionStorage.getItem(KEY)]
    return user
      ? HttpResponse.json({ data: publicUser(user) })
      : HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })
  }),

  http.post('/api/logout', () => {
    sessionStorage.removeItem(KEY)
    return new HttpResponse(null, { status: 204 })
  }),
]