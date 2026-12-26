import { render, screen } from '@testing-library/react'
import EvaluationView from './EvaluationView'

const evaluation = {
  overall: 3.4,
  disclaimer: 'It can be wrong. Review the answers yourself.',
  criteria: [
    { key: 'relevance', label: 'Relevance', score: 4 },
    { key: 'technical_accuracy', label: 'Technical accuracy', score: null },
  ],
  strengths: ['Relevance was consistently solid.'],
  concerns: [],
  suggestions: [],
}

describe('EvaluationView', () => {
  it('always labels the evaluation as advisory', () => {
    render(<EvaluationView evaluation={evaluation} />)
    expect(screen.getByText(/Advisory only/)).toBeInTheDocument()
    expect(screen.getByText(/can be wrong/)).toBeInTheDocument()
  })

  it('shows the overall score and each criterion', () => {
    render(<EvaluationView evaluation={evaluation} />)
    expect(screen.getByText('3.4')).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Relevance: 4 out of 5' })).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Technical accuracy: not applicable' })).toBeInTheDocument()
  })

  it('shows empty states for lists with no items', () => {
    render(<EvaluationView evaluation={evaluation} />)
    expect(screen.getByText('No specific follow-ups suggested.')).toBeInTheDocument()
  })
})