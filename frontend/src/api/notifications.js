import { api } from './client'

const clean = (params = {}) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined))

export const listNotifications = (params) => api.get('/notifications', { params: clean(params) }).then((r) => r.data)
export const markNotificationRead = (id) => api.patch(`/notifications/${id}/read`).then((r) => r.data.data)
export const markAllNotificationsRead = () => api.post('/notifications/read-all').then((r) => r.data)