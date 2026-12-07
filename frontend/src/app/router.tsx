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
    ],
  },
  // Le kiosque n'utilise pas de compte : il sera associé par code de jumelage (lot L2).
  { path: '/kiosk', element: <KioskLayout />, children: [{ index: true, element: <KioskHomePage /> }] },
])
