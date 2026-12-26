// Dev-only shared notification state. Removed in phase I1.
export const RECRUITER = 'recruiter@example.com'
export const notifications = []

let nextId = 1

export function notify(email, { type, title, body = '', data = {}, created_at, read = false }) {
  const stamp = created_at ?? new Date().toISOString()
  notifications.push({
    id: nextId++,
    email,
    type,
    title,
    body,
    data,
    read_at: read ? stamp : null,
    created_at: stamp,
  })
}