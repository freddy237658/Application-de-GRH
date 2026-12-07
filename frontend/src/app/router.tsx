import { createBrowserRouter, Navigate } from 'react-router'
import { AdminLayout } from '../layouts/AdminLayout'
import { KioskLayout } from '../layouts/KioskLayout'
import { DashboardPage } from '../features/dashboard/DashboardPage'
import { KioskHomePage } from '../features/kiosk/KioskHomePage'

export const router = createBrowserRouter([
  { path: '/', element: <Navigate to="/admin" replace /> },
  { path: '/admin', element: <AdminLayout />, children: [{ index: true, element: <DashboardPage /> }] },
  { path: '/kiosk', element: <KioskLayout />, children: [{ index: true, element: <KioskHomePage /> }] },
])
