import { api } from './client'

export const createRecruiter = (payload) =>
  api.post('/admin/recruiters', payload).then((response) => response.data.data)