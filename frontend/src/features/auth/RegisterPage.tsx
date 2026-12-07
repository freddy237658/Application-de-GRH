import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { Link, Navigate, useNavigate } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button'
import { Field } from '../../components/ui/Field'
import { ApiError, fieldErrors, post } from '../../services/api/client'
import type { Session } from '../../types/auth'
import { PASSWORD_HINT, mismatch, newPassword, samePasswords } from './passwordRules'
import { sessionKey, useAuthConfig, useSession } from './useSession'

const schema = z
  .object({
    organization_name: z.string().trim().min(2, 'Saisissez le nom de votre entreprise.').max(150),
    name: z.string().trim().min(2, 'Saisissez votre nom.').max(150),
    email: z.string().trim().min(1, 'Saisissez votre e-mail.').email('Adresse e-mail invalide.'),
    password: newPassword,
    password_confirmation: z.string(),
    accept_terms: z.boolean().refine((v) => v, 'Vous devez accepter les conditions d’utilisation.'),
  })
  .refine(samePasswords, mismatch)
type Values = z.infer<typeof schema>

/** Inscription d'une organisation et de son administrateur (si INNOVTECH l'a ouverte). */
export function RegisterPage() {
  const config = useAuthConfig()
  const session = useSession()
  const client = useQueryClient()
  const navigate = useNavigate()
  const registerMutation = useMutation({
    mutationFn: (values: Values) => post<Session>('/auth/register', values),
    onSuccess: (s) => {
      client.setQueryData(sessionKey, s)
      navigate('/admin', { replace: true })
    },
  })
  const { register, handleSubmit, formState: { errors } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { organization_name: '', name: '', email: '', password: '', password_confirmation: '', accept_terms: false },
  })

  if (session.data) return <Navigate to="/admin" replace />
  if (config.isPending) return null
  if (!config.data?.self_registration) {
    return (
      <div className="space-y-3">
        <h1 className="text-lg font-semibold text-slate-900">Inscription fermée</h1>
        <p className="text-sm text-slate-700">Les espaces INNOVPOINTAGE sont ouverts par INNOVTECH. Contactez-nous pour créer le vôtre, ou demandez une invitation à l’administrateur de votre entreprise.</p>
        <Link to="/login" className="text-sm text-brand-700 hover:underline">Retour à la connexion</Link>
      </div>
    )
  }

  const server = fieldErrors(registerMutation.error)
  const general = registerMutation.error instanceof ApiError && Object.keys(server).length === 0
    ? registerMutation.error.status === 429 ? 'Trop de tentatives. Réessayez plus tard.' : registerMutation.error.message
    : registerMutation.error && !(registerMutation.error instanceof ApiError) ? 'Inscription impossible. Vérifiez votre réseau.' : null

  return (
    <form onSubmit={handleSubmit((v) => registerMutation.mutate(v))} noValidate className="space-y-4">
      <div>
        <h1 className="text-lg font-semibold text-slate-900">Créer votre espace</h1>
        <p className="text-sm text-slate-600">Vous serez l’administrateur de votre organisation.</p>
      </div>
      {general && <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{general}</p>}
      <Field label="Nom de l’entreprise" autoComplete="organization" error={errors.organization_name?.message ?? server.organization_name} {...register('organization_name')} />
      <Field label="Votre nom" autoComplete="name" error={errors.name?.message ?? server.name} {...register('name')} />
      <Field label="E-mail professionnel" type="email" autoComplete="email" error={errors.email?.message ?? server.email} {...register('email')} />
      <Field label="Mot de passe" type="password" autoComplete="new-password" error={errors.password?.message ?? server.password} {...register('password')} />
      <p className="-mt-2 text-xs text-slate-500">{PASSWORD_HINT}</p>
      <Field label="Confirmer le mot de passe" type="password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
      <div>
        <label className="flex items-start gap-2 text-sm text-slate-700">
          <input type="checkbox" className="mt-0.5 size-4 rounded border-slate-300" {...register('accept_terms')} />
          J’accepte les conditions d’utilisation et le traitement des données de pointage de mes employés.
        </label>
        {(errors.accept_terms?.message ?? server.accept_terms) && <p className="mt-1 text-sm text-red-700">{errors.accept_terms?.message ?? server.accept_terms}</p>}
      </div>
      <Button type="submit" loading={registerMutation.isPending}>Créer mon espace</Button>
      <p className="text-center text-sm text-slate-600">Déjà un compte ? <Link to="/login" className="text-brand-700 hover:underline">Se connecter</Link></p>
    </form>
  )
}
