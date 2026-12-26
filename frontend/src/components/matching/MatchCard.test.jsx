import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import { ToastProvider } from '../ui/Toast'
import MatchCard from './MatchCard'
import * as api from '../../api/matching'

vi.mock('../../api/matching', () => ({
  getMatch: vi.fn(),
  runMatching: vi.fn(),
  saveOverride: vi.fn(),
  clearOverride: vi.fn(),
}))

const completed = {
  application_id: 1,
  status: 'completed',
  overall: 85,
  level: 'strong',
  thresholds: { strong: 75, partial: 50 },
  criteria: [
    { key: 'required_skills', label: 'Required skills', weight: 45, score: 67, detail: '2 of 3 required skills found in the resume.' },
    { key: 'education', label: 'Education', weight: 15, score: null, detail: 'This job has no education requirement.' },
  ],
  matching_skills: ['React'],
  missing_skills: ['Tailwind CSS'],
  preferred_matching: [],
  preferred_missing: [],
  analysis: { summary: 'The resume lists 5 skills.', strengths: [], review_points: ['Resume details were not confirmed by the applicant.'] },
  explanation: 'Matched 2 of 3 required skills.',
  disclaimer: 'Scores support your decision. They never decide anything.',
  model: 'rules-v1',
  generated_at: '2026-12-02T10:00:00.000Z',
  override: null,
}

const setup = () =>
  render(
    <ToastProvider>
      <MatchCard applicationId={1} />
    </ToastProvider>,
  )

beforeEach(() => { vi.clearAllMocks() })

it('offers to run the analysis when there is none yet', async () => {
  api.getMatch.mockResolvedValue(null)
  setup()
  expect(await screen.findByRole('button', { name: 'Run AI analysis' })).toBeInTheDocument()
})

it('shows the score, the criteria and the reminder that it only supports a decision', async () => {
  api.getMatch.mockResolvedValue(completed)
  setup()
  expect(await screen.findByText('Decision support only.')).toBeInTheDocument()
  expect(screen.getByText('85')).toBeInTheDocument()
  expect(screen.getByText('Strong match')).toBeInTheDocument()
  expect(screen.getByText('React')).toBeInTheDocument()
  expect(screen.getByText('Not found: Tailwind CSS')).toBeInTheDocument()
  expect(screen.getByText('N/A')).toBeInTheDocument()
  expect(screen.getByText('Resume details were not confirmed by the applicant.')).toBeInTheDocument()
})

it('does not save an override without a level and a reason', async () => {
  api.getMatch.mockResolvedValue(completed)
  setup()
  await userEvent.click(await screen.findByRole('button', { name: 'Override with your own assessment' }))
  await userEvent.click(screen.getByRole('button', { name: 'Save assessment' }))
  expect(await screen.findByText('Choose your assessment.')).toBeInTheDocument()
  expect(screen.getByText('Explain your reasoning. It is saved with your assessment.')).toBeInTheDocument()
  expect(api.saveOverride).not.toHaveBeenCalled()
})