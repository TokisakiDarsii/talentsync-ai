export const MAX_SIZE = 5 * 1024 * 1024
const ALLOWED_EXTENSIONS = ['pdf', 'docx']

export function validateFile(file) {
  if (!file) return 'Choose a file to upload.'
  const ext = file.name.split('.').pop().toLowerCase()
  if (!ALLOWED_EXTENSIONS.includes(ext)) return 'Only PDF and DOCX files are accepted.'
  if (file.size === 0) return 'This file is empty.'
  if (file.size > MAX_SIZE) return 'The file must be 5 MB or smaller.'
  return null
}

export function formatSize(bytes) {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

export const statusMeta = {
  pending: { label: 'Queued', tone: 'gray' },
  processing: { label: 'Processing', tone: 'blue' },
  parsed: { label: 'Ready', tone: 'green' },
  failed: { label: 'Failed', tone: 'red' },
}

export const isPending = (resume) => ['pending', 'processing'].includes(resume.parse_status)

export const blankEducation = () => ({ institution: '', degree: '', field: '', year: '' })
export const blankExperience = () => ({ company: '', title: '', period: '', description: '' })

export const emptyExtraction = () => ({
  full_name: '',
  email: '',
  phone: '',
  location: '',
  summary: '',
  skills: [],
  education: [],
  experience: [],
  certifications: [],
  keywords: [],
})

const hasContent = (row) => Object.values(row).some((v) => String(v ?? '').trim() !== '')
const trimRow = (row) => Object.fromEntries(Object.entries(row).map(([k, v]) => [k, String(v ?? '').trim()]))

export function cleanExtraction(x) {
  return {
    ...x,
    full_name: x.full_name.trim(),
    email: x.email.trim(),
    phone: x.phone.trim(),
    location: x.location.trim(),
    summary: x.summary.trim(),
    education: x.education.filter(hasContent).map(trimRow),
    experience: x.experience.filter(hasContent).map(trimRow),
  }
}

export function validateExtraction(x) {
  const errors = {}
  if (x.email && !/^\S+@\S+\.\S+$/.test(x.email)) errors.email = 'Enter a valid email address.'
  return errors
}