import { Outlet } from 'react-router'

export function KioskLayout() {
  return (
    <div className="flex min-h-full flex-col bg-brand-900 text-white">
      <Outlet />
    </div>
  )
}
