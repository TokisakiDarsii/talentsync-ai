// Dev-only mock accounts shared by the mock modules. Removed in phase I1.
export const accounts = {
  'admin@example.com': { id: 1, name: 'Admin User', email: 'admin@example.com', role: 'admin', password: 'password' },
  'recruiter@example.com': { id: 2, name: 'Rita Recruiter', email: 'recruiter@example.com', role: 'recruiter', password: 'password' },
  'applicant@example.com': { id: 3, name: 'Alex Applicant', email: 'applicant@example.com', role: 'applicant', password: 'password' },
}

let nextId = 100
export const nextAccountId = () => nextId++