import { api } from './client'

export const getDashboard = () => api.get('/dashboard').then((r) => r.data.data)
export const getReport = (type, params) => api.get(`/reports/${type}`, { params }).then((r) => r.data.data)
export const exportReport = (type, params) =>
  api.get(`/reports/${type}/export`, { params, responseType: 'blob' }).then((r) => r.data)