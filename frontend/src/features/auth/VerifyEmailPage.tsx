import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { Loader2 } from 'lucide-react'
import { Link, useSearchParams } from 'react-router'
import { ApiError, post } from '../../services/api/client'
import { sessionKey } from './useSession'

/** Page ouverte depuis le lien de confirmation reçu par e-mail. */
export function VerifyEmailPage() {
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const client = useQueryClient()
  const verify = useMutation({
    mutationFn: () => post<{ message: string }>('/auth/verify-email', { token }),
    onSuccess: () => client.invalidateQueries({ queryKey: sessionKey }),
  })
  const started = useRef(false)

  useEffect(() => {
    if (!started.current && token) {
      started.current = true
      verify.mutate()
    }
  }, [token, verify])

  if (!token || verify.isError) {
    const message = verify.error instanceof ApiError ? verify.error.message : 'Lien de confirmation invalide.'
    return (
      <div className="space-y-3">
        <h1 className="text-lg font-semibold text-slate-900">Confirmation impossible</h1>
        <p role="alert" className="text-sm text-slate-700">{message}</p>
        <Link to="/admin" className="text-sm text-brand-700 hover:underline">Aller à mon espace</Link>
      </div>
    )
  }
  if (verify.isSuccess) {
    return (
      <div className="space-y-3">
        <h1 className="text-lg font-semibold text-slate-900">Adresse confirmée</h1>
        <p className="text-sm text-slate-700">Votre adresse e-mail est confirmée.</p>
        <Link to="/admin" className="text-sm text-brand-700 hover:underline">Accéder à mon espace</Link>
      </div>
    )
  }
  return <p className="flex items-center gap-2 text-sm text-slate-600"><Loader2 className="size-4 animate-spin" /> Confirmation en cours…</p>
}
