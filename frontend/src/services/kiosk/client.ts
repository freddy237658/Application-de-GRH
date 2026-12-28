import { ApiError } from '../api/client'
import { getMeta, kioskDb, setMeta, type RefusedEntry, type RegistryEntry } from './db'

// Client de l'API kiosque : jeton d'appareil en en-tête, jamais de cookie de session.
export const KIOSK_APP_VERSION = '0.3.0'

export type KioskIdentity = {
  device: { id: string; name: string; location_label: string | null }
  organization: { id: string; name: string; timezone?: string }
}
export type KioskConfig = KioskIdentity & {
  settings: { photo_required: boolean; gps_enabled: boolean; sound_enabled: boolean; offline_queue_limit: number; offline_queue_warning: number; registry_ttl_hours: number; clock_skew_threshold_seconds: number }
  server_time: string
}

async function call<T>(path: string, init: RequestInit = {}, token?: string): Promise<T> {
  const isForm = init.body instanceof FormData
  const response = await fetch(`/api/v1/kiosk${path}`, {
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
  return config
}

export async function sendHeartbeat(queueSize: number): Promise<{ server_time: string; clock_suspect: boolean }> {
  return call('/heartbeat', { method: 'POST', body: JSON.stringify({ app_version: KIOSK_APP_VERSION, queue_size: queueSize, device_time: new Date().toISOString() }) }, await token())
}

/** Recharge le registre local (empreintes de badges → employé) et sa date de validité. */
export async function syncRegistry(): Promise<{ count: number; valid_until: string }> {
  const r = await call<{ generated_at: string; valid_until: string; badges: RegistryEntry[]; refused: RefusedEntry[] }>('/registry', {}, await token())
  await kioskDb.transaction('rw', kioskDb.registry, kioskDb.refused, kioskDb.meta, async () => {
    await kioskDb.registry.clear()
    await kioskDb.registry.bulkPut(r.badges)
    await kioskDb.refused.clear()
    await kioskDb.refused.bulkPut(r.refused)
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

export type EventType = 'arrival' | 'break_start' | 'break_end' | 'departure'
export type Presence = {
  state: 'absent' | 'working' | 'on_break' | 'closed'
  proposed: EventType | null
  allowed: EventType[]
  opened_at: string | null
  closed_at: string | null
}
export type ResolvedBadge = {
  badge: { number: string; expires_at: string | null }
  employee: { id: string; name: string; first_name: string; employee_number: string; job_title: string | null }
  presence: Presence
}
export type AttendanceResult = {
  status: 'accepted' | 'duplicate'
  message: string
  event: { id: string; type: EventType; label: string; occurred_at: string; capture_status: string }
  employee: ResolvedBadge['employee']
  session: { state: string; late_minutes: number; early_leave_minutes: number | null; net_minutes: number | null; is_off_schedule: boolean }
}
export type GpsFix = { latitude: number; longitude: number; accuracy: number; capturedAt: string }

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

/** Enregistre un pointage. Le même event_uuid peut être renvoyé sans créer de doublon. */
export async function recordAttendance(input: {
  qr: string
  type: EventType
  selectionMode: 'auto' | 'manual'
  photo?: Blob | null
  gps?: GpsFix | null
  eventUuid?: string
  occurredAt?: Date
}): Promise<AttendanceResult> {
  const form = new FormData()
  form.append('qr', input.qr.trim())
  form.append('event_uuid', input.eventUuid ?? crypto.randomUUID())
  form.append('event_type', input.type)
  form.append('selection_mode', input.selectionMode)
  form.append('occurred_at', (input.occurredAt ?? new Date()).toISOString())
  form.append('device_sequence', String(await nextSequence()))
  if (input.gps) {
    form.append('latitude', input.gps.latitude.toFixed(6))
    form.append('longitude', input.gps.longitude.toFixed(6))
    form.append('gps_accuracy_m', input.gps.accuracy.toFixed(2))
    form.append('gps_captured_at', input.gps.capturedAt)
  }
  if (input.photo) form.append('photo', input.photo, 'photo.jpg')
  return call('/attendance', { method: 'POST', body: form }, await token())
}
