// Dev-only shared state for the application mocks. Removed in phase I1.
export const applications = []
export const notes = []

let appId = 1
let historyId = 1
let noteId = 1
export const nextAppId = () => appId++
export const nextHistoryId = () => historyId++
export const nextNoteId = () => noteId++

// Allowed next statuses per current status (recruiter changes).
export const nextTransitions = {
  submitted: ['under_review', 'rejected'],
  under_review: ['shortlisted', 'rejected'],
  shortlisted: ['interview_scheduled', 'rejected'],
  interview_scheduled: ['interview_completed', 'rejected'],
  interview_completed: ['for_final_evaluation', 'rejected'],
  for_final_evaluation: ['offered', 'rejected'],
  offered: ['hired', 'rejected'],
  hired: [],
  rejected: [],
  withdrawn: [],
}

// Statuses from which an applicant may still withdraw.
export const WITHDRAWABLE = ['submitted', 'under_review', 'shortlisted', 'interview_scheduled']

// A withdrawn application still counts as applied (one application per job per applicant).
export const hasApplied = (email, jobId) => applications.some((a) => a.applicant_email === email && a.job.id === jobId)
export const countFor = (jobId) => applications.filter((a) => a.job.id === jobId).length