// Reference behaviour for the backend CSV export. Removed with the mocks in phase I1.
// - UTF-8 byte-order mark so Excel reads accents correctly.
// - Text cells that start with = + - @ (or a tab / carriage return) are prefixed with a quote so
//   spreadsheet apps never run them as formulas (CSV injection).
// - Fields containing commas, quotes or line breaks are quoted, and quotes are doubled.
const FORMULA_START = /^[=+\-@\t\r]/

function cell(value) {
  if (value === null || value === undefined) return ''
  let text = String(value)
  if (typeof value !== 'number' && FORMULA_START.test(text)) text = `'${text}`
  if (/[",\n\r]/.test(text)) text = `"${text.replace(/"/g, '""')}"`
  return text
}

export function toCsv(columns, rows) {
  const lines = [columns.map((c) => cell(c.label)).join(',')]
  for (const row of rows) lines.push(columns.map((c) => cell(row[c.key])).join(','))
  return `\uFEFF${lines.join('\r\n')}\r\n`
}