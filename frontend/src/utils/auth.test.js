import { isEmail, passwordStrength } from './auth'

describe('isEmail', () => {
  it('accepts normal addresses and rejects obvious mistakes', () => {
    expect(isEmail('alex@example.com')).toBe(true)
    expect(isEmail(' alex@example.com ')).toBe(true)
    expect(isEmail('alex@')).toBe(false)
    expect(isEmail('alex example.com')).toBe(false)
    expect(isEmail('')).toBe(false)
  })
})

describe('passwordStrength', () => {
  it('rates short passwords as weak whatever they contain', () => {
    expect(passwordStrength('Ab1!').score).toBeLessThanOrEqual(1)
  })

  it('flags very common passwords', () => {
    const result = passwordStrength('Password123')
    expect(result.common).toBe(true)
    expect(result.score).toBeLessThanOrEqual(1)
  })

  it('scores by how many rules are met', () => {
    expect(passwordStrength('abcdefgh').score).toBe(1)
    expect(passwordStrength('Abcdefg1').score).toBe(3)
    expect(passwordStrength('Abcdefg1!').score).toBe(4)
  })

  it('rewards length', () => {
    expect(passwordStrength('abcdefghijkl1A').score).toBe(4)
    expect(passwordStrength('Abcdefg1!').label).toBe('Strong')
  })
})