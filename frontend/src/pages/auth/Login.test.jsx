import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { vi } from 'vitest'
import { ThemeProvider } from '../../context/ThemeContext'
import Login from './Login'

const login = vi.fn()
vi.mock('../../context/AuthContext', () => ({ useAuth: () => ({ user: null, login }) }))

const setup = (initialEntry = '/login') =>
  render(
    <ThemeProvider>
      <MemoryRouter initialEntries={[initialEntry]}>
        <Login />
      </MemoryRouter>
    </ThemeProvider>,
  )

beforeEach(() => {
  login.mockReset()
  localStorage.clear()
  sessionStorage.clear()
})

it('shows a success message after email verification', () => {
  setup('/login?verified=1')

  expect(screen.getByRole('status')).toHaveTextContent(
    'Your email address has been verified successfully. You can now sign in.',
  )
})

it('shows an error message for an invalid verification link', () => {
  setup('/login?verified=invalid')

  expect(screen.getByRole('alert')).toHaveTextContent(
    'This verification link is invalid or has expired.',
  )
})

it('asks for both fields before calling the server', async () => {
  setup()
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  expect(await screen.findByText('Enter your email.')).toBeInTheDocument()
  expect(screen.getByText('Enter your password.')).toBeInTheDocument()
  expect(login).not.toHaveBeenCalled()
})

it('locks the form with a countdown when the server says there were too many attempts', async () => {
  login.mockRejectedValue({ status: 429, message: 'Too many sign-in attempts.', retryAfter: 30 })
  setup()
  await userEvent.type(screen.getByLabelText('Email'), 'alex@example.com')
  await userEvent.type(screen.getByLabelText('Password'), 'wrong-password')
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  expect(await screen.findByRole('button', { name: /Try again in \d+s/ })).toBeDisabled()
  expect(screen.getByRole('alert')).toHaveTextContent('Too many sign-in attempts.')
})

it('saves only the email, and only when asked', async () => {
  login.mockResolvedValue({ role: 'applicant' })
  setup()
  await userEvent.type(screen.getByLabelText('Email'), 'alex@example.com')
  await userEvent.type(screen.getByLabelText('Password'), 'secret-pass')
  await userEvent.click(screen.getByLabelText('Remember my email on this device'))
  await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))
  await waitFor(() => expect(localStorage.getItem('recruitai_email')).toBe('alex@example.com'))
  expect(JSON.stringify(localStorage)).not.toContain('secret-pass')
})