import Dexie, { type EntityTable } from 'dexie'

/** Données locales du kiosque (IndexedDB). Le jeton d'appareil n'est jamais écrit dans les journaux. */
export type KioskMeta = { key: string; value: unknown }
export type RegistryEntry = {
  hash: string
  badge_number: string
  expires_at: string | null
  employee: { id: string; name: string; employee_number: string; job_title: string | null; department: string | null }
}
export type RefusedEntry = { hash: string; reason: string }
export type EventType = 'arrival' | 'break_start' | 'break_end' | 'departure'
export type PresenceEntry = { employee_id: string; state: 'working' | 'on_break' | 'closed'; service_date: string; opened_at: string | null; closed_at: string | null }
/** Pointage mis en file : écrit sur la tablette avant toute confirmation, effacé seulement après réponse du serveur. */
export type OutboxEntry = {
  uuid: string
  sequence: number
  /** QR du badge, ou vide pour un pointage par code PIN (le ticket signé le remplace ; le code n'est jamais gardé). */
  qr: string
  pinTicket?: string | null
  employeeId?: string
  type: EventType
  selectionMode: 'auto' | 'manual'
  occurredAt: string
  /** JPEG en octets (un Blob n'est pas conservé partout de façon fiable dans IndexedDB). */
  photo: ArrayBuffer | null
  gps: { latitude: number; longitude: number; accuracy: number; capturedAt: string } | null
  wasOffline: boolean
  registryStale: boolean
  clockOffsetSeconds: number | null
  employeeName: string
  attempts: number
  lastError: string | null
}
/** Pointage refusé par le serveur à la synchronisation : conservé et signalé, jamais effacé en silence. */
export type FailedEntry = Omit<OutboxEntry, 'photo' | 'qr' | 'pinTicket'> & { code: string; message: string; failedAt: string }

export class KioskDb extends Dexie {
  meta!: EntityTable<KioskMeta, 'key'>
  registry!: EntityTable<RegistryEntry, 'hash'>
  refused!: EntityTable<RefusedEntry, 'hash'>
  presence!: EntityTable<PresenceEntry, 'employee_id'>
  outbox!: EntityTable<OutboxEntry, 'uuid'>
  failed!: EntityTable<FailedEntry, 'uuid'>

  constructor() {
    super('innovpointage-kiosk')
    this.version(1).stores({ meta: '&key', registry: '&hash, employee.id', refused: '&hash' })
    this.version(2).stores({ presence: '&employee_id', outbox: '&uuid, sequence', failed: '&uuid' })
  }
}

export const kioskDb = new KioskDb()

export async function getMeta<T>(key: string): Promise<T | undefined> {
  return (await kioskDb.meta.get(key))?.value as T | undefined
}

export async function setMeta(key: string, value: unknown): Promise<void> {
  await kioskDb.meta.put({ key, value })
}

/**
 * Désenrôlement : efface le jeton, le registre, la configuration et les états de présence.
 * Les pointages encore en file sont gardés (avec leur numérotation) pour être envoyés après un nouveau jumelage (§12.3).
 */
export async function wipeKiosk(): Promise<void> {
  await kioskDb.transaction('rw', [kioskDb.meta, kioskDb.registry, kioskDb.refused, kioskDb.presence], async () => {
    const sequence = await getMeta<number>('sequence')
    await kioskDb.meta.clear()
    if (sequence) await setMeta('sequence', sequence)
    await kioskDb.registry.clear()
    await kioskDb.refused.clear()
    await kioskDb.presence.clear()
  })
}
