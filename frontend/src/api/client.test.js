import { normalizeError } from './client'

describe('normalizeError', () => {
  it('maps validation errors', () => {
    const err = normalizeError({
      response: { status: 422, data: { message: 'Invalid', errors: { email: ['Required'] } } },
    })
    expect(err).toEqual({ status: 422, message: 'Invalid', errors: { email: ['Required'] } })
  })

  it('handles network failures', () => {
    const err = normalizeError({})
    expect(err.status).toBe(0)
    expect(err.message).toMatch(/cannot reach/i)
  })
})