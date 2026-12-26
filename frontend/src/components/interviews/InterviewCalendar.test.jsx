import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import InterviewCalendar from './InterviewCalendar'

const interview = { id: 1, start: '2026-12-15T10:00', end: '2026-12-15T11:00', status: 'scheduled', job: { title: 'Developer' } }

function setup(props = {}) {
  const onSelect = vi.fn()
  const onMonthChange = vi.fn()
  render(
    <InterviewCalendar
      year={2026}
      month={11}
      interviews={[interview]}
      selected="2026-12-01"
      onSelect={onSelect}
      onMonthChange={onMonthChange}
      labelOf={() => 'Maria Santos'}
      {...props}
    />,
  )
  return { onSelect, onMonthChange }
}

it('shows interviews on their day and reports day clicks', async () => {
  const { onSelect } = setup()
  expect(screen.getByTestId('day-2026-12-15')).toHaveTextContent('Maria Santos')
  await userEvent.click(screen.getByTestId('day-2026-12-15'))
  expect(onSelect).toHaveBeenCalledWith('2026-12-15')
})

it('moves to the next month', async () => {
  const { onMonthChange } = setup()
  await userEvent.click(screen.getByRole('button', { name: 'Next month' }))
  expect(onMonthChange).toHaveBeenCalledWith({ year: 2027, month: 0 })
})