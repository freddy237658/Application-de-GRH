import type { ReactNode } from 'react'
import { Loader2, ShieldAlert } from 'lucide-react'
import { Navigate, useLocation } from 'react-router'
import { Btn } from '../../components/ui/kit'
import { usePlatformLogout, usePlatformSession } from './api'
import { platformPath } from './paths'

/** Protège l'espace INNOVTECH : réservé aux superadministrateurs. */
export function RequirePlatform({ children }: { children: ReactNode }) {
  const session = usePlatformSession()
  const logout = usePlatformLogout()
  const location = useLocation()

  if (session.isPending) {
    return <div className="flex min-h-full items-center justify-center bg-slate-950"><Loader2 className="size-6 animate-spin text-sky-400" aria-label="Chargement" /></div>
  }
  if (session.data === 'forbidden') {
    return (
      <div className="flex min-h-full items-center justify-center bg-slate-950 p-4">
        <div className="max-w-md rounded-xl border border-slate-800 bg-slate-900 p-6 text-center text-slate-200">
          <ShieldAlert className="mx-auto mb-3 size-8 text-amber-400" aria-hidden />
          <h1 className="text-lg font-semibold text-white">Espace réservé à l’équipe INNOVTECH</h1>
          <p className="mt-2 text-sm text-slate-400">Vous êtes connecté avec un compte d’entreprise. Déconnectez-vous pour utiliser un compte superadministrateur.</p>
          <Btn className="mt-5" loading={logout.isPending} onClick={() => logout.mutate()}>Se déconnecter</Btn>
        </div>
      </div>
    )
  }
  if (!session.data) {
    return <Navigate to={platformPath.login} replace state={{ from: location.pathname }} />
  }
  return children
}
