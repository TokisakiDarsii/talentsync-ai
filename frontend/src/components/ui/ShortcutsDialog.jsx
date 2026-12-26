import Modal from './Modal'
import { goShortcuts, navigation } from '../../layouts/navigation'

const modKey = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform) ? 'Cmd' : 'Ctrl'

const Kbd = ({ children }) => (
  <kbd className="rounded border border-slate-300 bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-700">{children}</kbd>
)

const Row = ({ label, children }) => (
  <li className="flex items-center justify-between gap-4 py-1.5 text-sm">
    <span className="text-slate-700">{label}</span>
    <span className="flex shrink-0 items-center gap-1">{children}</span>
  </li>
)

export default function ShortcutsDialog({ open, onClose, role }) {
  const pages = Object.entries(goShortcuts[role] ?? {}).map(([key, to]) => ({
    key: key.toUpperCase(),
    label: (navigation[role] ?? []).find((item) => item.to === to)?.label ?? to,
  }))

  return (
    <Modal open={open} onClose={onClose} title="Keyboard shortcuts">
      <div className="space-y-5">
        <section aria-label="Anywhere">
          <h3 className="text-xs font-semibold text-slate-500">Anywhere</h3>
          <ul className="mt-1 divide-y divide-slate-100">
            <Row label="Search pages, jobs and applications"><Kbd>{modKey}</Kbd><span className="text-xs text-slate-400">+</span><Kbd>K</Kbd></Row>
            <Row label="Show this list"><Kbd>?</Kbd></Row>
            <Row label="Switch between light and dark"><Kbd>T</Kbd></Row>
            <Row label="Close a dialog or menu"><Kbd>Esc</Kbd></Row>
          </ul>
        </section>
        <section aria-label="Go to a page">
          <h3 className="text-xs font-semibold text-slate-500">Go to a page: press G, then</h3>
          <ul className="mt-1 divide-y divide-slate-100">
            {pages.map((p) => (
              <Row key={p.key} label={p.label}><Kbd>G</Kbd><span className="text-xs text-slate-400">then</span><Kbd>{p.key}</Kbd></Row>
            ))}
          </ul>
        </section>
        <p className="text-xs text-slate-500">Shortcuts are paused while you type in a field.</p>
      </div>
    </Modal>
  )
}