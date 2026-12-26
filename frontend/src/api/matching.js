import { api } from './client'

export const getMatch = (applicationId) => api.get(`/applications/${applicationId}/match`).then((r) => r.data.data)
export const runMatching = (payload) => api.post('/ai/candidate-matching', payload).then((r) => r.data.data)
export const saveOverride = (applicationId, payload) =>
  api.put(`/applications/${applicationId}/match/override`, payload).then((r) => r.data.data)
export const clearOverride = (applicationId) => api.delete(`/applications/${applicationId}/match/override`).then((r) => r.data.data)
export const getRanking = (jobId) => api.get(`/jobs/${jobId}/ranking`).then((r) => r.data.data)