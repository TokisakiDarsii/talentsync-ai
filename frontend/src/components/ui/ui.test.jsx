import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import Button from './Button'
import Modal from './Modal'
import ConfirmDialog from './ConfirmDialog'
import DataTable from './DataTable'

describe('Button', () => {
  it('is disabled while loading', () => {
    render(<Button loading>Save</Button>)
    expect(screen.getByRole('button', { name: 'Save' })).toBeDisabled()
  })
})

describe('Modal', () => {
  it('closes on Escape', async () => {
    const onClose = vi.fn()
    render(<Modal open onClose={onClose} title="Test">Body</Modal>)
    await userEvent.keyboard('{Escape}')
    expect(onClose).toHaveBeenCalled()
  })

  it('renders nothing when closed', () => {
    render(<Modal open={false} onClose={() => {}} title="Hidden">Body</Modal>)
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })
})

describe('ConfirmDialog', () => {
  it('calls onConfirm when confirmed', async () => {
    const onConfirm = vi.fn().mockResolvedValue()
    render(<ConfirmDialog open title="Delete?" message="Sure?" confirmLabel="Delete" onConfirm={onConfirm} onCancel={() => {}} />)
    await userEvent.click(screen.getByRole('button', { name: 'Delete' }))
    expect(onConfirm).toHaveBeenCalledTimes(1)
  })
})

describe('DataTable', () => {
  const columns = [{ key: 'name', header: 'Name' }]

  it('shows the empty state', () => {
    render(<DataTable columns={columns} rows={[]} emptyTitle="No jobs" />)
    expect(screen.getByText('No jobs')).toBeInTheDocument()
  })

  it('pages forward', async () => {
    const onPageChange = vi.fn()
    render(<DataTable columns={columns} rows={[{ id: 1, name: 'A' }]} page={1} lastPage={3} onPageChange={onPageChange} />)
    await userEvent.click(screen.getByRole('button', { name: 'Next' }))
    expect(onPageChange).toHaveBeenCalledWith(2)
  })
})