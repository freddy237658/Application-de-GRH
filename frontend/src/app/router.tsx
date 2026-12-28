import { createBrowserRouter, Navigate } from 'react-router'
import { AdminLayout } from '../layouts/AdminLayout'
import { AuthLayout } from '../layouts/AuthLayout'
import { KioskLayout } from '../layouts/KioskLayout'
import { DashboardPage } from '../features/dashboard/DashboardPage'
import { KioskHomePage } from '../features/kiosk/KioskHomePage'
import { LoginPage } from '../features/auth/LoginPage'
import { ForgotPasswordPage } from '../features/auth/ForgotPasswordPage'
import { ResetPasswordPage } from '../features/auth/ResetPasswordPage'
import { RequireAuth } from '../features/auth/RequireAuth'
import { RegisterPage } from '../features/auth/RegisterPage'
import { VerifyEmailPage } from '../features/auth/VerifyEmailPage'
import { AcceptInvitationPage } from '../features/auth/AcceptInvitationPage'
import { ProfilePage } from '../features/account/ProfilePage'
import { UsersPage } from '../features/users/UsersPage'
import { BadgesPage } from '../features/badges/BadgesPage'
import { DevicesPage } from '../features/devices/DevicesPage'
import { DepartmentsPage } from '../features/departments/DepartmentsPage'
import { EmployeesPage } from '../features/employees/EmployeesPage'
import { EmployeeDetailPage } from '../features/employees/EmployeeDetailPage'
import { SchedulesPage } from '../features/schedules/SchedulesPage'
import { SettingsPage } from '../features/settings/SettingsPage'

export const router = createBrowserRouter([
  { path: '/', element: <Navigate to="/admin" replace /> },
  {
    element: <AuthLayout />,
    children: [
      { path: '/login', element: <LoginPage /> },
      { path: '/forgot-password', element: <ForgotPasswordPage /> },
      { path: '/reset-password', element: <ResetPasswordPage /> },
      { path: '/register', element: <RegisterPage /> },
      { path: '/verify-email', element: <VerifyEmailPage /> },
      { path: '/accept-invitation', element: <AcceptInvitationPage /> },
    ],
  },
  {
    path: '/admin',
    element: <RequireAuth><AdminLayout /></RequireAuth>,
    children: [
      { index: true, element: <DashboardPage /> },
      { path: 'employees', element: <EmployeesPage /> },
      { path: 'employees/:id', element: <EmployeeDetailPage /> },
      { path: 'departments', element: <DepartmentsPage /> },
      { path: 'schedules', element: <SchedulesPage /> },
      { path: 'settings', element: <SettingsPage /> },
      { path: 'badges', element: <BadgesPage /> },
      { path: 'devices', element: <DevicesPage /> },
      { path: 'users', element: <UsersPage /> },
      { path: 'profile', element: <ProfilePage /> },
    ],
  },
  // Le kiosque n'utilise pas de compte : il est associé par code de jumelage (jeton d'appareil).
  { path: '/kiosk', element: <KioskLayout />, children: [{ index: true, element: <KioskHomePage /> }] },
])
