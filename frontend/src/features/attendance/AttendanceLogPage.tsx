import { useState } from 'react'
import { distanceLabel } from '../devices/zone'
import { Camera, CameraOff, MapPin } from 'lucide-react'
import { Dialog, ErrorBox, Loading, PageHeader, Pagination, Table } from '../../components/ui/kit'
import { photoUrl, useAttendanceLogs, type AttendanceEntry } from './api'
import { formatMinutes, formatTime, todayIn } from './format'

const typeStyle: Record<AttendanceEntry['type'], string> = {
  arrival: 'bg-green-50 text-green-800',
  break_start: 'bg-amber-50 text-amber-800',
  break_end: 'bg-sky-50 text-sky-800',
  departure: 'bg-slate-100 text-slate-700',
}

export function AttendanceLogPage() {
  const [date, setDate] = useState(todayIn)
  const [type, setType] = useState('')
  const [page, setPage] = useState(1)
  const [photo, setPhoto] = useState<AttendanceEntry | null>(null)
  const logs = useAttendanceLogs({ date, type, page })

  return (
    <>
      <PageHeader title="Pointages" description="Événements enregistrés par les kiosques, tels qu’ils ont été reçus. Ils ne se modifient pas : une correction passe par un ajustement tracé." />
      <div className="mb-4 flex flex-wrap gap-3">
        <input type="date" aria-label="Date" value={date} onChange={(e) => { setDate(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" />
        <select aria-label="Type de pointage" value={type} onChange={(e) => { setType(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="">Tous les types</option>
          <option value="arrival">Arrivées</option>
          <option value="break_start">Débuts de pause</option>
          <option value="break_end">Retours de pause</option>
          <option value="departure">Départs</option>
        </select>
      </div>
      {logs.isPending ? <Loading /> : logs.isError ? <ErrorBox>Impossible de charger les pointages.</ErrorBox> : (
        <>
          <Table head={['Heure', 'Employé', 'Pointage', 'Kiosque', 'Photo', 'Remarques']} empty={logs.data.data.length === 0}>
            {logs.data.data.map((l) => (
              <tr key={l.id} className="hover:bg-slate-50">
                <td className="px-4 py-3 font-medium tabular-nums text-slate-900">{formatTime(l.occurred_at)}</td>
                <td className="px-4 py-3"><p className="text-slate-900">{l.employee.name}</p><p className="text-xs text-slate-500">{l.employee.employee_number}</p></td>
                <td className="px-4 py-3">
                  <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${typeStyle[l.type]}`}>{l.type_label}</span>
                  {l.selection_mode === 'manual' && <span className="ml-2 text-xs text-slate-500">choix manuel</span>}
                  {l.zone?.status === 'outside' && <span className="ml-2 rounded bg-red-50 px-1.5 py-0.5 text-xs text-red-800">hors zone{l.zone.distance_m !== null ? ` · ${distanceLabel(l.zone.distance_m)}` : ''}</span>}
                  {l.identification === 'pin' && <span className="ml-2 rounded bg-violet-50 px-1.5 py-0.5 text-xs text-violet-800">code PIN</span>}
                  {l.was_offline && <span className="ml-2 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-800" title={l.received_at ? `Reçu à ${formatTime(l.received_at)}` : undefined}>hors ligne</span>}
                  {l.processing_status === 'conflict' && <span className="ml-2 rounded bg-red-50 px-1.5 py-0.5 text-xs text-red-700">conflit, non compté</span>}
                </td>
                <td className="px-4 py-3 text-slate-600">{l.device}{l.gps && <MapPin className="ml-1 inline size-3.5 text-slate-400" aria-label="Position GPS enregistrée" />}</td>
                <td className="px-4 py-3">
                  {l.has_photo
                    ? <button type="button" onClick={() => setPhoto(l)} className="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline"><Camera className="size-4" /> Voir</button>
                    : l.capture_status === 'missing' ? <span className="inline-flex items-center gap-1 text-sm text-amber-700"><CameraOff className="size-4" /> Manquante</span> : <span className="text-slate-400">—</span>}
                </td>
                <td className="px-4 py-3 text-sm">
                  {l.late_minutes ? <span className="text-red-700">Retard {formatMinutes(l.late_minutes)}</span> : null}
                  {l.early_leave_minutes ? <span className="text-amber-700">Départ anticipé {formatMinutes(l.early_leave_minutes)}</span> : null}
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={logs.data.meta.current_page} lastPage={logs.data.meta.last_page} total={logs.data.meta.total} onChange={setPage} />
        </>
      )}
      <Dialog title={photo ? `${photo.type_label} · ${photo.employee.name} · ${formatTime(photo.occurred_at)}` : ''} open={photo !== null} onClose={() => setPhoto(null)}>
        {photo && (
          <>
            <img src={photoUrl(photo.id)} alt={`Photo de ${photo.employee.name}`} className="mx-auto w-full max-w-lg rounded-md bg-slate-100" />
            <p className="mt-3 text-xs text-slate-500">Photo privée, conservée selon la durée fixée dans les paramètres. Chaque consultation est enregistrée dans le journal d’audit.</p>
          </>
        )}
      </Dialog>
    </>
  )
}
