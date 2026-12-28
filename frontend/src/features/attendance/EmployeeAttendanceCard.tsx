import { useState } from 'react'
import { Card, ErrorBox, Loading } from '../../components/ui/kit'
import { useEmployeeAttendance } from './api'
import { formatDay, formatMinutes, formatTime, todayIn } from './format'
import { SessionDialog } from './SessionDialog'

/** Historique mensuel d'un employé sur sa fiche (cahier module 12). */
export function EmployeeAttendanceCard({ employeeId }: { employeeId: string }) {
  const [month, setMonth] = useState(() => todayIn().slice(0, 7))
  const [open, setOpen] = useState<string | null>(null)
  const h = useEmployeeAttendance(employeeId, month)

  return (
    <Card className="p-5 lg:col-span-2">
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 className="font-semibold text-slate-900">Présences</h2>
        <input type="month" aria-label="Mois" value={month} onChange={(e) => e.target.value && setMonth(e.target.value)} className="rounded-md border border-slate-300 px-2 py-1 text-sm" />
      </div>
      {h.isPending ? <Loading /> : h.isError ? <ErrorBox>Historique indisponible.</ErrorBox> : (
        <>
          <dl className="mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
            {([['Jours pointés', String(h.data.summary.days)], ['Retards', `${h.data.summary.late_days} · ${formatMinutes(h.data.summary.late_minutes)}`], ['Départs anticipés', String(h.data.summary.early_days)], ['Temps net', formatMinutes(h.data.summary.net_minutes)], ['Journées incomplètes', String(h.data.summary.incomplete_days)]] as const).map(([k, v]) => (
              <div key={k} className="rounded-md bg-slate-50 p-2"><dt className="text-xs text-slate-500">{k}</dt><dd className="font-medium tabular-nums text-slate-900">{v}</dd></div>
            ))}
          </dl>
          {h.data.data.length ? (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="text-left text-xs text-slate-500"><tr><th className="py-1.5">Jour</th><th>Arrivée</th><th>Départ</th><th>Retard</th><th>Pauses</th><th>Net</th><th /></tr></thead>
                <tbody className="divide-y divide-slate-100">
                  {h.data.data.map((s) => (
                    <tr key={s.id} onClick={() => setOpen(s.id)} className="cursor-pointer hover:bg-slate-50">
                      <td className="py-2">{formatDay(s.service_date)}</td>
                      <td className="tabular-nums">{formatTime(s.opened_at)}</td>
                      <td className="tabular-nums">{formatTime(s.closed_at)}</td>
                      <td className={`tabular-nums ${s.late_minutes ? 'text-red-700' : 'text-slate-400'}`}>{s.late_minutes ? formatMinutes(s.late_minutes) : '—'}</td>
                      <td className="tabular-nums">{s.break_minutes ? formatMinutes(s.break_minutes) : '—'}</td>
                      <td className="tabular-nums">{s.net_minutes !== null ? formatMinutes(s.net_minutes) : <span className="text-slate-400">{s.state_label}</span>}</td>
                      <td className="text-right">{s.open_anomalies > 0 && <span className="rounded-full bg-red-50 px-2 py-0.5 text-xs text-red-700">{s.open_anomalies} anomalie{s.open_anomalies > 1 ? 's' : ''}</span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : <p className="text-sm text-slate-500">Aucun pointage ce mois-ci.</p>}
        </>
      )}
      {open && <SessionDialog id={open} onClose={() => setOpen(null)} />}
    </Card>
  )
}
