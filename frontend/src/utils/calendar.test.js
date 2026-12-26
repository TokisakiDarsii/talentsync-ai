import { addMonths, gridRange, monthGrid } from './calendar'

describe('monthGrid', () => {
  it('builds whole weeks from Sunday to Saturday', () => {
    const weeks = monthGrid(2026, 11)
    weeks.forEach((w) => expect(w).toHaveLength(7))
    expect(new Date(`${weeks[0][0].key}T00:00:00`).getDay()).toBe(0)
    expect(new Date(`${weeks[weeks.length - 1][6].key}T00:00:00`).getDay()).toBe(6)
  })

  it('contains each day of the month exactly once', () => {
    const inMonth = monthGrid(2026, 1).flat().filter((c) => c.inMonth)
    expect(inMonth).toHaveLength(28)
  })
})

describe('gridRange', () => {
  it('covers the whole month', () => {
    const { from, to } = gridRange(2026, 11)
    expect(from <= '2026-12-01').toBe(true)
    expect(to >= '2026-12-31').toBe(true)
  })
})

describe('addMonths', () => {
  it('rolls over year boundaries', () => {
    expect(addMonths(2026, 11, 1)).toEqual({ year: 2027, month: 0 })
    expect(addMonths(2026, 0, -1)).toEqual({ year: 2025, month: 11 })
  })
})