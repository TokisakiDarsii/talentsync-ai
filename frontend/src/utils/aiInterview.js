export const KIND_LABEL = { technical: 'Technical', behavioral: 'Behavioral', follow_up: 'Follow-up' }
export const KIND_TONE = { technical: 'purple', behavioral: 'blue', follow_up: 'amber' }

export const SESSION_STATUS = {
  generating: { label: 'Generating questions', tone: 'blue' },
  generation_failed: { label: 'Generation failed', tone: 'red' },
  ready: { label: 'Ready, waiting for applicant', tone: 'gray' },
  in_progress: { label: 'In progress', tone: 'blue' },
  submitted: { label: 'Completed', tone: 'green' },
  abandoned: { label: 'Ended early', tone: 'amber' },
}

export const CRITERIA = [
  { key: 'relevance', label: 'Relevance', short: 'Relevance' },
  { key: 'technical_accuracy', label: 'Technical accuracy', short: 'Technical' },
  { key: 'problem_solving', label: 'Problem-solving approach', short: 'Problem-solving' },
  { key: 'communication', label: 'Communication clarity', short: 'Communication' },
  { key: 'completeness', label: 'Completeness of answer', short: 'Completeness' },
]

export const MAX_ANSWER = 2000

export function validateAnswer(text) {
  if (!text || !text.trim()) return 'Write an answer before continuing.'
  if (text.length > MAX_ANSWER) return `Answers can be at most ${MAX_ANSWER} characters.`
  return null
}

export function validateGenerate(v) {
  const e = {}
  const t = Number(v.technical_count)
  const b = Number(v.behavioral_count)
  if (!Number.isInteger(t) || t < 0 || t > 6) e.technical_count = 'Enter a whole number from 0 to 6.'
  if (!Number.isInteger(b) || b < 0 || b > 6) e.behavioral_count = 'Enter a whole number from 0 to 6.'
  if (!e.technical_count && !e.behavioral_count && (t + b < 1 || t + b > 8)) {
    e.total = 'Choose between 1 and 8 questions in total.'
  }
  return e
}

// True while something is still running on the server and the screen should keep polling.
export const isActive = (s) =>
  ['generating', 'in_progress'].includes(s.status) || ['pending', 'processing'].includes(s.evaluation_status)