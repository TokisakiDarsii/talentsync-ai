import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { vi } from 'vitest'
import ExtractionForm from './ExtractionForm'

it('submits cleaned data and drops blank rows', async () => {
  const onSubmit = vi.fn().mockResolvedValue()
  render(
    <ExtractionForm
      initial={{
        full_name: 'Alex',
        email: '',
        skills: ['React'],
        education: [{ institution: '', degree: '', field: '', year: '' }],
        experience: [],
        certifications: [],
        keywords: [],
      }}
      onSubmit={onSubmit}
      onCancel={() => {}}
    />,
  )
  await userEvent.click(screen.getByRole('button', { name: 'Save and confirm' }))
  expect(onSubmit).toHaveBeenCalledWith(expect.objectContaining({ full_name: 'Alex', skills: ['React'], education: [] }))
})