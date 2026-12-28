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

export class KioskDb extends Dexie {
  meta!: EntityTable<KioskMeta, 'key'>
  registry!: EntityTable<RegistryEntry, 'hash'>
  refused!: EntityTable<RefusedEntry, 'hash'>

  constructor() {
    super('innovpointage-kiosk')
    this.version(1).stores({ meta: '&key', registry: '&hash, employee.id', refused: '&hash' })
  }
}

export const kioskDb = new KioskDb()

export async function getMeta<T>(key: string): Promise<T | undefined> {
  return (await kioskDb.meta.get(key))?.value as T | undefined
}

export async function setMeta(key: string, value: unknown): Promise<void> {
  await kioskDb.meta.put({ key, value })
}

/** Désenrôlement : efface tout ce que la tablette sait (jeton, registre, configuration). */
export async function wipeKiosk(): Promise<void> {
  await kioskDb.transaction('rw', kioskDb.meta, kioskDb.registry, kioskDb.refused, async () => {
    await kioskDb.meta.clear()
    await kioskDb.registry.clear()
    await kioskDb.refused.clear()
  })
}
