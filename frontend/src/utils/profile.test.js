import { validatePassword, validateProfile } from './profile'

describe('validateProfile', () => {
  it('requires a name', () => {
    expect(validateProfile({ name: '  ' }).name).toBeDefined()
  })

  it('checks the phone format only when a phone is given', () => {
    expect(validateProfile({ name: 'Alex', phone: '' })).toEqual({})
    expect(validateProfile({ name: 'Alex', phone: '+63 912 345 6789' })).toEqual({})
    expect(validateProfile({ name: 'Alex', phone: 'abc' }).phone).toBeDefined()
  })

  it('limits long text fields', () => {
    expect(validateProfile({ name: 'Alex', headline: 'x'.repeat(121) }).headline).toBeDefined()
  })
})

describe('validatePassword', () => {
  const ok = { current_password: 'password', password: 'newpassword1', password_confirmation: 'newpassword1' }

  it('accepts a valid change', () => {
    expect(validatePassword(ok)).toEqual({})
  })

  it('rejects short, unchanged and mismatched passwords', () => {
    expect(validatePassword({ ...ok, password: 'short', password_confirmation: 'short' }).password).toBeDefined()
    expect(validatePassword({ ...ok, password: 'password', password_confirmation: 'password' }).password).toMatch(/different/)
    expect(validatePassword({ ...ok, password_confirmation: 'nope' }).password_confirmation).toBeDefined()
  })

  it('requires the current password', () => {
    expect(validatePassword({ ...ok, current_password: '' }).current_password).toBeDefined()
  })
})