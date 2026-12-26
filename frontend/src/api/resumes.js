import { api } from './client'

export const listResumes = () => api.get('/resumes').then((r) => r.data.data)
export const getResume = (id) => api.get(`/resumes/${id}`).then((r) => r.data.data)

export function uploadResume(file) {
  const form = new FormData()
  form.append('file', file)
  return api.post('/resumes/upload', form).then((r) => r.data.data)
}

export const parseResume = (id) => api.post(`/resumes/${id}/parse`).then((r) => r.data.data)
export const saveExtraction = (id, extraction) => api.put(`/resumes/${id}/extraction`, extraction).then((r) => r.data.data)
export const deleteResume = (id) => api.delete(`/resumes/${id}`)