import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button'
import { Field } from '../../components/ui/Field'
import { post } from '../../services/api/client'

const schema = z.object({ email: z.string().trim().email('Adresse e-mail invalide.') })
type Values = z.infer<typeof schema>

export function ForgotPasswordPage() {
  const request = useMutation({ mutationFn: (values: Values) => post<{ message: string }>('/auth/forgot-password', values) })
  const { register, handleSubmit, formState: { errors } } = useForm<Values>({ resolver: zodResolver(schema) })

  if (request.isSuccess) {
    return (
      <div className="space-y-4">
        <h1 className="text-lg font-semibold text-slate-900">Vérifiez vos e-mails</h1>
        <p className="text-sm text-slate-700">{request.data.message}</p>
        <Link to="/login" className="text-sm text-brand-700 hover:underline">Retour à la connexion</Link>
      </div>
    )
  }

  return (
    <form onSubmit={handleSubmit((v) => request.mutate(v))} noValidate className="space-y-4">
      <h1 className="text-lg font-semibold text-slate-900">Mot de passe oublié</h1>
      <p className="text-sm text-slate-600">Saisissez l'adresse de votre compte : vous recevrez un lien pour choisir un nouveau mot de passe.</p>
      {request.isError && <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">Envoi impossible pour le moment. Réessayez plus tard.</p>}
      <Field label="E-mail" type="email" autoComplete="username" error={errors.email?.message} {...register('email')} />
      <Button type="submit" loading={request.isPending}>Envoyer le lien</Button>
      <p className="text-center text-sm"><Link to="/login" className="text-brand-700 hover:underline">Retour à la connexion</Link></p>
    </form>
  )
}
