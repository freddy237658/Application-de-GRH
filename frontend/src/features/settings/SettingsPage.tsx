import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { FormEvent } from 'react'
import { Field } from '../../components/ui/Field'
import { Btn, Card, ErrorBox, Loading, PageHeader, Select } from '../../components/ui/kit'
import { api, fieldErrors, put } from '../../services/api/client'
import type { Settings } from '../../types/hr'

export function SettingsPage() {
  const client = useQueryClient()
  const settings = useQuery({ queryKey: ['settings'], queryFn: () => api<{ data: Settings }>('/admin/settings').then((r) => r.data) })
  const save = useMutation({
    mutationFn: (input: Partial<Settings>) => put<{ data: Settings }>('/admin/settings', input).then((r) => r.data),
    onSuccess: (data) => { client.setQueryData(['settings'], data); client.invalidateQueries({ queryKey: ['session'] }) },
  })
  const errors = fieldErrors(save.error)

  if (settings.isPending) return <Loading />
  if (settings.isError) return <ErrorBox>Impossible de charger les paramètres.</ErrorBox>
  const s = settings.data

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    const n = (k: string) => Number(f.get(k))
    save.mutate({
      name: String(f.get('name')),
      timezone: String(f.get('timezone')),
      late_tolerance_minutes: n('late_tolerance_minutes'),
      early_leave_tolerance_minutes: n('early_leave_tolerance_minutes'),
      early_leave_enabled: f.get('early_leave_enabled') === 'on',
      photo_required: f.get('photo_required') === 'on',
      photo_missing_policy: f.get('photo_missing_policy') as Settings['photo_missing_policy'],
      photo_retention_days: n('photo_retention_days'),
      gps_enabled: f.get('gps_enabled') === 'on',
      pin_fallback_enabled: f.get('pin_fallback_enabled') === 'on',
      geofence_policy: f.get('geofence_policy') as Settings['geofence_policy'],
      express_mode: f.get('express_mode') as Settings['express_mode'],
      express_windows: String(f.get('express_windows') ?? '').split(/[,;\s]+/).map((w) => w.trim()).filter(Boolean),
      open_session_alert_hours: n('open_session_alert_hours'),
      break_on_departure_policy: f.get('break_on_departure_policy') as Settings['break_on_departure_policy'],
      sound_enabled: f.get('sound_enabled') === 'on',
    })
  }

  const check = (name: keyof Settings, label: string) => (
    <label className="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name={name} defaultChecked={Boolean(s[name])} className="size-4" />{label}</label>
  )

  return (
    <>
      <PageHeader title="Paramètres" description="Valeurs par défaut de l’organisation ; chaque horaire peut préciser sa propre tolérance." />
      <form onSubmit={onSubmit} className="max-w-3xl space-y-6">
        {save.isSuccess && <p role="status" className="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">Paramètres enregistrés.</p>}
        {save.isError && <ErrorBox>{Object.values(errors)[0] ?? 'Enregistrement impossible.'}</ErrorBox>}
        <Card className="space-y-4 p-5">
          <h2 className="font-semibold text-slate-900">Organisation</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Nom" name="name" defaultValue={s.name} error={errors.name} />
            <Field label="Fuseau horaire" name="timezone" defaultValue={s.timezone} error={errors.timezone} />
          </div>
        </Card>
        <Card className="space-y-4 p-5">
          <h2 className="font-semibold text-slate-900">Retards et départs</h2>
          <div className="grid gap-4 sm:grid-cols-3">
            <Field label="Tolérance retard (min)" name="late_tolerance_minutes" type="number" min={0} max={240} defaultValue={s.late_tolerance_minutes} />
            <Field label="Tolérance départ anticipé (min)" name="early_leave_tolerance_minutes" type="number" min={0} max={240} defaultValue={s.early_leave_tolerance_minutes} />
            <Field label="Alerte session ouverte après (h)" name="open_session_alert_hours" type="number" min={1} max={48} defaultValue={s.open_session_alert_hours} />
          </div>
          {check('early_leave_enabled', 'Signaler les départs anticipés')}
          <Select label="Départ pendant une pause" name="break_on_departure_policy" defaultValue={s.break_on_departure_policy}>
            <option value="require_close">Refuser tant que la pause n’est pas terminée</option>
            <option value="auto_close">Clôturer la pause automatiquement</option>
          </Select>
        </Card>
        <Card className="space-y-4 p-5">
          <h2 className="font-semibold text-slate-900">Photos et kiosque</h2>
          {check('photo_required', 'Photo à l’arrivée et au départ')}
          <Select label="Si la photo échoue" name="photo_missing_policy" defaultValue={s.photo_missing_policy}>
            <option value="keep_with_anomaly">Garder le pointage et signaler « photo manquante »</option>
            <option value="block">Refuser le pointage</option>
          </Select>
          <Field label="Conservation des photos (jours)" name="photo_retention_days" type="number" min={1} max={3650} defaultValue={s.photo_retention_days} />
          {check('gps_enabled', 'Enregistrer la position GPS du kiosque')}
          <Select label="Pointage hors de la zone du kiosque (zone définie dans Kiosques)" name="geofence_policy" defaultValue={s.geofence_policy ?? 'warn'}>
            <option value="warn">Accepter et signaler aux RH (anomalie « hors zone »)</option>
            <option value="block">Refuser le pointage (une tablette sans position n’est pas bloquée, mais signalée)</option>
            <option value="off">Ne pas contrôler la zone</option>
          </Select>
          {check('sound_enabled', 'Signal sonore au pointage')}
          <div className="grid gap-4 sm:grid-cols-2">
            <Select label="Mode rapide (affluence)" name="express_mode" defaultValue={s.express_mode ?? 'peak'}>
              <option value="peak">Aux heures de pointe</option>
              <option value="always">Toujours</option>
              <option value="off">Jamais</option>
            </Select>
            <Field label="Heures de pointe" name="express_windows" defaultValue={(s.express_windows ?? ['07:30-08:30', '16:30-17:30']).join(', ')}
              placeholder="07:30-08:30, 16:30-17:30" error={errors['express_windows.0'] ?? errors.express_windows} />
          </div>
          <p className="-mt-2 text-xs text-slate-500">En mode rapide, l’action évidente (arrivée, départ) part dès la lecture du badge, la photo est prise en 1 seconde et la tablette lit le badge suivant pendant le message. Un bouton « Pas moi » signale une erreur aux RH.</p>
          {check('pin_fallback_enabled', 'Pointage de secours par matricule et code PIN (badge oublié), avec photo obligatoire')}
        </Card>
        <Btn type="submit" loading={save.isPending}>Enregistrer les paramètres</Btn>
      </form>
    </>
  )
}
