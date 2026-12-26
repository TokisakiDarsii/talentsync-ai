import { act, fireEvent, render, screen } from '@testing-library/react'
import { vi } from 'vitest'
import { ToastProvider, useToast } from './Toast'

function Trigger() {
  const toast = useToast()
  return <button onClick={() => toast.success('Saved!')}>go</button>
}

const show = () => {
  render(<ToastProvider><Trigger /></ToastProvider>)
  fireEvent.click(screen.getByText('go'))
  return screen.getByText('Saved!').closest('[role="status"]')
}

beforeEach(() => { vi.useFakeTimers() })
afterEach(() => { vi.useRealTimers() })

it('disappears by itself after a few seconds', () => {
  show()
  act(() => { vi.advanceTimersByTime(5000) })
  expect(screen.queryByText('Saved!')).not.toBeInTheDocument()
})

it('stays while the pointer is on it and leaves after it moves away', () => {
  const item = show()
  fireEvent.mouseEnter(item)
  act(() => { vi.advanceTimersByTime(20000) })
  expect(screen.getByText('Saved!')).toBeInTheDocument()

  fireEvent.mouseLeave(item)
  act(() => { vi.advanceTimersByTime(5000) })
  expect(screen.queryByText('Saved!')).not.toBeInTheDocument()
})

it('can be dismissed by hand', () => {
  show()
  fireEvent.click(screen.getByRole('button', { name: 'Dismiss notification' }))
  expect(screen.queryByText('Saved!')).not.toBeInTheDocument()
})