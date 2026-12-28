import { Building2, LayoutDashboard, LogOut, ShieldCheck, UserCog } from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router'
import { usePlatformLogout, usePlatformSession } from './api'
import { platformPath } from './paths'

const nav = [
  { to: platformPath.base, label: 'Tableau de bord', icon: LayoutDashboard, end: true },
  { to: platformPath.organizations, label: 'Organisations', icon: Building2, end: false },
  { to: platformPath.account, label: 'Mon compte', icon: UserCog, end: false },
]

export function PlatformLayout() {
  const { data } = usePlatformSession()
  const user = data && data !== 'forbidden' ? data.user : null
  const logout = usePlatformLogout()
  const navigate = useNavigate()

  return (
    <div className="flex min-h-full bg-slate-100">
      <aside className="flex w-64 flex-col bg-slate-950 p-4 text-slate-200">
        <div className="mb-8 flex items-center gap-2">
          <span className="flex size-9 items-center justify-center rounded-lg bg-sky-500/10 text-sky-400 ring-1 ring-sky-400/30"><ShieldCheck className="size-5" aria-hidden /></span>
          <div>
            <p className="font-semibold tracking-wide text-white">INNOVTECH</p>
            <p className="text-xs text-slate-400">Console plateforme</p>
          </div>
        </div>
        <nav className="flex-1 space-y-1 text-sm">
          {nav.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} className="flex items-center gap-2 rounded-md px-2.5 py-2 text-slate-300 hover:bg-slate-800 hover:text-white aria-[current=page]:bg-sky-500/15 aria-[current=page]:text-sky-300">
              <Icon className="size-4" aria-hidden /> {label}
            </NavLink>
          ))}
        </nav>
        <div className="border-t border-slate-800 pt-3 text-sm">
          <p className="truncate font-medium text-white">{user?.name}</p>
          <p className="mb-2 truncate text-xs text-slate-400">{user?.email}</p>
          <button type="button" onClick={() => logout.mutate(undefined, { onSettled: () => navigate(platformPath.login) })} className="flex items-center gap-2 text-slate-400 hover:text-white">
            <LogOut className="size-4" aria-hidden /> Se déconnecter
          </button>
        </div>
      </aside>
      <main className="flex-1 p-8"><Outlet /></main>
    </div>
  )
}
