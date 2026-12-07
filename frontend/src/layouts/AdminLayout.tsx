import { Outlet, NavLink } from 'react-router'

export function AdminLayout() {
  return (
    <div className="flex min-h-full bg-slate-50">
      <aside className="w-60 bg-brand-900 p-4 text-white">
        <p className="text-lg font-semibold">INNOVPOINTAGE</p>
        <p className="mb-6 text-xs text-blue-200">Administration RH</p>
        <nav className="space-y-1 text-sm">
          <NavLink to="/admin" end className="block rounded px-2 py-1.5 hover:bg-brand-700">Tableau de bord</NavLink>
          <NavLink to="/kiosk" className="block rounded px-2 py-1.5 hover:bg-brand-700">Ouvrir le kiosque</NavLink>
        </nav>
      </aside>
      <main className="flex-1 p-8"><Outlet /></main>
    </div>
  )
}
