import { lazy } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { AuthProvider } from './context/AuthContext'
import { ToastProvider } from './components/ui/Toast'
import RequireRole from './routes/RequireRole'
import AppLayout from './layouts/AppLayout'
import Notifications from './pages/Notifications'
import Profile from './pages/Profile'
import Login from './pages/auth/Login'
import Register from './pages/auth/Register'
import ForgotPassword from './pages/auth/ForgotPassword'
import ResetPassword from './pages/auth/ResetPassword'
import RecruiterJobs from './pages/recruiter/Jobs'
import JobEdit from './pages/recruiter/JobEdit'
import RecruiterApplications from './pages/recruiter/Applications'
import RecruiterApplicationDetail from './pages/recruiter/ApplicationDetail'
import RecruiterInterviews from './pages/recruiter/Interviews'
import AiInterviewReview from './pages/recruiter/AiInterviewReview'
import Ranking from './pages/recruiter/Ranking'
import ApplicantJobs from './pages/applicant/Jobs'
import JobDetail from './pages/applicant/JobDetail'
import Resumes from './pages/applicant/Resumes'
import ResumeReview from './pages/applicant/ResumeReview'
import MyApplications from './pages/applicant/Applications'
import ApplicantApplicationDetail from './pages/applicant/ApplicationDetail'
import ApplicantInterviews from './pages/applicant/Interviews'
import AiInterview from './pages/applicant/AiInterview'

// The chart-heavy pages load on demand to keep the first load light.
const Dashboard = lazy(() => import('./pages/Dashboard'))
const Reports = lazy(() => import('./pages/Reports'))
const ManageRecruiters = lazy(() => import('./pages/admin/Recruiters'))

export default function App() {
  return (
    <BrowserRouter>
      <ToastProvider>
        <AuthProvider>
          <Routes>
            <Route path="/login" element={<Login />} />
            <Route path="/register" element={<Register />} />
            <Route path="/forgot-password" element={<ForgotPassword />} />
            <Route path="/reset-password/:token" element={<ResetPassword />} />

            <Route element={<RequireRole roles={['admin']} />}>
              <Route element={<AppLayout />}>
                <Route path="/admin" element={<Dashboard />} />
                <Route path="/admin/reports" element={<Reports />} />
                <Route path="/admin/recruiters" element={<ManageRecruiters />} />
                <Route path="/admin/notifications" element={<Notifications />} />
                <Route path="/admin/profile" element={<Profile />} />
              </Route>
            </Route>

            <Route element={<RequireRole roles={['recruiter']} />}>
              <Route element={<AppLayout />}>
                <Route path="/recruiter" element={<Dashboard />} />
                <Route path="/recruiter/jobs" element={<RecruiterJobs />} />
                <Route path="/recruiter/jobs/new" element={<JobEdit />} />
                <Route path="/recruiter/jobs/:id/edit" element={<JobEdit />} />
                <Route path="/recruiter/applications" element={<RecruiterApplications />} />
                <Route path="/recruiter/applications/:id" element={<RecruiterApplicationDetail />} />
                <Route path="/recruiter/ranking" element={<Ranking />} />
                <Route path="/recruiter/interviews" element={<RecruiterInterviews />} />
                <Route path="/recruiter/ai-interviews/:id" element={<AiInterviewReview />} />
                <Route path="/recruiter/reports" element={<Reports />} />
                <Route path="/recruiter/notifications" element={<Notifications />} />
                <Route path="/recruiter/profile" element={<Profile />} />
              </Route>
            </Route>

            <Route element={<RequireRole roles={['applicant']} />}>
              <Route element={<AppLayout />}>
                <Route path="/applicant" element={<Dashboard />} />
                <Route path="/applicant/jobs" element={<ApplicantJobs />} />
                <Route path="/applicant/jobs/:id" element={<JobDetail />} />
                <Route path="/applicant/resumes" element={<Resumes />} />
                <Route path="/applicant/resumes/:id" element={<ResumeReview />} />
                <Route path="/applicant/applications" element={<MyApplications />} />
                <Route path="/applicant/applications/:id" element={<ApplicantApplicationDetail />} />
                <Route path="/applicant/interviews" element={<ApplicantInterviews />} />
                <Route path="/applicant/ai-interviews/:id" element={<AiInterview />} />
                <Route path="/applicant/notifications" element={<Notifications />} />
                <Route path="/applicant/profile" element={<Profile />} />
              </Route>
            </Route>

            <Route path="*" element={<Navigate to="/login" replace />} />
          </Routes>
        </AuthProvider>
      </ToastProvider>
    </BrowserRouter>
  )
}