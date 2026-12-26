import { render, screen } from '@testing-library/react'
import Timeline from './Timeline'

const history = [
  { id: 1, from_status: null, to_status: 'submitted', changed_by: { name: 'Alex', role: 'applicant' }, remarks: null, created_at: '2026-12-01T10:00:00.000Z' },
  { id: 2, from_status: 'submitted', to_status: 'under_review', changed_by: { name: 'Rita', role: 'recruiter' }, remarks: 'Looks promising', created_at: '2026-12-02T10:00:00.000Z' },
]

describe('Timeline', () => {
  it('lists every status change in order', () => {
    render(<Timeline history={history} />)
    const items = screen.getAllByRole('listitem')
    expect(items).toHaveLength(2)
    expect(items[0]).toHaveTextContent('Submitted')
    expect(items[1]).toHaveTextContent('Under review')
  })

  it('shows who made the change and the remarks', () => {
    render(<Timeline history={history} />)
    expect(screen.getByText(/by Rita/)).toBeInTheDocument()
    expect(screen.getByText('Looks promising')).toBeInTheDocument()
  })
})