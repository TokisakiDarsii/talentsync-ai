import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import ThemeToggle from '../components/ui/ThemeToggle'
import { ThemeProvider } from './ThemeContext'

beforeEach(() => {
  localStorage.clear()
  document.documentElement.classList.remove('dark')
})

const setup = () => render(<ThemeProvider><ThemeToggle /></ThemeProvider>)

it('starts light when nothing is saved', () => {
  setup()
  expect(document.documentElement).not.toHaveClass('dark')
  expect(screen.getByRole('button', { name: 'Switch to dark theme' })).toBeInTheDocument()
})

it('switches to dark, saves the choice and switches back', async () => {
  setup()
  await userEvent.click(screen.getByRole('button', { name: 'Switch to dark theme' }))
  expect(document.documentElement).toHaveClass('dark')
  expect(localStorage.getItem('recruitai_theme')).toBe('dark')
  await userEvent.click(screen.getByRole('button', { name: 'Switch to light theme' }))
  expect(document.documentElement).not.toHaveClass('dark')
  expect(localStorage.getItem('recruitai_theme')).toBe('light')
})

it('restores a saved dark choice', () => {
  localStorage.setItem('recruitai_theme', 'dark')
  setup()
  expect(document.documentElement).toHaveClass('dark')
})