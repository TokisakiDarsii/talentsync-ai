import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import InterviewForm from './InterviewForm'

it('shows validation errors and does not submit an empty form', async () => {
  const onSubmit = vi.fn()
  render(
    <InterviewForm
      applications={[{ id: 1, applicant: { name: 'Maria Santos' }, job: { title: 'Developer' } }]}
      onSubmit={onSubmit}
      onCancel={() => {}}
    />,
  )
  await userEvent.click(screen.getByRole('button', { name: 'Schedule interview' }))
  expect(await screen.findByText('Choose an applicant.')).toBeInTheDocument()
  expect(screen.getByText('Pick a date.')).toBeInTheDocument()
  expect(onSubmit).not.toHaveBeenCalled()
})