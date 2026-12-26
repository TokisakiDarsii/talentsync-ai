import { api } from './client'

const clean = (params = {}) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined))

export const listInterviews = (params) => api.get('/interviews', { params: clean(params) }).then((r) => r.data.data)
export const createInterview = (payload) => api.post('/interviews', payload).then((r) => r.data.data)
export const updateInterview = (id, payload) => api.put(`/interviews/${id}`, payload).then((r) => r.data.data)
export const cancelInterview = (id, reason) => api.patch(`/interviews/${id}/cancel`, { reason }).then((r) => r.data.data)
export const setAttendance = (id, attendance) => api.patch(`/interviews/${id}/attendance`, { attendance }).then((r) => r.data.data)