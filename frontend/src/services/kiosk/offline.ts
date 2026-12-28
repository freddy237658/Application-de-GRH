import { ApiError } from '../api/client'
import { sendQueued, hashQr, nextSequence, type AttendanceResult, type GpsFix, type Presence, type ResolvedBadge } from './client'
import { getMeta, kioskDb, type EventType, type OutboxEntry, type PresenceEntry } from './db'

// Mode hors ligne (cahier §7) : file locale, registre local, synchronisation.

export const DEFAULT_QUEUE_LIMIT = 100
export const DEFAULT_QUEUE_WARNING = 80

export class QueueFull extends Error {}
export class OfflineRefusal extends Error {
  readonly code: string
  constructor(code: string, message: string) { super(message); this.code = code }
}

/** Écrit le pointage sur la tablette avant toute confirmation (§7.1). Bloque si la file est pleine, n'efface jamais. */
export async function enqueue(input: {
  qr: string; type: EventType; selectionMode: 'auto' | 'manual'; photo: Blob | null; gps: GpsFix | null; employeeName: string; offline: boolean; limit?: number
  employeeId?: string; pinTicket?: string | null
}): Promise<OutboxEntry> {
  const limit = input.limit ?? DEFAULT_QUEUE_LIMIT
  if ((await kioskDb.outbox.count()) >= limit) throw new QueueFull('Mémoire de pointage pleine : reconnectez la tablette à Internet avant de continuer.')
  const entry: OutboxEntry = {
    uuid: crypto.randomUUID(),
    sequence: await nextSequence(),
    qr: input.qr.trim(),
    pinTicket: input.pinTicket ?? null,
    employeeId: input.employeeId,
    type: input.type,
    selectionMode: input.selectionMode,
    occurredAt: new Date().toISOString(),
    photo: input.photo ? await input.photo.arrayBuffer() : null,
    gps: input.gps ? { latitude: input.gps.latitude, longitude: input.gps.longitude, accuracy: input.gps.accuracy, capturedAt: input.gps.capturedAt } : null,
    wasOffline: input.offline,
    registryStale: false,
    clockOffsetSeconds: (await getMeta<number>('clock_offset_seconds')) ?? null,
    employeeName: input.employeeName,
    attempts: 0,
    lastError: null,
  }
  await kioskDb.outbox.add(entry)
  return entry
}

/** Après la réponse du serveur : l'événement quitte la file. */
export async function settle(uuid: string): Promise<void> {
  await kioskDb.outbox.delete(uuid)
}

/** Réseau coupé pendant l'envoi direct : l'événement reste en file et sera envoyé comme pointage hors ligne. */
export async function deferToQueue(uuid: string): Promise<void> {
  await kioskDb.outbox.update(uuid, { wasOffline: true, attempts: 1, lastError: 'network' })
}

export function isNetworkError(err: unknown): boolean {
  return !(err instanceof ApiError) || err.status >= 500 || err.status === 429 || err.status === 408
}

export type FlushResult = { sent: number; conflicts: number; failed: number; remaining: number; stoppedBy: 'network' | 'unauthorized' | null }

let flushing: Promise<FlushResult> | null = null

/**
 * Envoie la file dans l'ordre des numéros (traitement déterministe, §7.3), un lot par passage.
 * Accepté, doublon ou conflit : l'événement quitte la file. Refus définitif : il passe dans « refusés », visible.
 */
export function flushQueue(): Promise<FlushResult> {
  flushing ??= run().finally(() => { flushing = null })
  return flushing
}

async function run(): Promise<FlushResult> {
  const batch = crypto.randomUUID()
  const result: FlushResult = { sent: 0, conflicts: 0, failed: 0, remaining: 0, stoppedBy: null }
  const entries = await kioskDb.outbox.orderBy('sequence').toArray()

  for (const entry of entries) {
    const queued = { ...entry, wasOffline: true }
    try {
      let r: AttendanceResult
      try {
        r = await sendQueued(queued, batch)
      } catch (err) {
        // Numéro déjà connu du serveur (tablette réenrôlée) : nouveau numéro, même événement.
        if (!(err instanceof ApiError && err.code === 'sequence_reused')) throw err
        queued.sequence = await nextSequence()
        await kioskDb.outbox.update(entry.uuid, { sequence: queued.sequence })
        r = await sendQueued(queued, batch)
      }
      await kioskDb.outbox.delete(entry.uuid)
      result.sent += 1
      if (r.status === 'conflict') result.conflicts += 1
      await rememberPresenceAfter(queued)
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { result.stoppedBy = 'unauthorized'; break }
      if (isNetworkError(err)) {
        await kioskDb.outbox.update(entry.uuid, { attempts: entry.attempts + 1, lastError: 'network' })
        result.stoppedBy = 'network'
        break
      }
      const e = err as ApiError
      await kioskDb.transaction('rw', kioskDb.outbox, kioskDb.failed, async () => {
        const { photo: _photo, qr: _qr, pinTicket: _ticket, ...rest } = queued
        void _photo; void _qr; void _ticket
        await kioskDb.failed.put({ ...rest, code: e.code ?? 'rejected', message: e.message, failedAt: new Date().toISOString() })
        await kioskDb.outbox.delete(entry.uuid)
      })
      result.failed += 1
    }
  }
  result.remaining = await kioskDb.outbox.count()
  if (result.sent > 0) await kioskDb.meta.put({ key: 'last_queue_sync', value: new Date().toISOString() })
  return result
}

