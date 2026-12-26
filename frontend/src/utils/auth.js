const COMMON = new Set([
  'password', 'password1', 'password123', '12345678', '123456789', '1234567890', 'qwertyui', 'qwerty123',
  'iloveyou', 'admin123', 'letmein1', 'welcome1', 'abc12345', 'changeme',
])

export const isEmail = (value) => /^\S+@\S+\.\S+$/.test(String(value ?? '').trim())

export function passwordChecks(password = '') {
  return {
    length: password.length >= 8,
    mixedCase: /[a-z]/.test(password) && /[A-Z]/.test(password),
    number: /\d/.test(password),
    symbol: /[^A-Za-z0-9]/.test(password),
  }
}

export const STRENGTH_LABELS = ['Too weak', 'Weak', 'Fair', 'Good', 'Strong']

// Advisory only. The server enforces the real rule (at least 8 characters).
export function passwordStrength(password = '') {
  const checks = passwordChecks(password)
  const common = COMMON.has(password.toLowerCase())
  let score = Object.values(checks).filter(Boolean).length
  if (password.length >= 12 && score >= 3) score = 4
  if (!checks.length || common) score = Math.min(score, 1)
  return { score, label: STRENGTH_LABELS[score], checks, common }
}