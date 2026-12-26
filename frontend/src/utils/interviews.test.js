import { overlaps, validateInterview } from './interviews'

describe('overlaps', () => {
  it('detects partial overlap', () => {
    expect(overlaps('2030-01-01T10:00', '2030-01-01T11:00', '2030-01-01T10:30', '2030-01-01T11:30')).toBe(true)
  })

  it('allows back-to-back interviews', () => {
    expect(overlaps('2030-01-01T10:00', '2030-01-01T11:00', '2030-01-01T11:00', '2030-01-01T12:00')).toBe(false)
  })
})

describe('validateInterview', () => {
  const valid = { application_id: '1', date: '2999-12-31', start_time: '10:00', end_time: '11:00', type: 'video', instructions: '' }

  it('accepts a valid interview', () => {
    expect(validateInterview(valid, { requireApplication: true })).toEqual({})
  })

  it('rejects a start in the past', () => {
    expect(validateInterview({ ...valid, date: '2000-01-01' }).date).toMatch(/future/i)
  })

  it('rejects an end before the start', () => {
    expect(validateInterview({ ...valid, end_time: '09:00' }).end_time).toMatch(/after the start/i)
  })

  it('requires an applicant when creating', () => {
    expect(validateInterview({ ...valid, application_id: '' }, { requireApplication: true }).application_id).toBeDefined()
  })
})