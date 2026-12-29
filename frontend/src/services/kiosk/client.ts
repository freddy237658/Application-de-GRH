import { ApiError } from '../api/client'
import { currentFix } from './gps'
import { getMeta, kioskDb, setMeta, type EventType, type OutboxEntry, type PresenceEntry, type RefusedEntry, type RegistryEntry } from './db'

// Client de l'API kiosque : jeton d'appareil en en-tête, jamais de cookie de session.
export const KIOSK_APP_VERSION = '0.3.0'

export type KioskIdentity = {
  device: { id: string; name: string; location_label: string | null }
  organization: { id: string; name: string; timezone?: string }
}
export type KioskConfig = KioskIdentity & {
  settings: { photo_required: boolean; gps_enabled: boolean; sound_enabled: boolean; offline_queue_limit: number; offline_queue_warning: number; registry_ttl_hours: number; clock_skew_threshold_seconds: number; pin_enabled?: boolean; express_mode?: 'off' | 'peak' | 'always'; express_windows?: string[] }
  server_time: string
  last_sequence?: number
}

/** Délai au-delà duquel le réseau est jugé coupé (la file locale prend le relais). */
export const NETWORK_TIMEOUT_MS = 6_000

async function call<T>(path: string, init: RequestInit = {}, token?: string): Promise<T> {
  const isForm = init.body instanceof FormData
  const response = await fetch(`/api/v1/kiosk${path}`, {
    signal: AbortSignal.timeout(NETWORK_TIMEOUT_MS),
    ...init,
    credentials: 'omit',
    headers: {
      Accept: 'application/json',
      // Pour un envoi multipart (photo), le navigateur pose lui-même le Content-Type et sa frontière.
      ...(isForm ? {} : { 'Content-Type': 'application/json' }),
      ...(token ? { Authorization: `Device ${token}` } : {}),
    },
  })
  const body = await response.json().catch(() => ({}))
  if (!response.ok) throw new ApiError(response.status, body.code, body.message ?? 'Erreur inattendue', body.errors ?? {})
  return body as T
}

async function token(): Promise<string> {
  const t = await getMeta<string>('token')
  if (!t) throw new ApiError(401, 'device_unauthenticated', 'Kiosque non jumelé.')
  return t
}

export async function pairKiosk(code: string): Promise<KioskIdentity> {
  const result = await call<KioskIdentity & { token: string }>('/pair', { method: 'POST', body: JSON.stringify({ code, app_version: KIOSK_APP_VERSION }) })
  await setMeta('token', result.token)
  await setMeta('identity', { device: result.device, organization: result.organization })
  return { device: result.device, organization: result.organization }
}

export async function fetchConfig(): Promise<KioskConfig> {
  const config = await call<KioskConfig>('/config', {}, await token())
  await setMeta('identity', { device: config.device, organization: config.organization })
  await setMeta('config', config)
  await rememberClock(config.server_time)
  // Après un réenrôlement, ne jamais réutiliser un numéro déjà reçu par le serveur.
  if (config.last_sequence) {
    await kioskDb.transaction('rw', kioskDb.meta, async () => {
      const local = (await getMeta<number>('sequence')) ?? 0
      if (config.last_sequence! > local) await setMeta('sequence', config.last_sequence)
    })
  }
  return config
}

/** Écart entre l'horloge de la tablette et celle du serveur au dernier contact, joint aux pointages hors ligne (§7.4). */
async function rememberClock(serverTime: string): Promise<void> {
  await setMeta('clock_offset_seconds', Math.round((Date.now() - new Date(serverTime).getTime()) / 1000))
}

export async function sendHeartbeat(queueSize: number): Promise<{ server_time: string; clock_suspect: boolean }> {
  const fix = currentFix()
  const position = fix ? { latitude: Number(fix.latitude.toFixed(6)), longitude: Number(fix.longitude.toFixed(6)), gps_accuracy_m: Number(fix.accuracy.toFixed(2)), gps_captured_at: fix.capturedAt } : {}
  const r = await call<{ server_time: string; clock_suspect: boolean }>('/heartbeat', { method: 'POST', body: JSON.stringify({ app_version: KIOSK_APP_VERSION, queue_size: queueSize, device_time: new Date().toISOString(), ...position }) }, await token())
  await rememberClock(r.server_time)
  return r
}

