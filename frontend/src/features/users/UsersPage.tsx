import { useState, type FormEvent } from 'react'
import { UserPlus } from 'lucide-react'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Loading, PageHeader, Pagination, Select, Table } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import type { CurrentUser } from '../../types/auth'
import { formatDate } from '../../lib/format'
import { useSession } from '../auth/useSession'
import { useAccountAction, useAccounts, useSaveAccount } from './api'

const statusStyle: Record<CurrentUser['status'], string> = {
  active: 'bg-green-50 text-green-800',
  invited: 'bg-amber-50 text-amber-800',
  disabled: 'bg-slate-100 text-slate-600',
}

export function UsersPage() {
  const { data: session } = useSession()
  const isAdmin = session?.user.role === 'org_admin'
  const [q, setQ] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<CurrentUser | 'new' | null>(null)
  const list = useAccounts({ q, status, page })
  const action = useAccountAction()

  return (
    <>
      <PageHeader
        title="Utilisateurs"
        description="Comptes administrateur et RH de votre organisation. Les employés pointent avec leur badge et n’ont pas de compte."
        actions={isAdmin && <Btn onClick={() => setEditing('new')}><UserPlus className="size-4" /> Inviter un utilisateur</Btn>}
      />
      <div className="mb-4 flex flex-wrap gap-3">
        <input type="search" placeholder="Rechercher par nom ou e-mail" aria-label="Rechercher un utilisateur" value={q}
          onChange={(e) => { setQ(e.target.value); setPage(1) }} className="w-full max-w-sm rounded-md border border-slate-300 px-3 py-2 text-sm" />
        <select aria-label="Filtrer par statut" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 px-3 py-2 text-sm">
          <option value="">Tous les statuts</option>
          <option value="active">Actifs</option>
          <option value="invited">Invitations en attente</option>
          <option value="disabled">Désactivés</option>
        </select>
      </div>
      {action.isSuccess && action.data.message && <p role="status" className="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{action.data.message}</p>}
      {action.isError && <div className="mb-4"><ErrorBox>{action.error instanceof ApiError ? action.error.message : 'Action impossible.'}</ErrorBox></div>}
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les utilisateurs.</ErrorBox> : (
        <>
          <Table head={['Nom', 'E-mail', 'Rôle', 'Statut', 'Dernière connexion', '']} empty={list.data.data.length === 0}>
            {list.data.data.map((u) => {
              const self = u.id === session?.user.id
              return (
                <tr key={u.id} className="hover:bg-slate-50">
                  <td className="px-4 py-3 font-medium text-slate-900">{u.name}{self && <span className="ml-2 text-xs text-slate-400">(vous)</span>}</td>
                  <td className="px-4 py-3 text-slate-600">{u.email}</td>
                  <td className="px-4 py-3">{u.role_label}</td>
                  <td className="px-4 py-3"><span className={`rounded-full px-2 py-0.5 text-xs font-medium ${statusStyle[u.status]}`}>{u.status_label}</span></td>
                  <td className="px-4 py-3 text-slate-600">{u.last_login_at ? formatDate(u.last_login_at) : '—'}</td>
                  <td className="space-x-3 px-4 py-3 text-right whitespace-nowrap">
                    {isAdmin && !self && (
                      <>
                        <button type="button" className="text-brand-700 hover:underline" onClick={() => setEditing(u)}>Modifier</button>
                        {u.status === 'invited' && (
                          <button type="button" className="text-brand-700 hover:underline" onClick={() => action.mutate({ id: u.id, action: 'resend-invitation' })}>Renvoyer l’invitation</button>
                        )}
                        {u.status === 'disabled'
                          ? <button type="button" className="text-brand-700 hover:underline" onClick={() => action.mutate({ id: u.id, action: 'activate' })}>Réactiver</button>
                          : <button type="button" className="text-red-700 hover:underline" onClick={() => { if (window.confirm(`Désactiver le compte de ${u.name} ? La personne ne pourra plus se connecter.`)) action.mutate({ id: u.id, action: 'deactivate' }) }}>Désactiver</button>}
                      </>
                    )}
                  </td>
                </tr>
              )
            })}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {editing && <UserForm user={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function UserForm({ user, onClose }: { user?: CurrentUser; onClose: () => void }) {
  const save = useSaveAccount(user?.id)
  const errors = fieldErrors(save.error)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    save.mutate(
      {
        name: String(f.get('name')),
        role: f.get('role') as 'org_admin' | 'hr',
        ...(user ? {} : { email: String(f.get('email')) }),
      },
      { onSuccess: onClose },
    )
  }

  return (
    <Dialog title={user ? `Modifier ${user.name}` : 'Inviter un utilisateur'} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        {save.isError && Object.keys(errors).length === 0 && <ErrorBox>{save.error instanceof ApiError ? save.error.message : 'Enregistrement impossible.'}</ErrorBox>}
        <Field label="Nom" name="name" required defaultValue={user?.name} error={errors.name} />
        {!user && <Field label="E-mail" name="email" type="email" required error={errors.email} />}
        <Select label="Rôle" name="role" defaultValue={user?.role ?? 'hr'} error={errors.role}>
          <option value="hr">RH : employés, horaires, pointages</option>
          <option value="org_admin">Administrateur : tout, y compris les comptes et les paramètres</option>
        </Select>
        {!user && <p className="text-xs text-slate-500">La personne reçoit un e-mail pour choisir son mot de passe. Le lien est valable 7 jours.</p>}
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>{user ? 'Enregistrer' : 'Envoyer l’invitation'}</Btn>
        </div>
      </form>
    </Dialog>
  )
}
