import { LogOut } from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { useLogout, useSession } from '../features/auth/useSession'

const nav: [string, string][] = [
  ['/admin', 'Tableau de bord'],
  ['/admin/presence', 'Présence en direct'],
  ['/admin/attendance', 'Pointages'],
  ['/admin/punctuality', 'Retards et départs'],
  ['/admin/anomalies', 'Anomalies'],
  ['/admin/justifications', 'Justifications'],
  ['/admin/employees', 'Employés'],
  ['/admin/departments', 'Départements'],
  ['/admin/schedules', 'Horaires'],
  ['/admin/badges', 'Badges QR'],
  ['/admin/devices', 'Kiosques'],
  ['/admin/synchronisations', 'Synchronisations'],
  ['/admin/users', 'Utilisateurs'],
  ['/admin/settings', 'Paramètres'],
]

export function AdminLayout() {
  const { data: session } = useSession()
  const logout = useLogout()
  const navigate = useNavigate()

  return (
    <div className="flex min-h-full bg-slate-50">
      <aside className="flex w-60 flex-col bg-brand-900 p-4 text-white">
        <p className="text-lg font-semibold">INNOVPOINTAGE</p>
        <p className="mb-6 truncate text-xs text-blue-200">{session?.organization?.name}</p>
        <nav className="flex-1 space-y-1 text-sm">
          {nav.map(([to, label]) => (
            <NavLink key={to} to={to} end={to === '/admin'} className="block rounded px-2 py-1.5 hover:bg-brand-700 aria-[current=page]:bg-brand-700">{label}</NavLink>
          ))}
          <NavLink to="/kiosk" className="mt-4 block rounded px-2 py-1.5 text-blue-200 hover:bg-brand-700">Ouvrir le kiosque</NavLink>
        </nav>
        <div className="border-t border-white/20 pt-3 text-sm">
          <NavLink to="/admin/profile" className="block rounded hover:text-blue-100">
            <p className="truncate font-medium">{session?.user.name}</p>
            <p className="mb-2 text-xs text-blue-200">{session?.user.role_label} · Mon compte</p>
          </NavLink>
          <button
            type="button"
            onClick={() => logout.mutate(undefined, { onSettled: () => navigate('/login') })}
            className="flex items-center gap-2 text-blue-100 hover:text-white"
          >
            <LogOut className="size-4" aria-hidden /> Se déconnecter
          </button>
        </div>
      </aside>
      <main className="flex-1 p-8"><Outlet /></main>
    </div>
  )
}
