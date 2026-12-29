import { useEffect, useState, type FormEvent } from 'react'
import { Plus, Tablet } from 'lucide-react'
import { useQueryClient } from '@tanstack/react-query'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Loading, PageHeader, Table } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import type { Device } from '../../types/hr'
import { usePairingCode, useDevices, useRevokeDevice, useSaveDevice } from './api'
import { zoneState } from './zone'
import { ZoneDialog } from './ZoneDialog'

function lastSeen(value: string | null): string {
  if (!value) return 'jamais'
  const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60_000)
  if (minutes < 1) return 'à l’instant'
  if (minutes < 60) return `il y a ${minutes} min`
  if (minutes < 48 * 60) return `il y a ${Math.round(minutes / 60)} h`
  return new Date(value).toLocaleDateString('fr-FR')
}

function State({ d }: { d: Device }) {
  const [label, style] = d.status === 'revoked' ? ['Révoqué', 'bg-slate-100 text-slate-600']
    : d.status === 'pending' ? ['À jumeler', 'bg-amber-50 text-amber-800']
    : d.online ? ['En ligne', 'bg-green-50 text-green-800'] : ['Hors ligne', 'bg-red-50 text-red-800']
  return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${style}`}>{label}</span>
}

function ZoneCell({ d }: { d: Device }) {
  const z = zoneState(d)
  return (
    <>
      <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${z.tone}`}>{z.label}</span>
      {z.detail && <p className="mt-1 text-xs text-slate-500">{z.detail}</p>}
    </>
  )
}

export function DevicesPage() {
  const devices = useDevices()
  const revoke = useRevokeDevice()
  const [editing, setEditing] = useState<Device | 'new' | null>(null)
  const [pairing, setPairing] = useState<Device | null>(null)
  const [zoning, setZoning] = useState<Device | null>(null)

  const onRevoke = (d: Device) => {
    const queue = d.last_known_queue_size ?? 0
    const warning = queue > 0
      ? `\n\nAttention : ce kiosque signalait ${queue} pointage(s) non envoyé(s). Reconnectez-le à Internet avant de le révoquer, sinon ils seront perdus.`
      : ''
    if (window.confirm(`Révoquer le kiosque « ${d.name} » ? Il ne pourra plus échanger avec le serveur.${warning}`)) revoke.mutate(d.id)
  }

  return (
    <>
      <PageHeader
        title="Kiosques"
        description="Tablettes de pointage. Un kiosque n’a accès qu’au pointage, jamais à l’administration."
        actions={<Btn onClick={() => setEditing('new')}><Plus className="size-4" /> Nouveau kiosque</Btn>}
      />
      {revoke.isError && <div className="mb-4"><ErrorBox>{revoke.error instanceof ApiError ? revoke.error.message : 'Révocation impossible.'}</ErrorBox></div>}
      {devices.isPending ? <Loading /> : devices.isError ? <ErrorBox>Impossible de charger les kiosques.</ErrorBox> : (
        <Table head={['Kiosque', 'État', 'Dernier contact', 'Zone GPS', 'Version', 'File en attente', '']} empty={devices.data.length === 0}>
          {devices.data.map((d) => (
            <tr key={d.id} className="hover:bg-slate-50">
              <td className="px-4 py-3">
                <p className="font-medium text-slate-900">{d.name}</p>
                {d.location_label && <p className="text-xs text-slate-500">{d.location_label}</p>}
              </td>
              <td className="px-4 py-3"><State d={d} /></td>
              <td className="px-4 py-3 text-slate-600">
                {lastSeen(d.last_seen_at)}
                {d.last_clock_skew_seconds !== null && Math.abs(d.last_clock_skew_seconds) > 120 && (
                  <p className="text-xs text-amber-700">Horloge décalée de {Math.round(d.last_clock_skew_seconds / 60)} min</p>
                )}
              </td>
              <td className="px-4 py-3"><ZoneCell d={d} /></td>
              <td className="px-4 py-3 text-slate-600">{d.app_version ?? '—'}</td>
              <td className="px-4 py-3">{d.last_known_queue_size ?? '—'}</td>
              <td className="space-x-3 px-4 py-3 text-right whitespace-nowrap">
                {d.status !== 'revoked' && (
                  <>
                    <button type="button" className="text-brand-700 hover:underline" onClick={() => setPairing(d)}>{d.status === 'pending' ? 'Jumeler' : 'Re-jumeler'}</button>
                    <button type="button" className="text-brand-700 hover:underline" onClick={() => setEditing(d)}>Modifier</button>
                    <button type="button" className="text-brand-700 hover:underline" onClick={() => setZoning(d)}>Zone</button>
                    <button type="button" className="text-red-700 hover:underline" onClick={() => onRevoke(d)}>Révoquer</button>
                  </>
                )}
              </td>
            </tr>
          ))}
        </Table>
      )}
      {editing && <DeviceForm device={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onCreated={(d) => setPairing(d)} />}
      {pairing && <PairingDialog device={pairing} onClose={() => setPairing(null)} />}
      {zoning && <ZoneDialog device={zoning} onClose={() => setZoning(null)} />}
    </>
  )
}

function DeviceForm({ device, onClose, onCreated }: { device?: Device; onClose: () => void; onCreated: (d: Device) => void }) {
  const save = useSaveDevice(device?.id)
  const errors = fieldErrors(save.error)
  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    save.mutate(
      { name: String(f.get('name')), location_label: String(f.get('location_label') ?? '') || null },
      { onSuccess: (r) => { onClose(); if (!device) onCreated(r.data) } },
    )
  }
  return (
    <Dialog title={device ? 'Modifier le kiosque' : 'Nouveau kiosque'} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        <Field label="Nom" name="name" required defaultValue={device?.name} placeholder="Accueil siège" error={errors.name} />
        <Field label="Lieu (facultatif)" name="location_label" defaultValue={device?.location_label ?? ''} placeholder="Rez-de-chaussée, entrée principale" error={errors.location_label} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>{device ? 'Enregistrer' : 'Créer et jumeler'}</Btn>
        </div>
      </form>
    </Dialog>
  )
}

