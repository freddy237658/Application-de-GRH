import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'
import { Link, Navigate, useLocation, useNavigate } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button'
import { Field } from '../../components/ui/Field'
import { ApiError } from '../../services/api/client'
import { useAuthConfig, useLogin, useSession } from './useSession'

const schema = z.object({
  email: z.string().trim().min(1, 'Saisissez votre e-mail.').email('Adresse e-mail invalide.'),
  password: z.string().min(1, 'Saisissez votre mot de passe.'),
  remember: z.boolean(),
})
type Values = z.infer<typeof schema>

export function LoginPage() {
  const session = useSession()
  const login = useLogin()
  const config = useAuthConfig()
  const navigate = useNavigate()
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from ?? '/admin'

  const { register, handleSubmit, formState: { errors } } = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: { email: '', password: '', remember: false },
  })

  if (session.data) return <Navigate to={from} replace />

  const onSubmit = handleSubmit((values) => login.mutate(values, { onSuccess: () => navigate(from, { replace: true }) }))

  const serverError = login.error instanceof ApiError
    ? login.error.status === 429 ? 'Trop de tentatives. Réessayez dans une minute.' : login.error.message
    : login.error ? 'Connexion impossible. Vérifiez votre réseau.' : null

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-4">
      <h1 className="text-lg font-semibold text-slate-900">Connexion</h1>
      {serverError && <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{serverError}</p>}
      <Field label="E-mail" type="email" autoComplete="username" error={errors.email?.message} {...register('email')} />
      <Field label="Mot de passe" type="password" autoComplete="current-password" error={errors.password?.message} {...register('password')} />
      <label className="flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" className="size-4 rounded border-slate-300" {...register('remember')} />
        Rester connecté
      </label>
      <Button type="submit" loading={login.isPending}>Se connecter</Button>
      <p className="text-center text-sm"><Link to="/forgot-password" className="text-brand-700 hover:underline">Mot de passe oublié ?</Link></p>
      {config.data?.self_registration && (
        <p className="border-t border-slate-100 pt-4 text-center text-sm text-slate-600">
          Nouvelle entreprise ? <Link to="/register" className="font-medium text-brand-700 hover:underline">Créer votre espace</Link>
        </p>
      )}
    </form>
  )
}
