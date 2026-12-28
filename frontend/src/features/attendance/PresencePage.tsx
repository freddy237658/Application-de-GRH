import { useMemo, useState } from 'react'
import { Card, ErrorBox, Loading, PageHeader, Table } from '../../components/ui/kit'
import { usePresence, type PresenceState } from './api'
import { formatMinutes, formatTime } from './format'
import { SessionDialog } from './SessionDialog'

const pill: Record<PresenceState, [string, string]> = {
  working: ['Au travail', 'bg-green-50 text-green-800'],
  on_break: ['En pause', 'bg-amber-50 text-amber-800'],
  closed: ['Parti', 'bg-slate-100 text-slate-700'],
  absent: ['Non arrivé', 'bg-red-50 text-red-700'],
}

export function PresencePage() {
  const presence = usePresence()
  const [filter, setFilter] = useState<PresenceState | ''>('')
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<string | null>(null)

  const rows = useMemo(() => (presence.data?.data ?? [])
    .filter((r) => !filter || r.state === filter)
    .filter((r) => !q || `${r.employee.name} ${r.employee.employee_number} ${r.employee.department ?? ''}`.toLowerCase().includes(q.toLowerCase())), [presence.data, filter, q])

  if (presence.isPending) return <Loading />
  if (presence.isError) return <ErrorBox>Impossible de charger la présence.</ErrorBox>
  const { stats } = presence.data
  const tiles: [string, number, PresenceState | '', string][] = [
    ['Présents', stats.present, 'working', 'text-green-700'],
    ['En pause', stats.on_break, 'on_break', 'text-amber-700'],
    ['Partis', stats.departed, 'closed', 'text-slate-700'],
    ['Non arrivés', stats.absent, 'absent', 'text-red-700'],
  ]

  return (
    <>
      <PageHeader title="Présence en direct" description={`Aujourd’hui · ${stats.employees} employé(s) actif(s) · ${stats.late} retard(s). Mise à jour automatique toutes les 30 secondes.`} />
      <div className="mb-6 grid gap-3 sm:grid-cols-4">
        {tiles.map(([label, value, state, color]) => (
          <button key={label} type="button" onClick={() => setFilter(filter === state ? '' : state)} aria-pressed={filter === state}
            className={`rounded-lg border bg-white p-4 text-left shadow-sm hover:border-brand-700 ${filter === state ? 'border-brand-700 ring-2 ring-brand-700/20' : 'border-slate-200'}`}>
            <p className="text-sm text-slate-500">{label}</p>
            <p className={`mt-1 text-3xl font-semibold tabular-nums ${color}`}>{value}</p>
          </button>
        ))}
      </div>
      <input type="search" placeholder="Rechercher un employé ou un département" aria-label="Rechercher un employé" value={q} onChange={(e) => setQ(e.target.value)}
        className="mb-4 w-full max-w-sm rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" />
      {stats.employees === 0 ? <Card className="p-6 text-sm text-slate-600">Aucun employé actif.</Card> : (
        <Table head={['Employé', 'Département', 'État', 'Arrivée', 'Départ', 'Retard', 'Temps net']} empty={rows.length === 0}>
          {rows.map((r) => (
            <tr key={r.employee.id} className="hover:bg-slate-50">
              <td className="px-4 py-3">{r.session
                ? <button type="button" onClick={() => setOpen(r.session)} className="font-medium text-slate-900 hover:text-brand-700 hover:underline">{r.employee.name}</button>
                : <p className="font-medium text-slate-900">{r.employee.name}</p>}<p className="text-xs text-slate-500">{r.employee.employee_number}</p></td>
              <td className="px-4 py-3 text-slate-600">{r.employee.department ?? '—'}</td>
              <td className="px-4 py-3">
                <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${pill[r.state][1]}`}>{pill[r.state][0]}</span>
                {r.is_off_schedule && <span className="ml-2 text-xs text-slate-500">hors horaire</span>}
              </td>
              <td className="px-4 py-3 tabular-nums">{formatTime(r.arrived_at)}</td>
              <td className="px-4 py-3 tabular-nums">{formatTime(r.left_at)}{r.early_leave_minutes > 0 && <span className="ml-1 text-xs text-amber-700">(−{formatMinutes(r.early_leave_minutes)})</span>}</td>
              <td className="px-4 py-3 tabular-nums">{r.late_minutes > 0 ? <span className="font-medium text-red-700">{formatMinutes(r.late_minutes)}</span> : '—'}</td>
              <td className="px-4 py-3 tabular-nums">{r.net_minutes !== null ? formatMinutes(r.net_minutes) : '—'}</td>
            </tr>
          ))}
        </Table>
      )}
      {open && <SessionDialog id={open} onClose={() => setOpen(null)} />}
    </>
  )
}
