import { isActive, validateAnswer, validateGenerate } from './aiInterview'

describe('validateAnswer', () => {
  it('rejects empty and whitespace-only answers', () => {
    expect(validateAnswer('')).toBeTruthy()
    expect(validateAnswer('   ')).toBeTruthy()
  })

  it('rejects answers over the limit', () => {
    expect(validateAnswer('a'.repeat(2001))).toMatch(/2000/)
  })

  it('accepts a normal answer', () => {
    expect(validateAnswer('I led the testing for our release.')).toBeNull()
  })
})

describe('validateGenerate', () => {
  it('accepts a normal mix', () => {
    expect(validateGenerate({ technical_count: 3, behavioral_count: 2 })).toEqual({})
  })

  it('requires at least one question', () => {
    expect(validateGenerate({ technical_count: 0, behavioral_count: 0 }).total).toBeDefined()
  })

  it('caps the total at 8', () => {
    expect(validateGenerate({ technical_count: 6, behavioral_count: 6 }).total).toBeDefined()
  })

  it('rejects out-of-range counts', () => {
    expect(validateGenerate({ technical_count: 7, behavioral_count: 1 }).technical_count).toBeDefined()
  })
})

describe('isActive', () => {
  it('keeps polling while work is running', () => {
    expect(isActive({ status: 'generating', evaluation_status: 'none' })).toBe(true)
    expect(isActive({ status: 'submitted', evaluation_status: 'processing' })).toBe(true)
  })

  it('stops when finished', () => {
    expect(isActive({ status: 'submitted', evaluation_status: 'completed' })).toBe(false)
    expect(isActive({ status: 'ready', evaluation_status: 'none' })).toBe(false)
  })
})