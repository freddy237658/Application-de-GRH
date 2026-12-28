import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { Field } from '../../components/ui/Field'
import { Btn, Card, ErrorBox, PageHeader } from '../../components/ui/kit'
import { ApiError, fieldErrors, post, put } from '../../services/api/client'
import type { CurrentUser } from '../../types/auth'
import { PASSWORD_HINT, newPassword } from '../auth/passwordRules'
import { sessionKey, useSession } from '../auth/useSession'
import { formatDate } from '../../lib/format'

function Notice({ children }: { children: string }) {
  return <p role="status" className="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{children}</p>
}

export function ProfilePage() {
  const { data: session } = useSession()
  if (!session) return null
  return (
    <>
      <PageHeader title="Mon compte" description={`${session.user.role_label} · ${session.organization?.name ?? 'INNOVTECH'}`} />
      <div className="grid max-w-5xl gap-6 lg:grid-cols-2">
        <ProfileForm user={session.user} />
        <PasswordForm user={session.user} />
        <OtherDevices />
      </div>
    </>
  )
}

function ProfileForm({ user }: { user: CurrentUser }) {
  const client = useQueryClient()
  const [email, setEmail] = useState(user.email)
  const save = useMutation({
    mutationFn: (input: Record<string, string>) => put<{ message: string; user: CurrentUser }>('/auth/profile', input),
    onSuccess: () => client.invalidateQueries({ queryKey: sessionKey }),
  })
  const errors = fieldErrors(save.error)
  const emailChanges = email.trim().toLowerCase() !== user.email

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    save.mutate({ name: String(f.get('name')), email, current_password: String(f.get('current_password') ?? '') })
  }

  return (
    <Card className="p-5">
      <form onSubmit={onSubmit} className="space-y-4">
        <h2 className="font-semibold text-slate-900">Profil</h2>
        {save.isSuccess && <Notice>{save.data.message}</Notice>}
        <Field label="Nom" name="name" defaultValue={user.name} required error={errors.name} />
        <Field label="E-mail" name="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required error={errors.email} />
        {emailChanges && (
          <>
            <Field label="Mot de passe actuel" name="current_password" type="password" autoComplete="current-password" error={errors.current_password} />
            <p className="-mt-2 text-xs text-slate-500">Un lien de confirmation sera envoyé à la nouvelle adresse. L’espace admin reste bloqué jusqu’à sa confirmation.</p>
          </>
        )}
        <Btn type="submit" loading={save.isPending}>Enregistrer</Btn>
      </form>
    </Card>
  )
}

function PasswordForm({ user }: { user: CurrentUser }) {
  const [local, setLocal] = useState<Record<string, string>>({})
  const change = useMutation({ mutationFn: (input: Record<string, string>) => put<{ message: string }>('/auth/password', input) })
  const errors = { ...fieldErrors(change.error), ...local }

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const form = e.currentTarget
    const f = new FormData(form)
    const values = Object.fromEntries(['current_password', 'password', 'password_confirmation'].map((k) => [k, String(f.get(k) ?? '')]))
    const check = newPassword.safeParse(values.password)
    const next: Record<string, string> = {}
    if (!check.success) next.password = check.error.issues[0].message
    else if (values.password !== values.password_confirmation) next.password_confirmation = 'Les deux mots de passe diffèrent.'
    setLocal(next)
    if (Object.keys(next).length) return
    change.mutate(values, { onSuccess: () => form.reset() })
  }

  return (
    <Card className="p-5">
      <form onSubmit={onSubmit} noValidate className="space-y-4">
        <h2 className="font-semibold text-slate-900">Mot de passe</h2>
        {user.password_changed_at && <p className="text-xs text-slate-500">Modifié le {formatDate(user.password_changed_at)}</p>}
        {change.isSuccess && <Notice>{change.data.message}</Notice>}
        <Field label="Mot de passe actuel" name="current_password" type="password" autoComplete="current-password" error={errors.current_password} />
        <Field label="Nouveau mot de passe" name="password" type="password" autoComplete="new-password" error={errors.password} />
        <p className="-mt-2 text-xs text-slate-500">{PASSWORD_HINT}</p>
        <Field label="Confirmer le nouveau mot de passe" name="password_confirmation" type="password" autoComplete="new-password" error={errors.password_confirmation} />
        <Btn type="submit" loading={change.isPending}>Changer le mot de passe</Btn>
      </form>
    </Card>
  )
}

function OtherDevices() {
  const close = useMutation({ mutationFn: (password: string) => post<{ message: string }>('/auth/logout-other-devices', { password }) })
  const errors = fieldErrors(close.error)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const form = e.currentTarget
    close.mutate(String(new FormData(form).get('password')), { onSuccess: () => form.reset() })
  }

  return (
    <Card className="p-5">
      <form onSubmit={onSubmit} className="space-y-4">
        <h2 className="font-semibold text-slate-900">Autres appareils</h2>
        <p className="text-sm text-slate-600">Déconnectez votre compte de tous les autres navigateurs, par exemple après une connexion sur un ordinateur partagé.</p>
        {close.isSuccess && <Notice>{close.data.message}</Notice>}
        {close.isError && !errors.password && <ErrorBox>{close.error instanceof ApiError ? close.error.message : 'Action impossible.'}</ErrorBox>}
        <Field label="Mot de passe" name="password" type="password" autoComplete="current-password" required error={errors.password} />
        <Btn type="submit" variant="secondary" loading={close.isPending}>Déconnecter les autres appareils</Btn>
      </form>
    </Card>
  )
}
