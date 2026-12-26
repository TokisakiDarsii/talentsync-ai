import { api } from './client'

const clean = (params = {}) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined))

export const listApplications = (params) => api.get('/applications', { params: clean(params) }).then((r) => r.data)
export const getApplication = (id) => api.get(`/applications/${id}`).then((r) => r.data.data)
export const updateStatus = (id, status, remarks) =>
  api.patch(`/applications/${id}/status`, { status, remarks }).then((r) => r.data.data)
export const withdrawApplication = (id) => api.post(`/applications/${id}/withdraw`).then((r) => r.data.data)
export const addNote = (id, body) => api.post(`/applications/${id}/notes`, { body }).then((r) => r.data.data)