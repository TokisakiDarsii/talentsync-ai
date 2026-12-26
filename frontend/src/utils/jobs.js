export const EMPLOYMENT_TYPES = [
  { value: 'full_time', label: 'Full-time' },
  { value: 'part_time', label: 'Part-time' },
  { value: 'contract', label: 'Contract' },
  { value: 'internship', label: 'Internship' },
  { value: 'temporary', label: 'Temporary' },
]

export const EDUCATION_LEVELS = [
  { value: 'none', label: 'No requirement' },
  { value: 'high_school', label: 'High school' },
  { value: 'associate', label: 'Associate degree' },
  { value: 'bachelor', label: "Bachelor's degree" },
  { value: 'master', label: "Master's degree" },
  { value: 'doctorate', label: 'Doctorate' },
]

const labelOf = (list) => (value) => list.find((i) => i.value === value)?.label ?? value
export const employmentLabel = labelOf(EMPLOYMENT_TYPES)
export const educationLabel = labelOf(EDUCATION_LEVELS)

export function today() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export function formatDate(iso) {
  if (!iso) return '-'
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
}

export const isOpen = (job) => job.status === 'published' && job.deadline >= today()

export function validateJob(v) {
  const e = {}
  if (!v.title.trim()) e.title = 'Job title is required.'
  else if (v.title.length > 150) e.title = 'Job title must be 150 characters or fewer.'
  if (!v.category_id) e.category_id = 'Choose a category.'
  if (v.description.trim().length < 20) e.description = 'Describe the role in at least 20 characters.'
  if (!v.required_skills.length) e.required_skills = 'Add at least one required skill.'
  if (!v.location.trim()) e.location = 'Location is required.'
  if (!v.deadline) e.deadline = 'Set an application deadline.'
  else if (v.deadline < today()) e.deadline = 'The deadline cannot be in the past.'
  const positions = Number(v.positions)
  if (!Number.isInteger(positions) || positions < 1) e.positions = 'Enter at least 1 position.'
  const years = Number(v.min_experience_years)
  if (!Number.isInteger(years) || years < 0 || years > 50) e.min_experience_years = 'Enter a whole number from 0 to 50.'
  return e
}