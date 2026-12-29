import { describe, expect, it } from 'vitest'
import type { Device } from '../../types/hr'
import { distanceLabel, zoneState } from './zone'

const base = { id: 'd1', name: 'Accueil', status: 'active', online: true } as Device
const zone = { latitude: 4.0511, longitude: 9.7679, radius_m: 150 }
const at = (status: 'inside' | 'outside' | 'imprecise', distance: number) =>
  ({ ...base, zone, last_position: { latitude: 4, longitude: 9, accuracy_m: 15, at: null, zone_status: { status, distance } } }) as Device

describe('Zone GPS des kiosques', () => {
  it('affiche les distances en mètres puis en kilomètres', () => {
    expect(distanceLabel(42.4)).toBe('42 m')
    expect(distanceLabel(1373)).toBe('1,4 km')
  })

  it('résume l’état de la tablette par rapport à sa zone', () => {
    expect(zoneState(base).label).toBe('Pas de zone')
    expect(zoneState({ ...base, zone }).label).toBe('Position inconnue')
    expect(zoneState(at('inside', 40))).toMatchObject({ label: 'Dans la zone', detail: 'à 40 m du centre' })
    expect(zoneState(at('outside', 1373))).toMatchObject({ label: 'Hors zone', detail: 'à 1,4 km du centre' })
    expect(zoneState(at('imprecise', 300)).label).toBe('Position imprécise')
  })
})
