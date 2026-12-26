import { fireEvent, render, renderHook } from '@testing-library/react'
import { vi } from 'vitest'
import useShortcuts from './useShortcuts'

const routes = { j: '/recruiter/jobs' }

function setup() {
  const handlers = { onHelp: vi.fn(), onTheme: vi.fn(), onNavigate: vi.fn() }
  renderHook(() => useShortcuts({ routes, ...handlers }))
  return handlers
}

const press = (key, target = document) => fireEvent.keyDown(target, { key })

it('opens help with ? and toggles the theme with t', () => {
  const h = setup()
  press('?')
  press('t')
  expect(h.onHelp).toHaveBeenCalledTimes(1)
  expect(h.onTheme).toHaveBeenCalledTimes(1)
})

it('goes to a page with g then a letter', () => {
  const h = setup()
  press('g')
  press('j')
  expect(h.onNavigate).toHaveBeenCalledWith('/recruiter/jobs')
})

it('ignores keys while typing in a field', () => {
  const h = setup()
  const { container } = render(<input aria-label="field" />)
  press('?', container.querySelector('input'))
  press('t', container.querySelector('input'))
  expect(h.onHelp).not.toHaveBeenCalled()
  expect(h.onTheme).not.toHaveBeenCalled()
})

it('does not hijack browser shortcuts', () => {
  const h = setup()
  fireEvent.keyDown(document, { key: 't', ctrlKey: true })
  expect(h.onTheme).not.toHaveBeenCalled()
})