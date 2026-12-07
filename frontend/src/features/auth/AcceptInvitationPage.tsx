import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button'
import { Field } from '../../components/ui/Field'
import { ApiError, api, fieldErrors, post } from '../../services/api/client'
import type { Session } from '../../types/auth'
import { PASSWORD_HINT, mismatch, newPassword, samePasswords } from './passwordRules'
import { sessionKey } from './useSession'

type Invitation = { name: string; email: string; role_label: string; organization: string }

const schema = z
  .object({ name: z.string().trim().min(2, 'Saisissez votre nom.').max(150), password: newPassword, password_confirmation: z.string() })
  .refine(samePasswords, mismatch)
type Values = z.infer<typeof schema>

/** Activation d'un compte invité par un administrateur. */
export function AcceptInvitationPage() {
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const navigate = useNavigate()
  const client = useQueryClient()
  const invitation = useQuery({
    queryKey: ['invitation', token],
    queryFn: () => api<Invitation>(`/auth/invitations/${encodeURIComponent(token)}`),
    enabled: token.length > 0,
    retry: false,
  })
  const accept = useMutation({
    mutationFn: (values: Values) => post<Session>('/auth/invitations/accept', { ...values, token }),
    onSuccess: (s) => {
      client.setQueryData(sessionKey, s)
      navigate('/admin', { replace: true })
    },
  })
  const { register, handleSubmit, formState: { errors } } = useForm<Values>({
    resolver: zodResolver(schema),
    values: { name: invitation.data?.name ?? '', password: '', password_confirmation: '' },
  })

  if (!token || invitation.isError) {
    return (
      <div className="space-y-3">
        <h1 className="text-lg font-semibold text-slate-900">Invitation invalide</h1>
        <p role="alert" className="text-sm text-slate-700">
          {invitation.error instanceof ApiError ? invitation.error.message : 'Ce lien d’invitation est incomplet.'}
        </p>
        <Link to="/login" className="text-sm text-brand-700 hover:underline">Aller à la connexion</Link>
      </div>
    )
  }
  if (invitation.isPending) return <p className="text-sm text-slate-600">Vérification de l’invitation…</p>

  const server = fieldErrors(accept.error)
  return (
    <form onSubmit={handleSubmit((v) => accept.mutate(v))} noValidate className="space-y-4">
      <div>
        <h1 className="text-lg font-semibold text-slate-900">Activer votre compte</h1>
        <p className="text-sm text-slate-600">
          {invitation.data.organization} · {invitation.data.role_label}<br />{invitation.data.email}
        </p>
      </div>
      {accept.error && Object.keys(server).length === 0 && (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{accept.error instanceof ApiError ? accept.error.message : 'Activation impossible.'}</p>
      )}
      <Field label="Votre nom" autoComplete="name" error={errors.name?.message ?? server.name} {...register('name')} />
      <Field label="Choisissez un mot de passe" type="password" autoComplete="new-password" error={errors.password?.message ?? server.password} {...register('password')} />
      <p className="-mt-2 text-xs text-slate-500">{PASSWORD_HINT}</p>
      <Field label="Confirmer le mot de passe" type="password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
      <Button type="submit" loading={accept.isPending}>Activer mon compte</Button>
    </form>
  )
}
