const PHONE = /^[0-9+()\-\s]{7,20}$/

const LIMITS = [
  ['location', 100, 'Location'],
  ['headline', 120, 'Headline'],
  ['company', 100, 'Company'],
  ['job_title', 100, 'Job title'],
]

export function validateProfile(v) {
  const e = {}
  if (!v.name.trim()) e.name = 'Name is required.'
  else if (v.name.trim().length > 100) e.name = 'Name must be 100 characters or fewer.'
  if (v.phone && !PHONE.test(v.phone.trim())) e.phone = 'Enter a valid phone number.'
  for (const [key, max, label] of LIMITS) {
    if ((v[key] ?? '').length > max) e[key] = `${label} must be ${max} characters or fewer.`
  }
  return e
}

export function validatePassword(v) {
  const e = {}
  if (!v.current_password) e.current_password = 'Enter your current password.'
  if (!v.password || v.password.length < 8) e.password = 'The new password must be at least 8 characters.'
  else if (v.password === v.current_password) e.password = 'Choose a password that is different from your current one.'
  else if (v.password !== v.password_confirmation) e.password_confirmation = 'The confirmation does not match.'
  return e
}