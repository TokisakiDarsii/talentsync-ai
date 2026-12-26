import { Component } from 'react'
import { AlertTriangle } from 'lucide-react'
import Button from './Button'

// Catches crashes in a page so the rest of the app (menu, search, other pages) keeps working.
// Changing `resetKey` (for example the route) clears the error.
export default class ErrorBoundary extends Component {
  state = { error: null, key: this.props.resetKey }

  static getDerivedStateFromError(error) {
    return { error }
  }

  static getDerivedStateFromProps(props, state) {
    if (props.resetKey !== state.key) return { error: null, key: props.resetKey }
    return null
  }

  componentDidCatch(error, info) {
    console.error('[ErrorBoundary]', error, info?.componentStack)
  }

  render() {
    if (!this.state.error) return this.props.children
    return (
      <div role="alert" className="mx-auto max-w-lg rounded-xl border border-red-200 bg-red-50 p-6 text-center">
        <AlertTriangle className="mx-auto h-8 w-8 text-red-700" aria-hidden="true" />
        <h2 className="mt-3 text-lg font-semibold text-slate-900">Something went wrong on this page</h2>
        <p className="mt-1 text-sm text-slate-600">
          The rest of the app is still working. Try again, or use the menu to go somewhere else.
        </p>
        <div className="mt-4 flex justify-center gap-2">
          <Button onClick={() => this.setState({ error: null })}>Try again</Button>
          <Button variant="secondary" onClick={() => window.location.reload()}>Reload page</Button>
        </div>
      </div>
    )
  }
}