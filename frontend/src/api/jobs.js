import { api } from './client'

const clean = (params = {}) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined))

export const listJobs = (params) => api.get('/jobs', { params: clean(params) }).then((r) => r.data)
export const getJob = (id) => api.get(`/jobs/${id}`).then((r) => r.data.data)
export const createJob = (payload) => api.post('/jobs', payload).then((r) => r.data.data)
export const updateJob = (id, payload) => api.put(`/jobs/${id}`, payload).then((r) => r.data.data)
export const deleteJob = (id) => api.delete(`/jobs/${id}`)
export const setPublished = (id, published) => api.patch(`/jobs/${id}/publish`, { published }).then((r) => r.data.data)
export const listCategories = () => api.get('/job-categories').then((r) => r.data.data)
export const applyToJob = (job_id, resume_id, cover_letter) =>
  api.post('/applications', { job_id, resume_id, cover_letter }).then((r) => r.data.data)