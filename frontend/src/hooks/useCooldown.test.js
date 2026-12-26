import { act, renderHook } from '@testing-library/react'
import { vi } from 'vitest'
import useCooldown from './useCooldown'

beforeEach(() => { vi.useFakeTimers() })
afterEach(() => { vi.useRealTimers() })

it('counts down in seconds and stops at zero', () => {
  const { result } = renderHook(() => useCooldown())
  expect(result.current.remaining).toBe(0)

  act(() => { result.current.start(3) })
  expect(result.current.remaining).toBe(3)

  act(() => { vi.advanceTimersByTime(1000) })
  expect(result.current.remaining).toBe(2)

  act(() => { vi.advanceTimersByTime(5000) })
  expect(result.current.remaining).toBe(0)
})