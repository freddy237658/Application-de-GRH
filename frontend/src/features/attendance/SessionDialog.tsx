import { useState, type FormEvent } from 'react'
import { distanceLabel } from '../devices/zone'
import { Camera, CameraOff, Pencil, Plus } from 'lucide-react'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Loading, Select, TextArea } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import { AnomalyDecisionDialog } from './AnomalyDecisionDialog'
import { photoUrl, useCreateAdjustment, useSessionDetail, type Anomaly, type SessionDetail, type TimelineEvent } from './api'
import { formatDay, formatMinutes, formatTime, toLocalInput } from './format'
import { JustifyDialog } from './JustifyDialog'

const eventTypes: [TimelineEvent['type'], string][] = [['arrival', 'Arrivée'], ['break_start', 'Début de pause'], ['break_end', 'Retour de pause'], ['departure', 'Départ']]

/** Fiche d'une journée : chronologie (brut, corrections, ajouts), anomalies, motifs et régularisations. */
export function SessionDialog({ id, onClose }: { id: string; onClose: () => void }) {
  const detail = useSessionDetail(id)
  const [editing, setEditing] = useState<TimelineEvent | 'new' | null>(null)
  const [photo, setPhoto] = useState<TimelineEvent | null>(null)
  const [decision, setDecision] = useState<{ anomaly: Anomaly; decision: 'resolved' | 'ignored' } | null>(null)
  const [justify, setJustify] = useState<'late' | 'early_leave' | null>(null)

  const s = detail.data?.data
  const title = s ? `${s.employee.name} · ${formatDay(s.service_date)}` : 'Journée'
  const arrival = s?.timeline.find((e) => e.type === 'arrival' && e.event)
  const departure = s ? [...s.timeline].reverse().find((e) => e.type === 'departure' && e.event) : undefined

  return (
    <>
      <Dialog title={title} open onClose={onClose}>
        {detail.isPending ? <Loading /> : detail.isError || !s ? <ErrorBox>Journée introuvable.</ErrorBox> : (
          <div className="space-y-5">
            <Summary s={s} />

            <section>
              <div className="mb-2 flex items-center justify-between">
                <h3 className="font-semibold text-slate-900">Pointages</h3>
                <Btn variant="ghost" onClick={() => setEditing('new')}><Plus className="size-4" /> Ajouter un pointage oublié</Btn>
              </div>
              <ul className="divide-y divide-slate-100 rounded-md border border-slate-200">
                {s.timeline.map((e, i) => (
                  <li key={i} className="flex items-start justify-between gap-3 px-3 py-2.5 text-sm">
                    <div>
                      <p className="font-medium text-slate-900">
                        <span className="tabular-nums">{formatTime(e.time)}</span> · {e.type_label}
                        {e.zone?.status === 'outside' && <span className="ml-2 rounded bg-red-50 px-1.5 py-0.5 text-xs text-red-800">hors zone{e.zone.distance_m !== null ? ` · ${distanceLabel(e.zone.distance_m)}` : ''}</span>}
                        {e.identification === 'pin' && <span className="ml-2 rounded bg-violet-50 px-1.5 py-0.5 text-xs text-violet-800">code PIN</span>}
                        {e.was_offline && <span className="ml-2 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-800">hors ligne{e.received_at ? ` · reçu à ${formatTime(e.received_at)}` : ''}</span>}
                        {e.source === 'adjustment' && <span className="ml-2 rounded bg-violet-50 px-1.5 py-0.5 text-xs text-violet-800">ajouté par les RH</span>}
                        {e.original_time && <span className="ml-2 rounded bg-violet-50 px-1.5 py-0.5 text-xs text-violet-800">corrigé · kiosque : {formatTime(e.original_time)}</span>}
                      </p>
                      {e.adjustment && <p className="text-xs text-slate-500">« {e.adjustment.reason} » · {e.adjustment.author}</p>}
                    </div>
                    <div className="flex shrink-0 items-center gap-3">
                      {e.has_photo && <button type="button" onClick={() => setPhoto(e)} className="inline-flex items-center gap-1 text-brand-700 hover:underline"><Camera className="size-4" /> Photo</button>}
                      {e.capture_status === 'missing' && <span className="inline-flex items-center gap-1 text-amber-700"><CameraOff className="size-4" /> Manquante</span>}
                      {e.source === 'kiosk' && <button type="button" onClick={() => setEditing(e)} className="inline-flex items-center gap-1 text-slate-600 hover:text-brand-700"><Pencil className="size-3.5" /> Corriger</button>}
                    </div>
                  </li>
                ))}
                {s.timeline.length === 0 && <li className="px-3 py-3 text-sm text-slate-500">Aucun pointage.</li>}
              </ul>
              <p className="mt-1 text-xs text-slate-500">Une correction ne modifie jamais le pointage du kiosque : elle s’ajoute, avec son motif et son auteur.</p>
            </section>

            {(s.late_minutes > 0 || s.early_leave_minutes > 0 || s.justifications.length > 0) && (
              <section>
                <h3 className="mb-2 font-semibold text-slate-900">Motifs</h3>
                {s.justifications.map((j) => (
                  <p key={j.id} className="mb-1 text-sm text-slate-700">{j.kind_label} : « {j.reason} » · <strong>{j.status_label}</strong>{j.review?.note ? ` (${j.review.note})` : ''}</p>
                ))}
                <div className="flex gap-2">
                  {s.late_minutes > 0 && arrival?.event && !s.justifications.some((j) => j.kind === 'late' && j.status !== 'rejected') && <Btn variant="secondary" onClick={() => setJustify('late')}>Saisir le motif du retard</Btn>}
                  {s.early_leave_minutes > 0 && departure?.event && !s.justifications.some((j) => j.kind === 'early_leave' && j.status !== 'rejected') && <Btn variant="secondary" onClick={() => setJustify('early_leave')}>Saisir le motif du départ</Btn>}
                </div>
              </section>
            )}

            {s.anomalies.length > 0 && (
              <section>
                <h3 className="mb-2 font-semibold text-slate-900">Anomalies</h3>
                <ul className="space-y-1.5 text-sm">
                  {s.anomalies.map((a) => (
                    <li key={a.id} className="flex items-center justify-between gap-3">
                      <span>{a.type_label} · <span className="text-slate-500">{a.status_label}</span>{a.resolution?.note && <span className="text-slate-500"> · « {a.resolution.note} »</span>}</span>
                      {(a.status === 'open' || a.status === 'in_progress') && (
                        <span className="flex gap-3">
                          <button type="button" className="text-brand-700 hover:underline" onClick={() => setDecision({ anomaly: a, decision: 'resolved' })}>Résoudre</button>
                          <button type="button" className="text-slate-500 hover:underline" onClick={() => setDecision({ anomaly: a, decision: 'ignored' })}>Ignorer</button>
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              </section>
            )}
          </div>
        )}
      </Dialog>
      {s && editing && <AdjustDialog session={s} event={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
      {photo?.event && (
        <Dialog title={`${photo.type_label} · ${formatTime(photo.time)}`} open onClose={() => setPhoto(null)}>
          <img src={photoUrl(photo.event)} alt="Photo du pointage" className="mx-auto w-full max-w-lg rounded-md bg-slate-100" />
        </Dialog>
      )}
      {decision && <AnomalyDecisionDialog anomaly={decision.anomaly} decision={decision.decision} onClose={() => setDecision(null)} />}
      {s && justify && (
        <JustifyDialog event={(justify === 'late' ? arrival?.event : departure?.event) ?? ''} kind={justify} employee={s.employee.name} onClose={() => setJustify(null)} />
      )}
    </>
  )
}

function Summary({ s }: { s: SessionDetail }) {
  const items: [string, string, string?][] = [
    ['Horaire prévu', s.expected_start ? `${formatTime(s.expected_start)} – ${formatTime(s.expected_end)}` : 'Hors horaire'],
    ['Arrivée', formatTime(s.opened_at)],
    ['Départ', formatTime(s.closed_at)],
    ['Retard', s.late_minutes ? formatMinutes(s.late_minutes) : '—', s.late_minutes ? 'text-red-700' : undefined],
    ['Départ anticipé', s.early_leave_minutes ? formatMinutes(s.early_leave_minutes) : '—', s.early_leave_minutes ? 'text-amber-700' : undefined],
    ['Pauses', s.break_minutes ? formatMinutes(s.break_minutes) : '—'],
    ['Temps net', s.net_minutes !== null ? formatMinutes(s.net_minutes) : 'Provisoire'],
  ]
  return (
    <dl className="grid grid-cols-2 gap-3 rounded-md bg-slate-50 p-3 text-sm sm:grid-cols-4">
      {items.map(([k, v, c]) => <div key={k}><dt className="text-xs text-slate-500">{k}</dt><dd className={`font-medium tabular-nums ${c ?? 'text-slate-900'}`}>{v}</dd></div>)}
    </dl>
  )
}

function AdjustDialog({ session, event, onClose }: { session: SessionDetail; event: TimelineEvent | null; onClose: () => void }) {
  const create = useCreateAdjustment()
  const [type, setType] = useState<TimelineEvent['type']>(event?.type ?? (session.opened_at ? 'departure' : 'arrival'))
  const [time, setTime] = useState(toLocalInput(event?.time ?? null) || `${session.service_date}T${type === 'arrival' ? '08:00' : '17:00'}`)
  const [reason, setReason] = useState('')
  const errors = fieldErrors(create.error)
  const submit = (e: FormEvent) => {
    e.preventDefault()
    create.mutate({ employee: session.employee.id, event_type: type, corrected_time: time, reason, service_date: session.service_date, source_event: event?.event ?? null }, { onSuccess: onClose })
  }

  return (
    <Dialog title={event ? `Corriger · ${event.type_label} de ${formatTime(event.time)}` : 'Ajouter un pointage oublié'} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {create.error instanceof ApiError && !Object.keys(create.error.errors).length && <ErrorBox>{create.error.message}</ErrorBox>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Select label="Type" name="event_type" value={type} onChange={(e) => setType(e.target.value as TimelineEvent['type'])} disabled={!!event}>
            {eventTypes.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </Select>
          <Field label="Heure réelle" name="corrected_time" type="datetime-local" value={time} onChange={(e) => setTime(e.target.value)} error={errors.corrected_time} />
        </div>
        <TextArea label="Motif (obligatoire, visible dans l’historique)" name="reason" value={reason} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={create.isPending}>Enregistrer la régularisation</Btn>
        </div>
      </form>
    </Dialog>
  )
}
