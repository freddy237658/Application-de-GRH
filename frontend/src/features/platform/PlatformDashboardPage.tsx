import { Building2, Mail, MonitorSmartphone, Users } from 'lucide-react'
import type { ReactNode } from 'react'
import { Link } from 'react-router'
import { Card, ErrorBox, Loading, PageHeader } from '../../components/ui/kit'
import { usePlatformDashboard, usePlatformSession } from './api'
import { platformPath } from './paths'

function Stat({ icon, label, value, hint }: { icon: ReactNode; label: string; value: number; hint?: string }) {
  return (
    <Card className="p-5">
      <div className="flex items-center gap-2 text-sm text-slate-500">{icon}{label}</div>
      <p className="mt-2 text-3xl font-semibold tabular-nums text-slate-900">{value}</p>
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </Card>
  )
}

export function PlatformDashboardPage() {
  const { data: session } = usePlatformSession()
  const stats = usePlatformDashboard()
  const name = session && session !== 'forbidden' ? session.user.name : ''

  return (
    <>
      <PageHeader title={`Bonjour ${name}`} description="Vue d’ensemble de la plateforme INNOVPOINTAGE." />
      {stats.isPending ? <Loading /> : stats.isError ? <ErrorBox>Impossible de charger les chiffres.</ErrorBox> : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <Stat icon={<Building2 className="size-4" />} label="Organisations actives" value={stats.data.organizations_active}
            hint={stats.data.organizations_suspended ? `${stats.data.organizations_suspended} suspendue(s)` : 'Aucune suspendue'} />
          <Stat icon={<Users className="size-4" />} label="Employés actifs" value={stats.data.employees_active} hint="Toutes organisations confondues" />
          <Stat icon={<MonitorSmartphone className="size-4" />} label="Kiosques en ligne" value={stats.data.devices_online} hint={`sur ${stats.data.devices_active} kiosque(s) jumelé(s)`} />
          <Stat icon={<Mail className="size-4" />} label="Invitations en attente" value={stats.data.pending_admin_invitations} hint="Administrateurs pas encore activés" />
        </div>
      )}
      <Card className="mt-6 p-5">
        <h2 className="font-semibold text-slate-900">Comment ça marche</h2>
        <ol className="mt-3 list-decimal space-y-1.5 pl-5 text-sm text-slate-600">
          <li>Vous créez l’organisation et saisissez l’e-mail de son administrateur.</li>
          <li>L’administrateur reçoit une invitation, choisit son mot de passe et se connecte sur <code className="rounded bg-slate-100 px-1">/login</code>.</li>
          <li>Il configure son entreprise : départements, horaires, employés, badges QR et kiosques.</li>
          <li>Vous pouvez suspendre une organisation à tout moment : ses comptes et ses kiosques sont coupés immédiatement.</li>
        </ol>
        <Link to={platformPath.organizations} className="mt-4 inline-block text-sm font-medium text-brand-700 hover:underline">Voir les organisations →</Link>
      </Card>
    </>
  )
}
