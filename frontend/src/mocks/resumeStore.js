// Dev-only shared state for the resume mocks. Removed in phase I1.
export const resumes = []
export const usedResumes = new Set()
let nextId = 1
export const nextResumeId = () => nextId++

const PARSE_MS = 2500

export function resumeStatus(r) {
  const running = Date.now() - r.parse_started < PARSE_MS
  if (running) return 'processing'
  return r.force_fail ? 'failed' : 'parsed'
}

export const resumeFor = (owner, id) => resumes.find((r) => r.id === Number(id) && r.owner === owner)
export const markUsed = (id) => usedResumes.add(id)

// Fixed sample. Real extraction (pdfparser + Ollama) is built in backend phase B4.
export const sampleExtraction = () => ({
  full_name: '',
  email: '',
  phone: '',
  location: '',
  summary: 'Experienced professional with a background in software development and teamwork.',
  skills: ['JavaScript', 'React', 'SQL'],
  education: [{ institution: 'Sample University', degree: "Bachelor's degree", field: 'Computer Engineering', year: '2022' }],
  experience: [{ company: 'Sample Company', title: 'Junior Developer', period: '2022 - 2024', description: 'Built and maintained internal web tools.' }],
  certifications: [],
  keywords: ['web development', 'teamwork'],
  confidence: 0.62,
})