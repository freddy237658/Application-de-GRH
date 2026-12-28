import { useState } from 'react'
import { Card, ErrorBox, Loading, PageHeader, Table } from '../../components/ui/kit'
import { usePunctuality, type PunctualityRow } from './api'
import { formatDay, formatMinutes, formatTime, monthStart, todayIn } from './format'
import { JustifyDialog } from './JustifyDialog'
import { SessionDialog } from './SessionDialog'

const justificationStyle = { pending: 'bg-amber-50 text-amber-800', justified: 'bg-green-50 text-green-800', rejected: 'bg-red-50 text-red-700' }

/** Retards et départs anticipés (cahier modules 08 et 09), avec l'état de leur justification. */
export function PunctualityPage() {
  const [kind, setKind] = useState<'late' | 'early'>('late')
  const [from, setFrom] = useState(monthStart)
  const [to, setTo] = useState(todayIn)
  const [session, setSession] = useState<string | null>(null)
  const [justify, setJustify] = useState<PunctualityRow | null>(null)
  const list = usePunctuality({ kind, from, to })
  const late = kind === 'late'

  return (
    <>
      <PageHeader title="Retards et départs anticipés" description="Un retard compte au-delà de la tolérance de l’horaire. Le motif est saisi ici après coup, jamais au kiosque." />
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <div role="tablist" className="flex rounded-md border border-slate-300 bg-white p-0.5 text-sm">
          {([['late', 'Retards'], ['early', 'Départs anticipés']] as const).map(([k, l]) => (
            <button key={k} role="tab" type="button" aria-selected={kind === k} onClick={() => setKind(k)}
              className={`rounded px-3 py-1.5 ${kind === k ? 'bg-brand-900 text-white' : 'text-slate-700 hover:bg-slate-50'}`}>{l}</button>
          ))}
        </div>
        <label className="text-sm text-slate-600">Du <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="ml-1 rounded-md border border-slate-300 px-2 py-1.5" /></label>
        <label className="text-sm text-slate-600">au <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="ml-1 rounded-md border border-slate-300 px-2 py-1.5" /></label>
      </div>
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger la liste.</ErrorBox> : (
        <>
          <div className="mb-4 grid gap-3 sm:grid-cols-4">
            {([[late ? 'Retards' : 'Départs anticipés', list.data.summary.count], ['Employés concernés', list.data.summary.employees], ['Total', formatMinutes(list.data.summary.minutes)], ['Sans motif', list.data.summary.unjustified]] as const).map(([k, v]) => (
              <Card key={k} className="p-4"><p className="text-sm text-slate-500">{k}</p><p className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{v}</p></Card>
            ))}
          </div>
          <Table head={['Date', 'Employé', late ? 'Prévu' : 'Fin prévue', late ? 'Arrivée' : 'Départ', late ? 'Retard' : 'Avance', 'Motif', '']} empty={list.data.data.length === 0}>
            {list.data.data.map((r) => (
              <tr key={r.session} className="hover:bg-slate-50">
                <td className="px-4 py-3 whitespace-nowrap">{formatDay(r.service_date)}</td>
                <td className="px-4 py-3"><p className="font-medium text-slate-900">{r.employee.name}</p><p className="text-xs text-slate-500">{r.employee.department ?? r.employee.employee_number}</p></td>
                <td className="px-4 py-3 tabular-nums">{formatTime(r.expected)}</td>
                <td className="px-4 py-3 tabular-nums">{formatTime(r.actual)}</td>
                <td className={`px-4 py-3 font-medium tabular-nums ${late ? 'text-red-700' : 'text-amber-700'}`}>{formatMinutes(r.minutes)}</td>
                <td className="px-4 py-3">
                  {r.justification
                    ? <span title={r.justification.reason} className={`rounded-full px-2 py-0.5 text-xs font-medium ${justificationStyle[r.justification.status]}`}>{r.justification.status_label}</span>
                    : <span className="text-xs text-slate-500">Non justifié</span>}
                </td>
                <td className="space-x-3 px-4 py-3 text-right whitespace-nowrap">
                  {r.event && (!r.justification || r.justification.status === 'rejected') && <button type="button" onClick={() => setJustify(r)} className="text-sm font-medium text-brand-700 hover:underline">Saisir le motif</button>}
                  <button type="button" onClick={() => setSession(r.session)} className="text-sm text-slate-600 hover:underline">Journée</button>
                </td>
              </tr>
            ))}
          </Table>
        </>
      )}
      {justify?.event && <JustifyDialog event={justify.event} kind={late ? 'late' : 'early_leave'} employee={justify.employee.name} onClose={() => setJustify(null)} />}
      {session && <SessionDialog id={session} onClose={() => setSession(null)} />}
    </>
  )
}
