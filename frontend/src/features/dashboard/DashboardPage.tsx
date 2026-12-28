import { Link } from 'react-router'
import { Card, ErrorBox, Loading, PageHeader } from '../../components/ui/kit'
import { useDashboard } from '../attendance/api'
import { formatDay, formatTime } from '../attendance/format'
import { HealthCard } from './HealthCard'

/** Tableau de bord RH (cahier module 07) : la journée en cours, ce qui reste à traiter, l'état des kiosques. */
export function DashboardPage() {
  const d = useDashboard()
  if (d.isPending) return <Loading />
  if (d.isError) return <ErrorBox>Impossible de charger le tableau de bord.</ErrorBox>
  const v = d.data
  const absent = Math.max(0, v.employees_active - v.present - v.on_break - v.departed)

  const today: [string, number, string, string?][] = [
    ['Au travail', v.present, '/admin/presence', 'text-green-700'],
    ['En pause', v.on_break, '/admin/presence', 'text-amber-700'],
    ['Partis', v.departed, '/admin/presence'],
    ['Pas encore pointé', absent, '/admin/presence', 'text-slate-500'],
  ]
  const todo: [string, number, string, string][] = [
    ['Retards aujourd’hui', v.late, '/admin/punctuality', 'text-red-700'],
    ['Départs anticipés', v.early_leaves, '/admin/punctuality', 'text-amber-700'],
    ['Anomalies à traiter', v.anomalies_open, '/admin/anomalies', 'text-red-700'],
    ['Motifs à valider', v.justifications_pending, '/admin/justifications', 'text-brand-700'],
  ]

  return (
    <>
      <PageHeader title="Tableau de bord" description={`${formatDay(v.date)} · ${v.employees_active} employés actifs · mis à jour à ${formatTime(v.generated_at)}`} />
      <h2 className="mb-2 text-sm font-medium text-slate-500">Aujourd’hui</h2>
      <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {today.map(([k, n, to, c]) => <Tile key={k} label={k} value={n} to={to} color={c} />)}
      </div>
      <h2 className="mb-2 text-sm font-medium text-slate-500">À suivre</h2>
      <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {todo.map(([k, n, to, c]) => <Tile key={k} label={k} value={n} to={to} color={n > 0 ? c : undefined} />)}
      </div>
      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <div className="mb-3 flex items-center justify-between"><h2 className="font-semibold text-slate-900">Derniers pointages</h2><Link to="/admin/attendance" className="text-sm text-brand-700 hover:underline">Tout voir</Link></div>
          {v.recent.length ? (
            <ul className="divide-y divide-slate-100 text-sm">
              {v.recent.map((r) => (
                <li key={r.id} className="flex justify-between py-2"><span className="text-slate-900">{r.employee}</span><span className="text-slate-600"><span className="tabular-nums">{formatTime(r.occurred_at)}</span> · {r.type_label}</span></li>
              ))}
            </ul>
          ) : <p className="text-sm text-slate-500">Aucun pointage aujourd’hui.</p>}
        </Card>
        <div className="space-y-6">
          <Card className="p-5">
            <div className="mb-3 flex items-center justify-between"><h2 className="font-semibold text-slate-900">Kiosques</h2><Link to="/admin/devices" className="text-sm text-brand-700 hover:underline">Gérer</Link></div>
            {v.devices.length ? (
              <ul className="space-y-2 text-sm">
                {v.devices.map((k) => (
                  <li key={k.id} className="flex items-center justify-between">
                    <span className="flex items-center gap-2"><span className={`size-2 rounded-full ${k.online ? 'bg-green-500' : 'bg-slate-300'}`} />{k.name}</span>
                    <span className="text-slate-500">{k.online ? 'En ligne' : k.last_seen_at ? `Vu à ${formatTime(k.last_seen_at)}` : 'Jamais connecté'}{k.queue_size ? ` · ${k.queue_size} en attente` : ''}</span>
                  </li>
                ))}
              </ul>
            ) : <p className="text-sm text-slate-500">Aucun kiosque jumelé.</p>}
          </Card>
          <Card className="p-5">
            <h2 className="mb-3 font-semibold text-slate-900">État des services</h2>
            <HealthCard />
          </Card>
        </div>
      </div>
    </>
  )
}

function Tile({ label, value, to, color }: { label: string; value: number; to: string; color?: string }) {
  return (
    <Link to={to} className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm hover:border-brand-300">
      <p className="text-sm text-slate-500">{label}</p>
      <p className={`mt-1 text-3xl font-semibold tabular-nums ${color ?? 'text-slate-900'}`}>{value}</p>
    </Link>
  )
}