/** Affiche le code à saisir sur la tablette, avec le temps restant ; se ferme quand la tablette est jumelée. */
function PairingDialog({ device, onClose }: { device: Device; onClose: () => void }) {
  const code = usePairingCode()
  const client = useQueryClient()
  const devices = useDevices()
  const [now, setNow] = useState(() => Date.now())
  const { mutate } = code

  useEffect(() => { mutate(device.id) }, [device.id, mutate])
  useEffect(() => {
    const t = setInterval(() => { setNow(Date.now()); client.invalidateQueries({ queryKey: ['devices'] }) }, 3000)
    return () => clearInterval(t)
  }, [client])

  const remaining = code.data ? Math.max(0, Math.round((new Date(code.data.expires_at).getTime() - now) / 1000)) : 0
  const live = devices.data?.find((d) => d.id === device.id)
  const paired = !!(code.data && live?.paired_at && new Date(live.paired_at).getTime() > new Date(code.data.expires_at).getTime() - code.data.ttl_seconds * 1000)

  return (
    <Dialog title={`Jumeler « ${device.name} »`} open onClose={onClose}>
      {paired ? (
        <div className="space-y-4 text-center">
          <p className="text-lg font-semibold text-green-800">Tablette jumelée</p>
          <p className="text-sm text-slate-600">Le kiosque est prêt. Vous pouvez fermer cette fenêtre.</p>
          <Btn onClick={onClose}>Fermer</Btn>
        </div>
      ) : code.isError ? (
        <ErrorBox>{code.error instanceof ApiError ? (Object.values(code.error.errors)[0]?.[0] ?? code.error.message) : 'Code impossible à générer.'}</ErrorBox>
      ) : !code.data ? <Loading /> : (
        <div className="space-y-5">
          <ol className="list-decimal space-y-1 pl-5 text-sm text-slate-700">
            <li>Sur la tablette, ouvrez Chrome à l’adresse <strong>{window.location.origin}/kiosk</strong>.</li>
            <li>Saisissez ce code :</li>
          </ol>
          <div className="flex items-center justify-center gap-3">
            <Tablet className="size-8 text-brand-700" aria-hidden />
            <p className="font-mono text-4xl font-semibold tracking-[0.2em] text-slate-900" aria-label="Code de jumelage">{code.data.code}</p>
          </div>
          {remaining > 0 ? (
            <p className="text-center text-sm text-slate-600">Valable encore {Math.floor(remaining / 60)}:{String(remaining % 60).padStart(2, '0')} · usage unique</p>
          ) : (
            <div className="text-center">
              <p className="mb-2 text-sm text-red-700">Code expiré.</p>
              <Btn variant="secondary" onClick={() => mutate(device.id)}>Nouveau code</Btn>
            </div>
          )}
          {device.status === 'active' && <p className="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">Ce kiosque est déjà jumelé : la tablette actuelle sera déconnectée dès que le nouveau code sera utilisé.</p>}
        </div>
      )}
    </Dialog>
  )
}
