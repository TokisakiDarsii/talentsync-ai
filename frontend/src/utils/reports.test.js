import { MONTH_OPTIONS, REPORTS, formatCell, lastMonths, percent } from './reports'

describe('lastMonths', () => {
  it('ends with the current month, oldest first', () => {
    expect(lastMonths(3, new Date(2026, 11, 15))).toEqual(['2026-10', '2026-11', '2026-12'])
  })

  it('crosses year boundaries', () => {
    expect(lastMonths(3, new Date(2026, 0, 10))).toEqual(['2025-11', '2025-12', '2026-01'])
  })

  it('supports every period offered in the UI', () => {
    MONTH_OPTIONS.forEach((n) => expect(lastMonths(n)).toHaveLength(n))
  })
})

describe('percent', () => {
  it('rounds to one decimal place', () => {
    expect(percent(1, 3)).toBe(33.3)
    expect(percent(4, 7)).toBe(57.1)
  })

  it('returns null instead of dividing by zero', () => {
    expect(percent(1, 0)).toBeNull()
  })
})

describe('formatCell', () => {
  it('formats by column type', () => {
    expect(formatCell(42.5, 'percent')).toBe('42.5%')
    expect(formatCell(7, 'days')).toBe('7 days')
    expect(formatCell(5, 'number')).toBe('5')
    expect(formatCell('Hello', 'text')).toBe('Hello')
  })

  it('shows a dash for missing values but keeps zero', () => {
    expect(formatCell(null, 'percent')).toBe('-')
    expect(formatCell('', 'text')).toBe('-')
    expect(formatCell(0, 'number')).toBe('0')
  })
})

describe('REPORTS', () => {
  it('has the six reports from the spec with unique types', () => {
    expect(REPORTS).toHaveLength(6)
    expect(new Set(REPORTS.map((r) => r.type)).size).toBe(6)
  })
})