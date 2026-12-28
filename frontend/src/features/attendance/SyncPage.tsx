import { useState } from 'react'
import { Link } from 'react-router'
import { Card, ErrorBox, Loading, PageHeader, Pagination, Table } from '../../components/ui/kit'
import { useSyncBatches } from './api'
import { formatDay, formatTime } from './format'

const statusStyle = { processing: 'bg-slate-100 text-slate-700', processed: 'bg-green-50 text-green-800', partial: 'bg-amber-50 text-amber-800', failed: 'bg-red-50 text-red-700' }
const reasons: Record<string, string> = {
  already_arrived: 'arrivée en double', already_on_break: 'pause déjà en cours', not_arrived: 'sans arrivée', not_on_break: 'pas en pause',
  already_departed: 'départ en double', badge_revoked: 'badge révoqué', badge_expired: 'badge expiré', employee_inactive: 'employé désactivé', badge_unknown: 'badge inconnu',
}

const when = (iso: string | null) => (iso ? `${formatDay(iso.slice(0, 10))} · ${formatTime(iso)}` : 'jamais')

/** Synchronisations des kiosques (cahier module 13) : files en attente, lots reçus et conflits. */
export function SyncPage() {
  const [page, setPage] = useState(1)
  const q = useSyncBatches(page)

  return (
    <>
      <PageHeader title="Synchronisations" description="Quand le réseau coupe, la tablette garde les pointages et les envoie à son retour. Un pointage refusé par les règles devient un conflit à trancher dans Anomalies." />
      {q.isPending ? <Loading /> : q.isError ? <ErrorBox>Impossible de charger les synchronisations.</ErrorBox> : (
        <>
          <div className="mb-6 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            {q.data.devices.map((d) => (
              <Card key={d.id} className="p-4">
                <div className="mb-2 flex items-center justify-between">
                  <p className="font-semibold text-slate-900">{d.name}</p>
                  <span className={`flex items-center gap-1.5 text-xs ${d.online ? 'text-green-700' : 'text-slate-500'}`}><span className={`size-2 rounded-full ${d.online ? 'bg-green-500' : 'bg-slate-300'}`} />{d.online ? 'En ligne' : 'Hors ligne'}</span>
                </div>
                <dl className="grid grid-cols-2 gap-y-1 text-sm">
                  <dt className="text-slate-500">En attente sur la tablette</dt><dd className={`text-right tabular-nums ${d.queue_size ? 'font-semibold text-amber-700' : ''}`}>{d.queue_size ?? 0}</dd>
                  <dt className="text-slate-500">Dernier contact</dt><dd className="text-right">{when(d.last_seen_at)}</dd>
                  <dt className="text-slate-500">Dernier envoi différé</dt><dd className="text-right">{when(d.last_sync_at)}</dd>
                  <dt className="text-slate-500">Hors ligne (7 jours)</dt><dd className="text-right tabular-nums">{d.offline_events_7d}</dd>
                  {d.clock_skew_seconds !== null && Math.abs(d.clock_skew_seconds) > 120 && <><dt className="text-red-700">Horloge décalée</dt><dd className="text-right text-red-700">{Math.round(d.clock_skew_seconds / 60)} min</dd></>}
                </dl>
              </Card>
            ))}
          </div>
          <h2 className="mb-2 font-semibold text-slate-900">Lots reçus</h2>
          <Table head={['Reçu', 'Kiosque', 'Pointages', 'Acceptés', 'Doublons', 'Conflits', 'Refusés', 'État']} empty={q.data.data.length === 0}>
            {q.data.data.map((b) => (
              <tr key={b.id} className="hover:bg-slate-50">
                <td className="px-4 py-3 whitespace-nowrap">{when(b.received_at)}</td>
                <td className="px-4 py-3">{b.device}</td>
                <td className="px-4 py-3 tabular-nums">{b.events}</td>
                <td className="px-4 py-3 tabular-nums text-green-700">{b.accepted}</td>
                <td className="px-4 py-3 tabular-nums text-slate-500">{b.duplicates}</td>
                <td className="px-4 py-3 tabular-nums">{b.conflicts ? <Link to="/admin/anomalies" className="font-medium text-amber-700 hover:underline">{b.conflicts}</Link> : 0}</td>
                <td className="px-4 py-3 tabular-nums">{b.rejected ? <span className="font-medium text-red-700">{b.rejected}</span> : 0}</td>
                <td className="px-4 py-3">
                  <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${statusStyle[b.status]}`}>{b.status_label}</span>
                  {b.errors && <p className="mt-1 text-xs text-slate-500">{Object.entries(b.errors).map(([k, n]) => `${n} ${reasons[k] ?? k}`).join(', ')}</p>}
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={q.data.meta.current_page} lastPage={q.data.meta.last_page} total={q.data.meta.total} onChange={setPage} />
        </>
      )}
    </>
  )
}
