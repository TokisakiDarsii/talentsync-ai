import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import JobForm from './JobForm'

it('shows validation errors and does not submit an empty form', async () => {
  const onSubmit = vi.fn()
  render(<JobForm categories={[{ id: 1, name: 'Engineering' }]} onSubmit={onSubmit} onCancel={() => {}} />)
  await userEvent.click(screen.getByRole('button', { name: 'Save job' }))
  expect(await screen.findByText('Job title is required.')).toBeInTheDocument()
  expect(screen.getByText('Add at least one required skill.')).toBeInTheDocument()
  expect(onSubmit).not.toHaveBeenCalled()
})