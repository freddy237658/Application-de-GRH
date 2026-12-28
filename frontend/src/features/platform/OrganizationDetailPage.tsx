import { useState, type FormEvent, type ReactNode } from 'react'
import { ArrowLeft, Ban, CirclePlay, Pencil, UserPlus } from 'lucide-react'
import { Link, useLocation, useParams } from 'react-router'
import { Field } from '../../components/ui/Field'
import { Btn, Card, Dialog, ErrorBox, Loading, PageHeader, Table, TextArea } from '../../components/ui/kit'
import { formatDate } from '../../lib/format'
import { ApiError, fieldErrors } from '../../services/api/client'
import type { CurrentUser } from '../../types/auth'
import { useActivateOrganization, useInviteAdmin, useOrganization, useResendInvitation, useSuspendOrganization } from './api'
import { OrganizationForm } from './OrganizationForm'
import { timezones } from './timezones'
import { OrganizationStatusPill } from './OrganizationStatusPill'
import { platformPath } from './paths'

const actionLabels: Record<string, string> = {
  'organization.created': 'Organisation créée',
  'organization.provisioned': 'Organisation créée',
  'organization.updated': 'Coordonnées modifiées',
  'organization.suspended': 'Organisation suspendue',
  'organization.reactivated': 'Organisation réactivée',
  'user.invited': 'Compte invité',
  'user.invitation_resent': 'Invitation renvoyée',
  'user.invitation_accepted': 'Invitation acceptée',
  'auth.login': 'Connexion',
  'employee.created': 'Employé ajouté',
  'badge.issued': 'Badge émis',
  'badge.printed': 'Badges imprimés',
  'device.created': 'Kiosque créé',
  'device.paired': 'Kiosque jumelé',
}

const userStatusStyle: Record<CurrentUser['status'], string> = {
  active: 'bg-green-50 text-green-800',
  invited: 'bg-amber-50 text-amber-800',
  disabled: 'bg-slate-100 text-slate-600',
}

function formatDateTime(value: string | null): string {
  if (!value) return '—'
  return new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Africa/Douala' }).format(new Date(value))
}

function Stat({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-white p-4">
      <p className="text-xs text-slate-500">{label}</p>
      <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900">{value}</p>
    </div>
  )
}

