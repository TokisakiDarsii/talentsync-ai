import axios from 'axios'

export const api = axios.create({
  baseURL: 'http://localhost:8000/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

export const ensureCsrfCookie = () =>
  axios.get('http://localhost:8000/sanctum/csrf-cookie', { withCredentials: true })

export function normalizeError(error) {
  const res = error.response
  if (!res) {
    return { status: 0, message: 'Cannot reach the server. Check your connection.', errors: {} }
  }
  return {
    status: res.status,
    message: res.data?.message || 'Something went wrong. Please try again.',
    errors: res.data?.errors || {},
    retryAfter: Number(res.headers?.['retry-after'] ?? res.data?.retry_after) || undefined,
  }
}

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const original = error.config
    // CSRF token expired: refresh the cookie and retry once.
    if (error.response?.status === 419 && original && !original._retried) {
      original._retried = true
      await ensureCsrfCookie()
      return api(original)
    }
    if (error.response?.status === 401 && !original?.skipAuthExpired) {
      window.dispatchEvent(new CustomEvent('auth:expired'))
    }
    return Promise.reject(normalizeError(error))
  },
)