import { http, HttpResponse } from 'msw'
import { accounts } from './accountStore'

// Dev-only stand-in for the backend's login rate limiter. Removed in phase I1.
// After 5 wrong passwords for the same email the next attempts get 429 with Retry-After, like Laravel's throttle.
const MAX_ATTEMPTS = 5
const LOCK_SECONDS = 30
const failures = new Map()

const tooMany = (seconds) =>
  HttpResponse.json(
    { message: `Too many sign-in attempts. Try again in ${seconds} seconds.`, retry_after: seconds },
    { status: 429, headers: { 'Retry-After': String(seconds) } },
  )

export const loginGuardHandlers = [
  http.post('/api/login', async ({ request }) => {
    let body
    try {
      body = await request.clone().json()
    } catch {
      return undefined
    }
    const key = String(body.email ?? '').toLowerCase()
    const entry = failures.get(key) ?? { count: 0, until: 0 }
    const now = Date.now()

    if (entry.until > now) return tooMany(Math.ceil((entry.until - now) / 1000))

    const account = accounts[body.email]
    if (account && account.password === body.password) {
      failures.delete(key)
      return undefined // let the normal login handler sign the user in
    }

    entry.count += 1
    if (entry.count >= MAX_ATTEMPTS) {
      entry.count = 0
      entry.until = now + LOCK_SECONDS * 1000
      failures.set(key, entry)
      return tooMany(LOCK_SECONDS)
    }
    failures.set(key, entry)
    return undefined // the normal handler answers with the usual 422
  }),
]