import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import HeroHighlights from './HeroHighlights'

it('shows the first highlight and switches when another is chosen', async () => {
  render(<HeroHighlights />)
  expect(screen.getByText('AI is advisory, never the decision-maker')).toBeInTheDocument()

  await userEvent.click(screen.getByRole('button', { name: /Show highlight 2/ }))
  expect(screen.getByText('Blind review when you need it')).toBeInTheDocument()
  expect(screen.queryByText('AI is advisory, never the decision-maker')).not.toBeInTheDocument()
})