export function OrganizationDetailPage() {
  const { id = '' } = useParams()
  const location = useLocation()
  const invitedOnCreate = (location.state as { invited?: string } | null)?.invited
  const detail = useOrganization(id)
  const activate = useActivateOrganization(id)
  const resend = useResendInvitation(id)
  const [dialog, setDialog] = useState<'edit' | 'suspend' | 'invite' | null>(null)
  const [notice, setNotice] = useState<string | null>(invitedOnCreate ? `Organisation créée. Une invitation a été envoyée à ${invitedOnCreate}.` : null)

  if (detail.isPending) return <Loading />
  if (detail.isError) return <ErrorBox>{detail.error instanceof ApiError && detail.error.status === 404 ? 'Organisation introuvable.' : 'Impossible de charger cette organisation.'}</ErrorBox>

  const { data: org, users, stats, activity } = detail.data
  const tzLabel = timezones.find(([tz]) => tz === org.timezone)?.[1] ?? org.timezone

  return (
    <>
      <Link to={platformPath.organizations} className="mb-3 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft className="size-4" /> Organisations</Link>
      <PageHeader
        title={org.name}
        description={`${org.slug}${org.city ? ` · ${org.city}` : ''} · cliente depuis le ${formatDate(org.created_at)}`}
        actions={<>
          <Btn variant="secondary" onClick={() => setDialog('edit')}><Pencil className="size-4" /> Modifier</Btn>
          {org.status === 'active'
            ? <Btn variant="danger" onClick={() => setDialog('suspend')}><Ban className="size-4" /> Suspendre</Btn>
            : <Btn loading={activate.isPending} onClick={() => activate.mutate(undefined, { onSuccess: () => setNotice('Organisation réactivée : ses comptes et kiosques fonctionnent à nouveau.') })}><CirclePlay className="size-4" /> Réactiver</Btn>}
        </>}
      />
      <div className="mb-4 flex items-center gap-2"><OrganizationStatusPill status={org.status} label={org.status_label} /></div>

      {notice && <p role="status" className="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{notice}</p>}
      {org.status === 'suspended' && (
        <div role="alert" className="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
          <p className="font-medium">Suspendue le {formatDateTime(org.suspended_at)}</p>
          <p>Motif : {org.suspension_reason}</p>
          <p className="mt-1 text-red-700">Ses comptes ne peuvent plus se connecter et ses kiosques sont bloqués.</p>
        </div>
      )}
      {(activate.isError || resend.isError) && <div className="mb-4"><ErrorBox>Action impossible.</ErrorBox></div>}

      <div className="mb-6 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <Stat label="Employés actifs" value={stats.employees_active} />
        <Stat label="Départements" value={stats.departments} />
        <Stat label="Badges actifs" value={stats.badges_active} />
        <Stat label="Kiosques jumelés" value={stats.devices_active} />
        <Stat label="Kiosques en ligne" value={stats.devices_online} />
        <Stat label="Dernière connexion" value={<span className="text-base">{formatDateTime(stats.last_login_at)}</span>} />
      </div>

      <div className="grid gap-6 xl:grid-cols-3">
        <div className="space-y-3 xl:col-span-2">
          <div className="flex items-center justify-between">
            <h2 className="font-semibold text-slate-900">Comptes de l’organisation</h2>
            <Btn variant="secondary" onClick={() => setDialog('invite')}><UserPlus className="size-4" /> Inviter un administrateur</Btn>
          </div>
          <Table head={['Nom', 'E-mail', 'Rôle', 'Statut', 'Dernière connexion', '']} empty={users.length === 0}>
            {users.map((u) => (
              <tr key={u.id}>
                <td className="px-4 py-3 font-medium text-slate-900">{u.name}</td>
                <td className="px-4 py-3 text-slate-600">{u.email}</td>
                <td className="px-4 py-3">{u.role_label}</td>
                <td className="px-4 py-3"><span className={`rounded-full px-2 py-0.5 text-xs font-medium ${userStatusStyle[u.status]}`}>{u.status_label}</span></td>
                <td className="px-4 py-3 text-slate-600">{formatDateTime(u.last_login_at)}</td>
                <td className="px-4 py-3 text-right">
                  {u.status === 'invited' && (
                    <button type="button" className="text-sm font-medium text-brand-700 hover:underline" disabled={resend.isPending}
                      onClick={() => resend.mutate(u.id, { onSuccess: (r) => setNotice(r.message) })}>Renvoyer l’invitation</button>
                  )}
                </td>
              </tr>
            ))}
          </Table>
          <p className="text-xs text-slate-500">Les comptes RH sont invités par l’administrateur de l’entreprise lui-même. Les données RH (employés, pointages, photos) restent privées à l’organisation.</p>
        </div>

        <div className="space-y-6">
          <Card className="p-5">
            <h2 className="mb-3 font-semibold text-slate-900">Coordonnées</h2>
            <dl className="space-y-2 text-sm">
              {([['Identifiant', org.slug], ['Ville', org.city ?? '—'], ['Téléphone', org.contact_phone ?? '—'], ['Fuseau horaire', tzLabel]] as const).map(([k, v]) => (
                <div key={k} className="flex justify-between gap-4"><dt className="text-slate-500">{k}</dt><dd className="text-right text-slate-900">{v}</dd></div>
              ))}
            </dl>
          </Card>
          <Card className="p-5">
            <h2 className="mb-3 font-semibold text-slate-900">Activité récente</h2>
            {activity.length === 0 ? <p className="text-sm text-slate-500">Aucune activité.</p> : (
              <ul className="space-y-2.5 text-sm">
                {activity.map((a, i) => (
                  <li key={i} className="flex justify-between gap-3">
                    <span className="text-slate-800">{actionLabels[a.action] ?? a.action}<span className="block text-xs text-slate-500">{a.actor}</span></span>
                    <span className="shrink-0 text-xs text-slate-500">{formatDateTime(a.at)}</span>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </div>
      </div>

      {dialog === 'edit' && <OrganizationForm organization={org} onClose={() => setDialog(null)} onSaved={() => { setDialog(null); setNotice('Coordonnées enregistrées.') }} />}
      {dialog === 'suspend' && <SuspendDialog id={id} name={org.name} onClose={() => setDialog(null)} onDone={() => { setDialog(null); setNotice(null) }} />}
      {dialog === 'invite' && <InviteAdminDialog id={id} onClose={() => setDialog(null)} onDone={(email) => { setDialog(null); setNotice(`Invitation envoyée à ${email}.`) }} />}
    </>
  )
}

function SuspendDialog({ id, name, onClose, onDone }: { id: string; name: string; onClose: () => void; onDone: () => void }) {
  const suspend = useSuspendOrganization(id)
  const [reason, setReason] = useState('')
  const submit = (e: FormEvent) => { e.preventDefault(); suspend.mutate(reason, { onSuccess: onDone }) }
  return (
    <Dialog title={`Suspendre ${name}`} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <p className="text-sm text-slate-600">Tous les comptes de l’organisation sont déconnectés et ses kiosques cessent de fonctionner, immédiatement. Les données sont conservées et la réactivation rétablit tout.</p>
        <TextArea label="Motif (visible dans l’historique)" name="reason" value={reason} onChange={(e) => setReason(e.target.value)} error={fieldErrors(suspend.error).reason} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" variant="danger" loading={suspend.isPending}>Suspendre l’organisation</Btn>
        </div>
      </form>
    </Dialog>
  )
}

function InviteAdminDialog({ id, onClose, onDone }: { id: string; onClose: () => void; onDone: (email: string) => void }) {
  const invite = useInviteAdmin(id)
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const errors = fieldErrors(invite.error)
  const submit = (e: FormEvent) => { e.preventDefault(); invite.mutate({ name, email }, { onSuccess: (r) => onDone(r.data.email) }) }
  return (
    <Dialog title="Inviter un administrateur" open onClose={onClose}>
      <form onSubmit={submit} noValidate className="space-y-4">
        <p className="text-sm text-slate-600">Par exemple si l’administrateur actuel quitte l’entreprise. La personne recevra un lien pour choisir son mot de passe.</p>
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Nom complet" name="name" value={name} onChange={(e) => setName(e.target.value)} error={errors.name} />
          <Field label="E-mail" name="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} error={errors.email} />
        </div>
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={invite.isPending}>Envoyer l’invitation</Btn>
        </div>
      </form>
    </Dialog>
  )
}
