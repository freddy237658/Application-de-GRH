import { ApiError } from '../api/client'
import { getMeta, kioskDb, setMeta, type RefusedEntry, type RegistryEntry } from './db'

// Client de l'API kiosque : jeton d'appareil en en-tête, jamais de cookie de session.
export const KIOSK_APP_VERSION = '0.2.0'

export type KioskIdentity = {
  device: { id: string; name: string; location_label: string | null }
  organization: { id: string; name: string; timezone?: string }
}
export type KioskConfig = KioskIdentity & {
  settings: { photo_required: boolean; gps_enabled: boolean; sound_enabled: boolean; offline_queue_limit: number; offline_queue_warning: number; registry_ttl_hours: number; clock_skew_threshold_seconds: number }
  server_time: string
}

async function call<T>(path: string, init: RequestInit = {}, token?: string): Promise<T> {
  const response = await fetch(`/api/v1/kiosk${path}`, {
    ...init,
    credentials: 'omit',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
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
