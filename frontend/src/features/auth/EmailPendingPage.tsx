import { useMutation } from '@tanstack/react-query'
import { MailCheck } from 'lucide-react'
import { useNavigate } from 'react-router'
import { ApiError, post } from '../../services/api/client'
import { useLogout, useSession } from './useSession'

/** Affichée à la place de l'espace admin tant que l'adresse n'est pas confirmée. */
export function EmailPendingPage() {
  const { data } = useSession()
  const logout = useLogout()
  const navigate = useNavigate()
  const resend = useMutation({ mutationFn: () => post<{ message: string }>('/auth/email/verification-notification') })

  return (
    <div className="flex min-h-full items-center justify-center bg-brand-50 p-4">
      <div className="w-full max-w-md space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <MailCheck className="size-8 text-brand-700" aria-hidden />
        <h1 className="text-lg font-semibold text-slate-900">Confirmez votre adresse e-mail</h1>
        <p className="text-sm text-slate-700">
          Nous avons envoyé un lien à <strong>{data?.user.email}</strong>. Ouvrez-le pour accéder à votre espace.
          Pensez à regarder dans les courriers indésirables.
        </p>
        {resend.isSuccess && <p role="status" className="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{resend.data.message}</p>}
        {resend.isError && (
          <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
            {resend.error instanceof ApiError && resend.error.status === 429 ? 'Patientez quelques minutes avant un nouvel envoi.' : 'Envoi impossible.'}
          </p>
        )}
        <div className="flex flex-wrap gap-3">
          <button type="button" onClick={() => resend.mutate()} disabled={resend.isPending} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-900 disabled:opacity-60">
            Renvoyer le lien
          </button>
          <button type="button" onClick={() => logout.mutate(undefined, { onSettled: () => navigate('/login') })} className="rounded-md border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
            Se déconnecter
          </button>
        </div>
      </div>
    </div>
  )
}
