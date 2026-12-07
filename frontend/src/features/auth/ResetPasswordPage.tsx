import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { Link, useSearchParams } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button'
import { Field } from '../../components/ui/Field'
import { ApiError, post } from '../../services/api/client'

const schema = z
  .object({
    password: z.string().min(10, '10 caractères minimum.').regex(/[A-Za-z]/, 'Au moins une lettre.').regex(/\d/, 'Au moins un chiffre.'),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Les deux mots de passe diffèrent.' })
type Values = z.infer<typeof schema>

export function ResetPasswordPage() {
  const [params] = useSearchParams()
  const reset = useMutation({
    mutationFn: (values: Values) => post<{ message: string }>('/auth/reset-password', { ...values, token: params.get('token'), email: params.get('email') }),
  })
  const { register, handleSubmit, formState: { errors } } = useForm<Values>({ resolver: zodResolver(schema) })

  if (reset.isSuccess) {
    return (
      <div className="space-y-4">
        <h1 className="text-lg font-semibold text-slate-900">Mot de passe modifié</h1>
        <p className="text-sm text-slate-700">{reset.data.message}</p>
        <Link to="/login" className="text-sm text-brand-700 hover:underline">Se connecter</Link>
      </div>
    )
  }

  return (
    <form onSubmit={handleSubmit((v) => reset.mutate(v))} noValidate className="space-y-4">
      <h1 className="text-lg font-semibold text-slate-900">Nouveau mot de passe</h1>
      {reset.error && <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{reset.error instanceof ApiError ? reset.error.message : 'Erreur inattendue.'}</p>}
      <Field label="Nouveau mot de passe" type="password" autoComplete="new-password" error={errors.password?.message} {...register('password')} />
      <Field label="Confirmer le mot de passe" type="password" autoComplete="new-password" error={errors.password_confirmation?.message} {...register('password_confirmation')} />
      <Button type="submit" loading={reset.isPending}>Enregistrer</Button>
    </form>
  )
}