async function rememberPresenceAfter(entry: OutboxEntry): Promise<void> {
  const id = entry.employeeId ?? (entry.qr ? (await kioskDb.registry.get(await hashQr(entry.qr)))?.employee.id : undefined)
  if (id) await recordLocalPresence(id, entry.type, entry.occurredAt)
}

/** Met à jour l'état de présence connu de la tablette après un pointage confirmé. */
export async function recordLocalPresence(employeeId: string, type: EventType, at: string, timeZone = 'Africa/Douala'): Promise<void> {
  const current = await kioskDb.presence.get(employeeId)
  const serviceDate = type === 'arrival' || !current ? localDate(at, timeZone) : current.service_date
  const next: PresenceEntry = {
    employee_id: employeeId,
    service_date: serviceDate,
    state: type === 'departure' ? 'closed' : type === 'break_start' ? 'on_break' : 'working',
    opened_at: type === 'arrival' ? at : current?.opened_at ?? null,
    closed_at: type === 'departure' ? at : null,
  }
  await kioskDb.presence.put(next)
}

export function localDate(iso: string, timeZone: string): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(iso))
}

/** Une session ouverte depuis plus de 20 h n'est plus crue : l'action reste au choix de l'employé. */
const OPEN_SESSION_TRUST_MS = 20 * 3600_000

/** Règles du §4.2 appliquées localement, à partir du dernier état connu. */
export function localPresence(entry: PresenceEntry | undefined, now: Date, timeZone: string): Presence {
  const today = localDate(now.toISOString(), timeZone)
  const fresh = entry?.opened_at ? now.getTime() - new Date(entry.opened_at).getTime() < OPEN_SESSION_TRUST_MS : false
  if (entry && entry.state === 'working' && fresh) return { state: 'working', proposed: null, allowed: ['break_start', 'departure'], opened_at: entry.opened_at, closed_at: null }
  if (entry && entry.state === 'on_break' && fresh) return { state: 'on_break', proposed: 'break_end', allowed: ['break_end'], opened_at: entry.opened_at, closed_at: null }
  if (entry && entry.state === 'closed' && entry.service_date === today) return { state: 'closed', proposed: null, allowed: [], opened_at: entry.opened_at, closed_at: entry.closed_at }
  return { state: 'absent', proposed: 'arrival', allowed: ['arrival', 'departure'], opened_at: null, closed_at: null }
}

/**
 * Vérification du badge sans réseau : registre local valide uniquement (§7.2).
 * Registre périmé : refus prudent, une révocation récente pourrait être inconnue.
 */
export async function resolveOffline(qr: string, now = new Date(), timeZone = 'Africa/Douala'): Promise<ResolvedBadge> {
  const hash = await hashQr(qr)
  const refused = await kioskDb.refused.get(hash)
  if (refused) throw new OfflineRefusal(refused.reason, refusalText[refused.reason] ?? 'Badge refusé. Adressez-vous aux RH.')
  const validUntil = await getMeta<string>('registry_valid_until')
  if (!validUntil || new Date(validUntil).getTime() < now.getTime()) {
    throw new OfflineRefusal('registry_stale', 'Pas de réseau et liste des badges trop ancienne : pointage impossible. Signalez votre heure aux RH.')
  }
  const entry = await kioskDb.registry.get(hash)
  if (!entry) throw new OfflineRefusal('badge_unknown', 'Badge inconnu de cette tablette. Adressez-vous aux RH.')
  if (entry.expires_at && new Date(entry.expires_at).getTime() < now.getTime()) throw new OfflineRefusal('badge_expired', refusalText.badge_expired)

  const [first] = entry.employee.name.split(' ')
  return {
    badge: { number: entry.badge_number, expires_at: entry.expires_at },
    employee: { id: entry.employee.id, name: entry.employee.name, first_name: first, employee_number: entry.employee.employee_number, job_title: entry.employee.job_title },
    presence: localPresence(await kioskDb.presence.get(entry.employee.id), now, timeZone),
  }
}

const refusalText: Record<string, string> = {
  badge_revoked: 'Badge révoqué. Adressez-vous aux RH.',
  badge_expired: 'Badge expiré. Adressez-vous aux RH.',
  employee_inactive: 'Employé désactivé. Adressez-vous aux RH.',
}
