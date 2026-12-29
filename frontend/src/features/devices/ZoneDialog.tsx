import { lazy, Suspense, useState } from 'react'
import { LocateFixed } from 'lucide-react'
import { Btn, Dialog, ErrorBox, Loading } from '../../components/ui/kit'
import { ApiError } from '../../services/api/client'
import type { Device } from '../../types/hr'
import { useDeviceZone } from './api'
import { distanceLabel } from './zone'

const ZoneMap = lazy(() => import('./ZoneMap'))

/** Douala, quand ni zone ni position de tablette ne sont connues. */
const DEFAULT_CENTER = { latitude: 4.0511, longitude: 9.7679 }
const DEFAULT_RADIUS = 150

export function ZoneDialog({ device, onClose }: { device: Device; onClose: () => void }) {
  const { save, remove } = useDeviceZone(device.id)
  const tablet = device.last_position ?? null
  const [center, setCenter] = useState(() => device.zone ?? (tablet ? { latitude: tablet.latitude, longitude: tablet.longitude } : DEFAULT_CENTER))
  const [radius, setRadius] = useState(device.zone?.radius_m ?? DEFAULT_RADIUS)
  const error = save.error ?? remove.error
  const round = (v: number) => Math.round(v * 1e6) / 1e6

  return (
    <Dialog title={`Zone du kiosque « ${device.name} »`} open onClose={onClose}>
      <div className="space-y-4">
        <p className="text-sm text-slate-600">
          Cliquez sur la carte pour placer le centre, puis réglez le rayon. Un pointage fait par cette tablette hors du cercle est signalé aux RH (ou refusé, selon les Paramètres).
        </p>
        {error && <ErrorBox>{error instanceof ApiError ? (Object.values(error.errors)[0]?.[0] ?? error.message) : 'Enregistrement impossible.'}</ErrorBox>}
        <Suspense fallback={<div className="h-80"><Loading /></div>}>
          <ZoneMap center={center} radius={radius} tablet={tablet} onPick={(p) => setCenter({ latitude: round(p.latitude), longitude: round(p.longitude) })} />
        </Suspense>
        <div className="grid gap-4 sm:grid-cols-3">
          <label className="block text-sm">
            <span className="text-slate-700">Latitude</span>
            <input type="number" step="0.000001" value={center.latitude} aria-label="Latitude"
              onChange={(e) => setCenter((c) => ({ ...c, latitude: Number(e.target.value) }))}
              className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-sm" />
          </label>
          <label className="block text-sm">
            <span className="text-slate-700">Longitude</span>
            <input type="number" step="0.000001" value={center.longitude} aria-label="Longitude"
              onChange={(e) => setCenter((c) => ({ ...c, longitude: Number(e.target.value) }))}
              className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 font-mono text-sm" />
          </label>
          <label className="block text-sm">
            <span className="text-slate-700">Rayon : <strong>{distanceLabel(radius)}</strong></span>
            <input type="range" min={20} max={2000} step={10} value={radius} aria-label="Rayon en mètres"
              onChange={(e) => setRadius(Number(e.target.value))} className="mt-3 w-full" />
          </label>
        </div>
        {tablet ? (
          <div className="flex flex-wrap items-center justify-between gap-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
            <span>Dernière position de la tablette{tablet.accuracy_m !== null ? `, précise à ${distanceLabel(tablet.accuracy_m)}` : ''}{tablet.at ? `, le ${new Date(tablet.at).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}` : ''}.</span>
            <Btn type="button" variant="secondary" onClick={() => setCenter({ latitude: tablet.latitude, longitude: tablet.longitude })}>
              <LocateFixed className="size-4" /> Centrer sur la tablette
            </Btn>
          </div>
        ) : (
          <p className="rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600">La tablette n’a encore envoyé aucune position. Vérifiez que la localisation est autorisée pour le navigateur sur la tablette.</p>
        )}
        <div className="flex flex-wrap justify-between gap-2">
          <div>
            {device.zone && <Btn type="button" variant="danger" loading={remove.isPending}
              onClick={() => { if (window.confirm('Supprimer la zone ? Les pointages ne seront plus contrôlés.')) remove.mutate(undefined, { onSuccess: onClose }) }}>Supprimer la zone</Btn>}
          </div>
          <div className="flex gap-2">
            <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
            <Btn type="button" loading={save.isPending} onClick={() => save.mutate({ ...center, radius_m: radius }, { onSuccess: onClose })}>Enregistrer la zone</Btn>
          </div>
        </div>
      </div>
    </Dialog>
  )
}
