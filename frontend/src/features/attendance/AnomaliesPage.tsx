import { useState } from 'react'
import { Btn, ErrorBox, Loading, PageHeader, Pagination, Table } from '../../components/ui/kit'
import { AnomalyDecisionDialog, type Decision } from './AnomalyDecisionDialog'
import { useAnomalies, useUpdateAnomaly, type Anomaly } from './api'
import { formatDay, formatTime } from './format'
import { SessionDialog } from './SessionDialog'

const types: [string, string][] = [
  ['departure_without_arrival', 'Départ sans arrivée'], ['open_session', 'Arrivée sans départ'], ['open_break', 'Pause non clôturée'],
  ['sync_conflict', 'Conflit hors ligne'], ['missing_photo', 'Photo manquante'], ['off_schedule', 'Hors horaire'], ['suspicious_clock', 'Horloge suspecte'],
]
const severity = { high: ['Haute', 'bg-red-50 text-red-700'], medium: ['Moyenne', 'bg-amber-50 text-amber-800'], low: ['Basse', 'bg-slate-100 text-slate-600'] } as const

/** File des anomalies (cahier module 10) : à traiter, en cours, résolues, ignorées. */
export function AnomaliesPage() {
  const [status, setStatus] = useState('to_process')
  const [type, setType] = useState('')
  const [page, setPage] = useState(1)
  const [decision, setDecision] = useState<{ anomaly: Anomaly; decision: Decision } | null>(null)
  const [session, setSession] = useState<string | null>(null)
  const list = useAnomalies({ status, type, page })
  const update = useUpdateAnomaly()

  return (
    <>
      <PageHeader title="Anomalies" description={list.data ? `${list.data.counts.open} à traiter · ${list.data.counts.in_progress} en cours. Une anomalie se résout avec une note ; elle n’est jamais effacée.` : undefined} />
      <div className="mb-4 flex flex-wrap gap-3">
        <select aria-label="État" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="to_process">À traiter et en cours</option>
          <option value="open">À traiter</option>
          <option value="in_progress">En cours</option>
          <option value="resolved">Résolues</option>
          <option value="ignored">Ignorées</option>
        </select>
        <select aria-label="Type" value={type} onChange={(e) => { setType(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="">Tous les types</option>
          {types.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
      </div>
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les anomalies.</ErrorBox> : (
        <>
          <Table head={['Détectée', 'Employé', 'Anomalie', 'Gravité', 'État', '']} empty={list.data.data.length === 0}>
            {list.data.data.map((a) => (
              <tr key={a.id} className="hover:bg-slate-50">
                <td className="px-4 py-3 whitespace-nowrap">{formatDay(a.created_at.slice(0, 10))} · {formatTime(a.created_at)}</td>
                <td className="px-4 py-3">{a.employee ? <><p className="font-medium text-slate-900">{a.employee.name}</p><p className="text-xs text-slate-500">{a.employee.employee_number}</p></> : '—'}</td>
                <td className="px-4 py-3">
                  {a.type_label}
                  {a.type === 'sync_conflict' && a.event && <p className="text-xs text-slate-600">{a.event.type_label} à {formatTime(a.event.occurred_at)} · {String(a.details?.message ?? '')}</p>}
                  {a.device && <p className="text-xs text-slate-500">{a.device}</p>}
                </td>
                <td className="px-4 py-3"><span className={`rounded-full px-2 py-0.5 text-xs font-medium ${severity[a.severity][1]}`}>{severity[a.severity][0]}</span></td>
                <td className="px-4 py-3">{a.status_label}{a.resolution?.note && <p className="max-w-xs truncate text-xs text-slate-500" title={a.resolution.note}>{a.resolution.by} : « {a.resolution.note} »</p>}</td>
                <td className="space-x-3 px-4 py-3 text-right whitespace-nowrap text-sm">
                  {a.session && <button type="button" onClick={() => setSession(a.session!.id)} className="text-slate-600 hover:underline">Journée</button>}
                  {a.status === 'open' && <button type="button" onClick={() => update.mutate({ id: a.id, status: 'in_progress' })} className="text-slate-600 hover:underline">Prendre en charge</button>}
                  {(a.status === 'open' || a.status === 'in_progress') && <>
                    {a.type === 'sync_conflict' && a.event?.processing_status === 'conflict' && <Btn className="py-1" onClick={() => setDecision({ anomaly: a, decision: 'accept' })}>Valider le pointage</Btn>}
                    <Btn variant="secondary" className="py-1" onClick={() => setDecision({ anomaly: a, decision: 'resolved' })}>Résoudre</Btn>
                    <button type="button" onClick={() => setDecision({ anomaly: a, decision: 'ignored' })} className="text-slate-500 hover:underline">Ignorer</button>
                  </>}
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {decision && <AnomalyDecisionDialog anomaly={decision.anomaly} decision={decision.decision} onClose={() => setDecision(null)} />}
      {session && <SessionDialog id={session} onClose={() => setSession(null)} />}
    </>
  )
}
