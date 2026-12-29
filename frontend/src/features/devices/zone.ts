import type { Device } from '../../types/hr'

export function distanceLabel(m: number): string {
  return m >= 1000 ? `${(m / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} km` : `${Math.round(m)} m`
}

/** Libellé et couleur de l'état de zone d'un kiosque (dernière position connue de la tablette). */
export function zoneState(d: Device): { label: string; detail?: string; tone: string } {
  if (!d.zone) return { label: 'Pas de zone', tone: 'bg-slate-100 text-slate-600' }
  const z = d.last_position?.zone_status
  if (!z) return { label: 'Position inconnue', detail: 'La tablette n’envoie pas de position', tone: 'bg-slate-100 text-slate-700' }
  const detail = z.distance !== null ? `à ${distanceLabel(z.distance)} du centre` : undefined
  if (z.status === 'inside') return { label: 'Dans la zone', detail, tone: 'bg-green-50 text-green-800' }
  if (z.status === 'outside') return { label: 'Hors zone', detail, tone: 'bg-red-50 text-red-800' }
  return { label: 'Position imprécise', detail, tone: 'bg-amber-50 text-amber-800' }
}
