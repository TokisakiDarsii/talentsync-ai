import { THRESHOLDS, isRunning, levelOf, validateOverride } from './matching'

describe('levelOf', () => {
  it('maps scores to levels at the thresholds', () => {
    expect(levelOf(THRESHOLDS.strong)).toBe('strong')
    expect(levelOf(THRESHOLDS.strong - 1)).toBe('partial')
    expect(levelOf(THRESHOLDS.partial)).toBe('partial')
    expect(levelOf(THRESHOLDS.partial - 1)).toBe('weak')
    expect(levelOf(0)).toBe('weak')
  })
})

describe('isRunning', () => {
  it('is true only while work is queued or running', () => {
    expect(isRunning({ status: 'processing' })).toBe(true)
    expect(isRunning({ status: 'pending' })).toBe(true)
    expect(isRunning({ status: 'completed' })).toBe(false)
    expect(isRunning(null)).toBe(false)
  })
})

describe('validateOverride', () => {
  it('requires a level and a reason', () => {
    const e = validateOverride({ level: '', reason: '  ' })
    expect(e.level).toBeDefined()
    expect(e.reason).toBeDefined()
  })

  it('accepts a complete assessment', () => {
    expect(validateOverride({ level: 'strong', reason: 'Portfolio shows the missing skill.' })).toEqual({})
  })

  it('rejects a very long reason', () => {
    expect(validateOverride({ level: 'weak', reason: 'a'.repeat(501) }).reason).toMatch(/500/)
  })
})