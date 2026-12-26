import { api } from './client'

export const getProfile = () => api.get('/profile').then((r) => r.data.data)
export const updateProfile = (payload) => api.put('/profile', payload).then((r) => r.data.data)
export const changePassword = (payload) => api.put('/profile/password', payload)