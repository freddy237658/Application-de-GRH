import { zodResolver } from '@hookform/resolvers/zod'
import { ShieldCheck } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { Link, Navigate, useLocation, useNavigate } from 'react-router'
import { z } from 'zod'
import { ApiError } from '../../services/api/client'
import { usePlatformLogin, usePlatformSession } from './api'
import { platformPath } from './paths'

const schema = z.object({
  email: z.string().trim().min(1, 'Saisissez votre e-mail.').email('Adresse e-mail invalide.'),
  password: z.string().min(1, 'Saisissez votre mot de passe.'),
})
type Values = z.infer<typeof schema>

const input = 'block w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-white placeholder-slate-500 focus:border-sky-400 focus:ring-2 focus:ring-sky-400/30 focus:outline-none aria-invalid:border-red-500'

/** Connexion de l'équipe INNOVTECH, sur une adresse distincte de celle des entreprises. */
export function PlatformLoginPage() {
  const session = usePlatformSession()
  const login = usePlatformLogin()
  const navigate = useNavigate()
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from ?? platformPath.base
  const { register, handleSubmit, formState: { errors } } = useForm<Values>({ resolver: zodResolver(schema), defaultValues: { email: '', password: '' } })

  if (session.data && session.data !== 'forbidden') return <Navigate to={from} replace />

  const onSubmit = handleSubmit((values) => login.mutate(values, { onSuccess: () => navigate(from, { replace: true }) }))
  const serverError = login.error instanceof ApiError
    ? login.error.status === 429 ? 'Trop de tentatives. Réessayez dans quelques minutes.' : login.error.message
    : login.error ? 'Connexion impossible. Vérifiez votre réseau.' : null

  return (
    <div className="flex min-h-full items-center justify-center bg-slate-950 bg-[radial-gradient(ellipse_at_top,_rgba(14,165,233,0.15),_transparent_60%)] p-4">
      <div className="w-full max-w-sm">
        <div className="mb-6 text-center">
          <span className="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-sky-500/10 text-sky-400 ring-1 ring-sky-400/30"><ShieldCheck className="size-6" aria-hidden /></span>
          <p className="text-xl font-semibold tracking-wide text-white">INNOVTECH</p>
          <p className="text-sm text-slate-400">Console de la plateforme INNOVPOINTAGE</p>
        </div>
        <form onSubmit={onSubmit} noValidate className="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-6 shadow-2xl">
          <h1 className="text-lg font-semibold text-white">Connexion superadministrateur</h1>
          {serverError && <p role="alert" className="rounded-md bg-red-500/10 px-3 py-2 text-sm text-red-300">{serverError}</p>}
          <div className="space-y-1">
            <label htmlFor="email" className="block text-sm font-medium text-slate-300">E-mail</label>
            <input id="email" type="email" autoComplete="username" aria-invalid={errors.email ? true : undefined} className={input} {...register('email')} />
            {errors.email && <p className="text-sm text-red-400">{errors.email.message}</p>}
          </div>
          <div className="space-y-1">
            <label htmlFor="password" className="block text-sm font-medium text-slate-300">Mot de passe</label>
            <input id="password" type="password" autoComplete="current-password" aria-invalid={errors.password ? true : undefined} className={input} {...register('password')} />
            {errors.password && <p className="text-sm text-red-400">{errors.password.message}</p>}
          </div>
          <button type="submit" disabled={login.isPending} className="w-full rounded-md bg-sky-500 px-4 py-2.5 font-medium text-slate-950 hover:bg-sky-400 disabled:opacity-60">
            {login.isPending ? 'Connexion…' : 'Se connecter'}
          </button>
          <p className="text-center text-sm"><Link to="/forgot-password" className="text-sky-400 hover:underline">Mot de passe oublié ?</Link></p>
        </form>
        <p className="mt-4 text-center text-xs text-slate-500">
          Accès réservé à l’équipe INNOVTECH. Vous êtes une entreprise ? <Link to="/login" className="text-slate-300 hover:underline">Connexion entreprise</Link>
        </p>
      </div>
    </div>
  )
}
