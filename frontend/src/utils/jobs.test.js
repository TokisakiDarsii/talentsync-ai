import { validateJob } from './jobs'

const valid = {
  title: 'Frontend Developer',
  category_id: '1',
  description: 'Build and maintain our web application interfaces.',
  required_skills: ['React'],
  preferred_skills: [],
  education_level: 'bachelor',
  min_experience_years: 2,
  employment_type: 'full_time',
  location: 'Manila',
  deadline: '2999-12-31',
  positions: 1,
}

describe('validateJob', () => {
  it('accepts a valid job', () => {
    expect(validateJob(valid)).toEqual({})
  })

  it('flags missing required fields', () => {
    const errors = validateJob({ ...valid, title: '', category_id: '', required_skills: [], location: '' })
    expect(Object.keys(errors).sort()).toEqual(['category_id', 'location', 'required_skills', 'title'])
  })

  it('rejects a deadline in the past', () => {
    expect(validateJob({ ...valid, deadline: '2000-01-01' }).deadline).toMatch(/past/i)
  })
})