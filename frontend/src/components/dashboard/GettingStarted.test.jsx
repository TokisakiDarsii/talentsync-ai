import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { vi } from 'vitest'
import GettingStarted, { buildSteps } from './GettingStarted'
import * as resumesApi from '../../api/resumes'
import * as applicationsApi from '../../api/applications'
import * as profileApi from '../../api/profile'

vi.mock('../../api/resumes', () => ({ listResumes: vi.fn() }))
vi.mock('../../api/applications', () => ({ listApplications: vi.fn() }))
vi.mock('../../api/profile', () => ({ getProfile: vi.fn() }))

const setup = () => render(<MemoryRouter><GettingStarted /></MemoryRouter>)

beforeEach(() => { vi.clearAllMocks() })

describe('buildSteps', () => {
  it('marks steps done from real data', () => {
    const steps = buildSteps({
      resumes: [{ verified_at: null }],
      applicationsTotal: 0,
      profile: { phone: '0917', location: '' },
    })
    expect(steps.map((s) => s.done)).toEqual([true, false, false, false])
  })
})

it('shows progress and what to do next for a new applicant', async () => {
  resumesApi.listResumes.mockResolvedValue([])
  applicationsApi.listApplications.mockResolvedValue({ data: [], meta: { total: 0 } })
  profileApi.getProfile.mockResolvedValue({ profile: { phone: '', location: '' } })
  setup()
  expect(await screen.findByText('0 of 4 steps done')).toBeInTheDocument()
  expect(screen.getByText(/Upload your resume/)).toBeInTheDocument()
})

it('celebrates when everything is done', async () => {
  resumesApi.listResumes.mockResolvedValue([{ id: 1, verified_at: '2026-12-01T00:00:00Z' }])
  applicationsApi.listApplications.mockResolvedValue({ data: [{}], meta: { total: 1 } })
  profileApi.getProfile.mockResolvedValue({ profile: { phone: '0917', location: 'Manila' } })
  setup()
  expect(await screen.findByText(/You are all set/)).toBeInTheDocument()
})

it('stays quiet if the data could not be loaded', async () => {
  resumesApi.listResumes.mockRejectedValue(new Error('offline'))
  applicationsApi.listApplications.mockResolvedValue({ data: [], meta: { total: 0 } })
  profileApi.getProfile.mockResolvedValue({ profile: {} })
  const { container } = setup()
  await vi.waitFor(() => expect(resumesApi.listResumes).toHaveBeenCalled())
  expect(container).toBeEmptyDOMElement()
})