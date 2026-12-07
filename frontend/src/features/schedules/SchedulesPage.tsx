import { useState, type FormEvent } from 'react'
import { Plus, Trash2 } from 'lucide-react'
import { Field } from '../../components/ui/Field'
import { Btn, Card, Dialog, ErrorBox, Loading, PageHeader, Select, StatusBadge } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import { WEEKDAYS, type ScheduleDay, type WorkSchedule } from '../../types/hr'
import { useDepartments } from '../departments/api'
import { useEmployees } from '../employees/api'
import { useAssignSchedule, useSaveSchedule, useSchedules, useWeekly } from './api'

const today = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Africa/Douala' })

export function SchedulesPage() {
  const schedules = useSchedules()
  const weekly = useWeekly(today())
  const [editing, setEditing] = useState<WorkSchedule | 'new' | null>(null)
  const [assigning, setAssigning] = useState<WorkSchedule | null>(null)
  const counts = new Map(weekly.data?.map((w) => [w.id, w.employees]))

  return (
    <>
      <PageHeader
        title="Horaires"
        description="Une modification d’horaire ne change pas les pointages déjà enregistrés."
        actions={<Btn onClick={() => setEditing('new')}><Plus className="size-4" /> Nouvel horaire</Btn>}
      />
      {schedules.isPending ? <Loading /> : schedules.isError ? <ErrorBox>Impossible de charger les horaires.</ErrorBox> : (
        <div className="grid gap-4 lg:grid-cols-2">
          {schedules.data.length === 0 && <p className="text-sm text-slate-500">Aucun horaire. Créez-en un, par exemple « Standard » du lundi au vendredi de 08:00 à 17:00.</p>}
          {schedules.data.map((s) => (
            <Card key={s.id} className="p-5">
              <div className="mb-3 flex items-start justify-between gap-3">
                <div>
                  <h2 className="font-semibold text-slate-900">{s.name}</h2>
                  <p className="text-sm text-slate-500">{counts.get(s.id) ?? 0} employé(s) affecté(s) aujourd’hui{s.crosses_midnight ? ' · horaire de nuit' : ''}</p>
                </div>
                <StatusBadge status={s.status} />
              </div>
              <WeekGrid days={s.days} />
              <div className="mt-4 flex gap-2">
                <Btn variant="secondary" onClick={() => setEditing(s)}>Modifier</Btn>
                <Btn variant="secondary" onClick={() => setAssigning(s)}>Affecter</Btn>
              </div>
            </Card>
          ))}
        </div>
      )}
      {editing && <ScheduleForm schedule={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
      {assigning && <AssignForm schedule={assigning} onClose={() => setAssigning(null)} />}
    </>
  )
}

function WeekGrid({ days }: { days: ScheduleDay[] }) {
  return (
    <div className="grid grid-cols-7 gap-1 text-center text-xs">
      {WEEKDAYS.map((label, i) => {
        const day = days.find((d) => d.weekday === i + 1)
        return (
          <div key={label} className={`rounded px-1 py-2 ${day ? 'bg-brand-50 text-brand-900' : 'bg-slate-50 text-slate-400'}`}>
            <p className="font-medium">{label.slice(0, 3)}</p>
            <p>{day ? `${day.start_time}` : 'repos'}</p>
            {day && <p>{day.end_time}</p>}
          </div>
        )
      })}
    </div>
  )
}

type DayDraft = { enabled: boolean; start_time: string; end_time: string; break_start: string; break_end: string; tolerance: string }

function initialDays(schedule?: WorkSchedule): DayDraft[] {
  return WEEKDAYS.map((_, i) => {
    const d = schedule?.days.find((x) => x.weekday === i + 1)
    if (!schedule) return { enabled: i < 5, start_time: '08:00', end_time: '17:00', break_start: '12:00', break_end: '13:00', tolerance: '' }
    return {
      enabled: !!d,
      start_time: d?.start_time ?? '08:00',
      end_time: d?.end_time ?? '17:00',
      break_start: d?.breaks[0]?.start_time ?? '',
      break_end: d?.breaks[0]?.end_time ?? '',
      tolerance: d?.late_tolerance_minutes?.toString() ?? '',
    }
  })
}

function ScheduleForm({ schedule, onClose }: { schedule?: WorkSchedule; onClose: () => void }) {
  const save = useSaveSchedule(schedule?.id)
  const [name, setName] = useState(schedule?.name ?? '')
  const [days, setDays] = useState<DayDraft[]>(() => initialDays(schedule))
  const errors = fieldErrors(save.error)
  const update = (i: number, patch: Partial<DayDraft>) => setDays((all) => all.map((d, j) => (j === i ? { ...d, ...patch } : d)))

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate(
      {
        name,
        description: null,
        days: days.flatMap((d, i) => d.enabled ? [{
          weekday: i + 1,
          start_time: d.start_time,
          end_time: d.end_time,
          late_tolerance_minutes: d.tolerance === '' ? null : Number(d.tolerance),
          early_leave_tolerance_minutes: null,
          breaks: d.break_start && d.break_end ? [{ start_time: d.break_start, end_time: d.break_end }] : [],
        }] : []),
      },
      { onSuccess: onClose },
    )
  }

  const dayErrors = Object.entries(errors).filter(([k]) => k.startsWith('days')).map(([, v]) => v)

  return (
    <Dialog title={schedule ? 'Modifier l’horaire' : 'Nouvel horaire'} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        <Field label="Nom" name="name" required value={name} onChange={(e) => setName(e.target.value)} error={errors.name} />
        {dayErrors.length > 0 && <ErrorBox>{dayErrors[0]}</ErrorBox>}
        {errors.days && <ErrorBox>Cochez au moins un jour travaillé.</ErrorBox>}
        <table className="w-full text-sm">
          <thead className="text-left text-xs text-slate-500">
            <tr><th className="py-1">Jour</th><th>Début</th><th>Fin</th><th>Pause</th><th>Tolérance retard (min)</th></tr>
          </thead>
          <tbody>
            {days.map((d, i) => (
              <tr key={WEEKDAYS[i]} className={d.enabled ? '' : 'opacity-50'}>
                <td className="py-1 pr-2">
                  <label className="flex items-center gap-2"><input type="checkbox" checked={d.enabled} onChange={(e) => update(i, { enabled: e.target.checked })} />{WEEKDAYS[i]}</label>
                </td>
                <td><input type="time" aria-label={`Début ${WEEKDAYS[i]}`} disabled={!d.enabled} value={d.start_time} onChange={(e) => update(i, { start_time: e.target.value })} className="rounded border border-slate-300 px-1 py-1" /></td>
                <td><input type="time" aria-label={`Fin ${WEEKDAYS[i]}`} disabled={!d.enabled} value={d.end_time} onChange={(e) => update(i, { end_time: e.target.value })} className="rounded border border-slate-300 px-1 py-1" /></td>
                <td className="whitespace-nowrap">
                  <input type="time" aria-label={`Début de pause ${WEEKDAYS[i]}`} disabled={!d.enabled} value={d.break_start} onChange={(e) => update(i, { break_start: e.target.value })} className="rounded border border-slate-300 px-1 py-1" />
                  <span className="mx-1">–</span>
                  <input type="time" aria-label={`Fin de pause ${WEEKDAYS[i]}`} disabled={!d.enabled} value={d.break_end} onChange={(e) => update(i, { break_end: e.target.value })} className="rounded border border-slate-300 px-1 py-1" />
                  {(d.break_start || d.break_end) && <button type="button" aria-label="Retirer la pause" onClick={() => update(i, { break_start: '', break_end: '' })} className="ml-1 text-slate-400 hover:text-red-600"><Trash2 className="inline size-4" /></button>}
                </td>
                <td><input type="number" min={0} max={240} placeholder="défaut" aria-label={`Tolérance ${WEEKDAYS[i]}`} disabled={!d.enabled} value={d.tolerance} onChange={(e) => update(i, { tolerance: e.target.value })} className="w-20 rounded border border-slate-300 px-1 py-1" /></td>
              </tr>
            ))}
          </tbody>
        </table>
        <p className="text-xs text-slate-500">Une heure de fin plus tôt que l’heure de début correspond à un horaire de nuit (fin le lendemain). Sans tolérance saisie, la valeur des paramètres s’applique.</p>
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>Enregistrer</Btn>
        </div>
      </form>
    </Dialog>
  )
}

function AssignForm({ schedule, onClose }: { schedule: WorkSchedule; onClose: () => void }) {
  const assign = useAssignSchedule(schedule.id)
  const departments = useDepartments({ status: 'active', per_page: 100 })
  const employees = useEmployees({ status: 'active', page: 1 })
  const [mode, setMode] = useState<'department' | 'employees'>('department')
  const [selected, setSelected] = useState<string[]>([])
  const errors = fieldErrors(assign.error)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    assign.mutate(
      {
        ...(mode === 'department' ? { department_id: String(f.get('department_id')) } : { employee_ids: selected }),
        effective_from: String(f.get('effective_from')),
        effective_to: String(f.get('effective_to') ?? '') || null,
      },
      { onSuccess: onClose },
    )
  }

  return (
    <Dialog title={`Affecter « ${schedule.name} »`} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        {assign.isError && <ErrorBox>{Object.values(errors)[0] ?? 'Affectation impossible.'}</ErrorBox>}
        <div className="flex gap-4 text-sm">
          <label className="flex items-center gap-2"><input type="radio" checked={mode === 'department'} onChange={() => setMode('department')} /> Tout un département</label>
          <label className="flex items-center gap-2"><input type="radio" checked={mode === 'employees'} onChange={() => setMode('employees')} /> Des employés choisis</label>
        </div>
        {mode === 'department' ? (
          <Select label="Département" name="department_id" required>
            {departments.data?.data.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
          </Select>
        ) : (
          <fieldset className="max-h-56 space-y-1 overflow-y-auto rounded border border-slate-200 p-2 text-sm">
            <legend className="sr-only">Employés</legend>
            {employees.data?.data.map((em) => (
              <label key={em.id} className="flex items-center gap-2">
                <input type="checkbox" checked={selected.includes(em.id)} onChange={(e) => setSelected((s) => e.target.checked ? [...s, em.id] : s.filter((x) => x !== em.id))} />
                {em.full_name} <span className="text-slate-400">{em.employee_number}</span>
              </label>
            ))}
          </fieldset>
        )}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="À partir du" name="effective_from" type="date" required defaultValue={today()} />
          <Field label="Jusqu’au (facultatif)" name="effective_to" type="date" />
        </div>
        <p className="text-xs text-slate-500">L’horaire en cours de chaque employé se termine la veille ; l’historique est conservé.</p>
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={assign.isPending} disabled={mode === 'employees' && selected.length === 0}>Affecter</Btn>
        </div>
      </form>
    </Dialog>
  )
}
