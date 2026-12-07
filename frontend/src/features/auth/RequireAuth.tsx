import type { ReactNode } from 'react'
import { Loader2 } from 'lucide-react'
import { Navigate, useLocation } from 'react-router'
import { EmailPendingPage } from './EmailPendingPage'
import { useSession } from './useSession'

/** Protège l'espace administration : redirige vers la connexion si nécessaire. */
export function RequireAuth({ children }: { children: ReactNode }) {
  const session = useSession()
  const location = useLocation()

  if (session.isPending) {
    return <div className="flex min-h-full items-center justify-center"><Loader2 className="size-6 animate-spin text-brand-700" aria-label="Chargement" /></div>
  }
  if (!session.data) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />
  }
  if (!session.data.user.email_verified) {
    return <EmailPendingPage />
  }
  return children
}
