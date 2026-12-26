import { api } from './client'

export const listSessions = (application_id) =>
  api.get('/interview-sessions', { params: { application_id } }).then((r) => r.data.data)
export const getSession = (id) => api.get(`/interview-sessions/${id}`).then((r) => r.data.data)

export const generateInterview = (payload) => api.post('/ai/interview/generate', payload).then((r) => r.data.data)
export const evaluateSession = (session_id) => api.post('/ai/interview/evaluate', { session_id }).then((r) => r.data.data)
export const discardSession = (id) => api.delete(`/interview-sessions/${id}`)
export const reviewSession = (id, comment) => api.put(`/interview-sessions/${id}/review`, { comment }).then((r) => r.data.data)

// Applicant side (one-shot session)
export const startSession = (id) => api.post(`/interview-sessions/${id}/start`).then((r) => r.data)
export const answerQuestion = (id, question_id, answer) =>
  api.post(`/interview-sessions/${id}/answers`, { question_id, answer }).then((r) => r.data.data)
export const submitSession = (id) => api.post(`/interview-sessions/${id}/submit`).then((r) => r.data.data)
export const abandonSession = (id) => api.post(`/interview-sessions/${id}/abandon`).then((r) => r.data.data)