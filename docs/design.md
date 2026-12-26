# Design notes

**Direction:** calm and trustworthy, for people who read many applications a day. Soft contrast, no neon, no pure white or pure black.

**Tokens** (all in `frontend/src/index.css`, change them there and the whole app follows)
- `surface` is the card color (`#fbfdfd`). `slate-*` are cool, slightly green-gray neutrals. `brand-*` is the harbor-teal accent (`brand-600 #2b6967` for buttons). `green`, `amber`, `red`, `blue`, `purple` are muted status colors.
- Dark mode redefines the same variable names under `.dark`. Never hard-code hex colors in components; use the classes (or `var(--color-...)` for charts).
- Rules that keep dark mode working: use `bg-surface` (not `bg-white`), use `text-brand-700` for accent text and `bg-brand-600` for filled accents, use `bg-black/40` for overlays.

**Type:** Figtree (variable, installed with npm), sentence-case labels, no all-caps.

**Background:** a faint dotted grid that fades toward the bottom (`body::before`).

**Motion:** only for responses to actions (dialogs, menus, toasts, button press), loading skeletons, a number count-up on dashboards, and one orchestrated moment: the hiring pipeline on the sign-in page. `prefers-reduced-motion` turns all of it off.
## Interaction notes
- **Hover and press:** primary buttons lift slightly and show a light sweep; cards that are links (stat cards, quick actions, job cards) lift and their icon tile fills with the brand color; sidebar items show an accent bar and nudge their icon. Cards that are not links never move.
- **Tooltips:** add `data-tip="Text"` to an icon-only button (add `data-tip-align="end"` near the right edge and `data-tip-pos="top"` near the bottom). The element must already be positioned (`relative`, `fixed`, ...). Keep the same text in `aria-label`.
- **Toasts** count down with a visible bar and pause while the pointer or focus is on them.
- **Keyboard:** `Ctrl/Cmd+K` search, `?` shortcut list, `T` theme, `G` then a letter to go to a page (the map is `goShortcuts` in `layouts/navigation.js`). Shortcuts are ignored while typing in a field.
- **Route progress line** at the top of the screen and a **back-to-top** button after scrolling.
