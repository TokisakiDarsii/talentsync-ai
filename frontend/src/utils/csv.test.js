import { toCsv } from './csv'

const columns = [
  { key: 'job', label: 'Job' },
  { key: 'count', label: 'Applications' },
]

describe('toCsv', () => {
  it('starts with a byte-order mark and a header row', () => {
    const csv = toCsv(columns, [])
    expect(csv.charCodeAt(0)).toBe(0xfeff)
    expect(csv.slice(1)).toBe('Job,Applications\r\n')
  })

  it('quotes fields with commas, quotes and line breaks', () => {
    const csv = toCsv(columns, [{ job: 'Dev, "Senior"\nTeam', count: 2 }])
    expect(csv).toContain('"Dev, ""Senior""\nTeam",2')
  })

  it('neutralises spreadsheet formulas in text cells', () => {
    const csv = toCsv(columns, [{ job: '=HYPERLINK("http://evil")', count: 1 }, { job: '@SUM(A1)', count: 1 }])
    expect(csv).toContain(`"'=HYPERLINK(""http://evil"")",1`)
    expect(csv).toContain("'@SUM(A1),1")
  })

  it('leaves numbers alone, including negatives, and blanks for null', () => {
    const csv = toCsv(columns, [{ job: 'Dev', count: -5 }, { job: 'QA', count: null }])
    expect(csv).toContain('Dev,-5')
    expect(csv).toContain('QA,\r\n')
  })
})