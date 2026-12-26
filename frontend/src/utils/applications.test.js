import { STATUS_META, statusLabel } from './applications'

it('defines the ten statuses from the spec', () => {
  expect(Object.keys(STATUS_META)).toHaveLength(10)
})

it('labels a status for display', () => {
  expect(statusLabel('under_review')).toBe('Under review')
})