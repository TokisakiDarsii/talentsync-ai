import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import ErrorBoundary from './ErrorBoundary'

function Boom({ explode }) {
  if (explode) throw new Error('boom')
  return <p>All good</p>
}

beforeEach(() => { vi.spyOn(console, 'error').mockImplementation(() => {}) })
afterEach(() => { vi.restoreAllMocks() })

it('shows a friendly message instead of a blank page', () => {
  render(<ErrorBoundary resetKey="a"><Boom explode /></ErrorBoundary>)
  expect(screen.getByRole('alert')).toHaveTextContent('Something went wrong')
})

it('recovers when the route changes', () => {
  const { rerender } = render(<ErrorBoundary resetKey="a"><Boom explode /></ErrorBoundary>)
  rerender(<ErrorBoundary resetKey="b"><Boom explode={false} /></ErrorBoundary>)
  expect(screen.getByText('All good')).toBeInTheDocument()
})

it('lets the user try again', async () => {
  let explode = true
  function Flaky() {
    if (explode) throw new Error('boom')
    return <p>Recovered</p>
  }
  render(<ErrorBoundary resetKey="a"><Flaky /></ErrorBoundary>)
  explode = false
  await userEvent.click(screen.getByRole('button', { name: 'Try again' }))
  expect(screen.getByText('Recovered')).toBeInTheDocument()
})