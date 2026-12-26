import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { Users } from 'lucide-react'
import StatCard from './StatCard'

describe('StatCard', () => {
  it('shows the value and label', () => {
    render(<StatCard label="Total users" value={12} icon={Users} />)
    expect(screen.getByText('12')).toBeInTheDocument()
    expect(screen.getByText('Total users')).toBeInTheDocument()
    expect(screen.queryByRole('link')).not.toBeInTheDocument()
  })

  it('becomes a link when it has a destination', () => {
    render(
      <MemoryRouter>
        <StatCard label="Hired" value={3} icon={Users} to="/recruiter/applications" />
      </MemoryRouter>,
    )
    expect(screen.getByRole('link', { name: /Hired/ })).toHaveAttribute('href', '/recruiter/applications')
  })
})