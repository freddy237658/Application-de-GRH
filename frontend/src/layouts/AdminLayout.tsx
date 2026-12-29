import { Download, LogOut, WifiOff } from 'lucide-react'
import { useInstallPrompt, useManifestFor, useOnline } from '../pwa/install'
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
  useManifestFor('admin')
  const { canInstall, install } = useInstallPrompt()
  const online = useOnline()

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
        {canInstall && (
          <button type="button" onClick={() => void install()}
            className="mb-3 flex w-full items-center gap-2 rounded-md bg-white/10 px-3 py-2 text-left text-sm hover:bg-white/20">
            <Download className="size-4 shrink-0" aria-hidden />
            <span>Installer l’application<span className="block text-xs text-blue-200">Icône sur le bureau, fenêtre à part</span></span>
          </button>
        )}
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
      <main className="flex-1 p-8">
        {!online && (
          <p role="alert" className="mb-6 flex items-center gap-2 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <WifiOff className="size-4 shrink-0" aria-hidden /> Hors connexion : les données affichées peuvent être anciennes, et aucune modification ne peut être enregistrée avant le retour d’Internet.
          </p>
        )}
        <Outlet />
      </main>
    </div>
  )
}
