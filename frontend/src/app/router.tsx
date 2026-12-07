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
    children: [{ index: true, element: <DashboardPage /> }],
  },
  // Le kiosque n'utilise pas de compte : il sera associé par code de jumelage (lot L2).
  { path: '/kiosk', element: <KioskLayout />, children: [{ index: true, element: <KioskHomePage /> }] },
])
