import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { vi } from 'vitest'
import CommandPalette from './CommandPalette'

vi.mock('../../context/AuthContext', () => ({ useAuth: () => ({ user: { role: 'recruiter' } }) }))
vi.mock('../../api/jobs', () => ({
  listJobs: vi.fn().mockResolvedValue({ data: [{ id: 9, title: 'Backend Developer', location: 'Remote' }] }),
}))
vi.mock('../../api/applications', () => ({
  listApplications: vi.fn().mockResolvedValue({ data: [] }),
}))

const setup = (onClose = () => {}) =>
  render(
    <MemoryRouter>
      <CommandPalette open onClose={onClose} />
    </MemoryRouter>,
  )

it('lists the pages the role can open', () => {
  setup()
  expect(screen.getByText('Job postings')).toBeInTheDocument()
  expect(screen.getByText('Interviews')).toBeInTheDocument()
})

it('finds jobs as you type', async () => {
  setup()
  await userEvent.type(screen.getByRole('combobox'), 'backend')
  expect(await screen.findByText('Backend Developer')).toBeInTheDocument()
})

it('closes on Escape and after choosing a result', async () => {
  const onClose = vi.fn()
  setup(onClose)
  await userEvent.keyboard('{Escape}')
  expect(onClose).toHaveBeenCalledTimes(1)
  await userEvent.click(screen.getByText('Applications'))
  expect(onClose).toHaveBeenCalledTimes(2)
})

it('shows a message when nothing matches', async () => {
  setup()
  await userEvent.type(screen.getByRole('combobox'), 'zzzzzz')
  expect(await screen.findByText('No matches.')).toBeInTheDocument()
})