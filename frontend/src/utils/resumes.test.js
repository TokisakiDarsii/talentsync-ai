import { cleanExtraction, emptyExtraction, validateExtraction, validateFile } from './resumes'

const file = (name, size = 10) => new File([new Uint8Array(size)], name)

describe('validateFile', () => {
  it('accepts PDF and DOCX', () => {
    expect(validateFile(file('cv.pdf'))).toBeNull()
    expect(validateFile(file('CV.DOCX'))).toBeNull()
  })

  it('rejects other types', () => {
    expect(validateFile(file('notes.txt'))).toMatch(/PDF and DOCX/)
  })

  it('rejects files over 5 MB', () => {
    expect(validateFile(file('big.pdf', 5 * 1024 * 1024 + 1))).toMatch(/5 MB/)
  })
})

describe('extraction helpers', () => {
  it('drops blank rows and trims text', () => {
    const cleaned = cleanExtraction({
      ...emptyExtraction(),
      full_name: '  Alex  ',
      education: [{ institution: '', degree: '', field: '', year: '' }, { institution: ' PUP ', degree: '', field: '', year: '' }],
    })
    expect(cleaned.full_name).toBe('Alex')
    expect(cleaned.education).toEqual([{ institution: 'PUP', degree: '', field: '', year: '' }])
  })

  it('validates the email format only when present', () => {
    expect(validateExtraction({ email: '' })).toEqual({})
    expect(validateExtraction({ email: 'nope' }).email).toBeDefined()
  })
})