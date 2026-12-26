import { useState } from 'react'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import TagInput from './TagInput'

function Wrapper() {
  const [value, setValue] = useState([])
  return <TagInput label="Skills" value={value} onChange={setValue} />
}

it('adds a tag on Enter and removes it', async () => {
  render(<Wrapper />)
  await userEvent.type(screen.getByLabelText('Skills'), 'React{Enter}')
  expect(screen.getByText('React')).toBeInTheDocument()
  await userEvent.click(screen.getByRole('button', { name: 'Remove React' }))
  expect(screen.queryByText('React')).not.toBeInTheDocument()
})