/** Recharge le registre local (empreintes de badges → employé) et sa date de validité. */
export async function syncRegistry(): Promise<{ count: number; valid_until: string }> {
  const r = await call<{ generated_at: string; valid_until: string; badges: RegistryEntry[]; refused: RefusedEntry[]; presence?: PresenceEntry[] }>('/registry', {}, await token())
  await kioskDb.transaction('rw', [kioskDb.registry, kioskDb.refused, kioskDb.meta, kioskDb.presence], async () => {
    await kioskDb.registry.clear()
    await kioskDb.registry.bulkPut(r.badges)
    await kioskDb.refused.clear()
    await kioskDb.refused.bulkPut(r.refused)
    await kioskDb.presence.clear()
    await kioskDb.presence.bulkPut(r.presence ?? [])
    await setMeta('registry_valid_until', r.valid_until)
    await setMeta('last_sync', r.generated_at)
  })
  return { count: r.badges.length, valid_until: r.valid_until }
}

/** Empreinte SHA-256 d'un QR lu, identique à celle du serveur. */
export async function hashQr(qr: string): Promise<string> {
  const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(qr.trim()))
  return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('')
}

export type { EventType }
export type Presence = {
  state: 'absent' | 'working' | 'on_break' | 'closed'
  proposed: EventType | null
  allowed: EventType[]
  opened_at: string | null
  closed_at: string | null
}
export type ResolvedBadge = {
  badge: { number: string; expires_at: string | null } | null
  employee: { id: string; name: string; first_name: string; employee_number: string; job_title: string | null }
  presence: Presence
}
export type AttendanceResult = {
  status: 'accepted' | 'duplicate' | 'conflict'
  message: string
  event: { id: string; type: EventType; label: string; occurred_at: string; capture_status: string }
  employee: ResolvedBadge['employee']
  session?: { state: string; late_minutes: number; early_leave_minutes: number | null; net_minutes: number | null; is_off_schedule: boolean }
  code?: string
}
export type GpsFix = { latitude: number; longitude: number; accuracy: number; capturedAt: string }

/** « Pas moi / annuler » juste après un pointage : signalé aux RH, le journal n'est jamais effacé. */
export async function disputeEvent(uuid: string): Promise<{ message: string }> {
  return call(`/attendance/${uuid}/dispute`, { method: 'POST' }, await token())
}

/** Sans badge : matricule + code PIN (en ligne seulement). Renvoie la même réponse qu'un badge, avec un ticket signé. */
export async function resolvePin(employeeNumber: string, pin: string): Promise<ResolvedBadge & { pin_ticket: string }> {
  return call('/pin/resolve', { method: 'POST', body: JSON.stringify({ employee_number: employeeNumber.trim(), pin }) }, await token())
}

/** Vérifie un badge lu et renvoie l'état de présence de l'employé avec l'action proposée. */
export async function resolveBadge(qr: string): Promise<ResolvedBadge> {
  return call('/badges/resolve', { method: 'POST', body: JSON.stringify({ qr: qr.trim() }) }, await token())
}

/** Numéro de séquence local, strictement croissant et conservé avant l'envoi (jamais réutilisé). */
export async function nextSequence(): Promise<number> {
  return kioskDb.transaction('rw', kioskDb.meta, async () => {
    const next = ((await getMeta<number>('sequence')) ?? 0) + 1
    await setMeta('sequence', next)
    return next
  })
}

/** Envoie un pointage de la file locale. Le même event_uuid peut être renvoyé sans créer de doublon. */
export async function sendQueued(entry: OutboxEntry, batchUuid?: string): Promise<AttendanceResult> {
  const form = new FormData()
  if (entry.pinTicket) form.append('pin_ticket', entry.pinTicket)
  else form.append('qr', entry.qr)
  form.append('event_uuid', entry.uuid)
  form.append('event_type', entry.type)
  form.append('selection_mode', entry.selectionMode)
  form.append('occurred_at', entry.occurredAt)
  form.append('device_sequence', String(entry.sequence))
  if (entry.gps) {
    form.append('latitude', entry.gps.latitude.toFixed(6))
    form.append('longitude', entry.gps.longitude.toFixed(6))
    form.append('gps_accuracy_m', entry.gps.accuracy.toFixed(2))
    form.append('gps_captured_at', entry.gps.capturedAt)
  }
  if (entry.wasOffline) {
    form.append('was_offline', '1')
    if (entry.registryStale) form.append('registry_stale', '1')
    if (entry.clockOffsetSeconds !== null) form.append('clock_offset_seconds', String(entry.clockOffsetSeconds))
    if (batchUuid) form.append('batch_uuid', batchUuid)
  }
  if (entry.photo) form.append('photo', new Blob([entry.photo], { type: 'image/jpeg' }), 'photo.jpg')
  return call('/attendance', { method: 'POST', body: form }, await token())
}
