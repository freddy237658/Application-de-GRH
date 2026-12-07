import { Outlet } from 'react-router'

export function AuthLayout() {
  return (
    <div className="flex min-h-full items-center justify-center bg-brand-50 p-4">
      <div className="w-full max-w-sm">
        <div className="mb-6 text-center">
          <p className="text-2xl font-semibold text-brand-900">INNOVPOINTAGE</p>
          <p className="text-sm text-slate-600">Gestion des présences</p>
        </div>
        <div className="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
          <Outlet />
        </div>
      </div>
    </div>
  )
}
