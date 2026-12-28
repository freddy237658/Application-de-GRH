import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { hashQr } from './client'
import { kioskDb, setMeta, wipeKiosk } from './db'
import { enqueue, flushQueue, localPresence, OfflineRefusal, QueueFull, resolveOffline } from './offline'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const QR = 'IPB1.' + 'c'.repeat(32)
const now = new Date('2026-12-28T09:00:00Z')

beforeEach(async () => {
  await wipeKiosk()
  await kioskDb.outbox.clear()
  await kioskDb.failed.clear()
  await kioskDb.meta.clear()
  await setMeta('token', 't'.repeat(64))
  await setMeta('registry_valid_until', '2026-12-29T08:00:00Z')
  await kioskDb.registry.put({ hash: await hashQr(QR), badge_number: 'B1', expires_at: null, employee: { id: 'e1', name: 'Martin Kamga', employee_number: 'E1', job_title: null, department: null } })
})
afterEach(() => vi.unstubAllGlobals())

describe('Mode hors ligne', () => {
  it('propose la bonne action à partir de l’état connu', () => {
    expect(localPresence(undefined, now, 'Africa/Douala')).toMatchObject({ state: 'absent', proposed: 'arrival' })
    expect(localPresence({ employee_id: 'e1', state: 'working', service_date: '2026-12-28', opened_at: '2026-12-28T07:00:00Z', closed_at: null }, now, 'Africa/Douala'))
      .toMatchObject({ state: 'working', proposed: null, allowed: ['break_start', 'departure'] })
    expect(localPresence({ employee_id: 'e1', state: 'on_break', service_date: '2026-12-28', opened_at: '2026-12-28T07:00:00Z', closed_at: null }, now, 'Africa/Douala').proposed).toBe('break_end')
    expect(localPresence({ employee_id: 'e1', state: 'closed', service_date: '2026-12-28', opened_at: '2026-12-28T07:00:00Z', closed_at: '2026-12-28T08:00:00Z' }, now, 'Africa/Douala').allowed).toEqual([])
    // Une session ouverte depuis plus de 20 h ou une journée close la veille ne bloquent pas l'arrivée.
    expect(localPresence({ employee_id: 'e1', state: 'working', service_date: '2026-12-27', opened_at: '2026-12-27T07:00:00Z', closed_at: null }, now, 'Africa/Douala').state).toBe('absent')
    expect(localPresence({ employee_id: 'e1', state: 'closed', service_date: '2026-12-27', opened_at: null, closed_at: null }, now, 'Africa/Douala').state).toBe('absent')
  })

  it('n’accepte que les badges du registre local encore valide', async () => {
    await expect(resolveOffline(QR, now)).resolves.toMatchObject({ employee: { name: 'Martin Kamga', first_name: 'Martin' }, presence: { proposed: 'arrival' } })
    await expect(resolveOffline('IPB1.' + 'z'.repeat(32), now)).rejects.toMatchObject({ code: 'badge_unknown' })
    await kioskDb.refused.put({ hash: await hashQr('IPB1.' + 'r'.repeat(32)), reason: 'badge_revoked' })
    await expect(resolveOffline('IPB1.' + 'r'.repeat(32), now)).rejects.toMatchObject({ code: 'badge_revoked' })
    // Registre de plus de 24 h : refus prudent.
    await expect(resolveOffline(QR, new Date('2026-12-29T09:00:00Z'))).rejects.toBeInstanceOf(OfflineRefusal)
  })

  it('garde les pointages dans l’ordre, bloque quand la file est pleine', async () => {
    await enqueue({ qr: QR, type: 'arrival', selectionMode: 'auto', photo: new Blob(['jpeg']), gps: null, employeeName: 'Martin', offline: true, limit: 2 })
    await enqueue({ qr: QR, type: 'break_start', selectionMode: 'auto', photo: null, gps: null, employeeName: 'Martin', offline: true, limit: 2 })
    await expect(enqueue({ qr: QR, type: 'break_end', selectionMode: 'auto', photo: null, gps: null, employeeName: 'Martin', offline: true, limit: 2 })).rejects.toBeInstanceOf(QueueFull)
    expect((await kioskDb.outbox.orderBy('sequence').toArray()).map((e) => [e.sequence, e.type])).toEqual([[1, 'arrival'], [2, 'break_start']])
  })

  it('synchronise la file en un lot, conserve les refus et s’arrête si le réseau retombe', async () => {
    for (const type of ['arrival', 'break_start', 'break_end', 'departure'] as const) {
      await enqueue({ qr: QR, type, selectionMode: 'auto', photo: null, gps: null, employeeName: 'Martin', offline: true })
    }
    const sent: FormData[] = []
    vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
      const body = init?.body as FormData
      sent.push(body)
      const type = body.get('event_type')
      if (type === 'arrival') return json({ status: 'accepted', message: '', event: { capture_status: 'not_required' } }, 201)
      if (type === 'break_start') return json({ status: 'conflict', message: 'Pointage conservé', code: 'already_on_break', event: {} })
      if (type === 'break_end') return json({ message: 'Badge inconnu.', code: 'badge_unknown' }, 422)
      throw new TypeError('Failed to fetch')
    }))

    const r = await flushQueue()
    expect(r).toMatchObject({ sent: 2, conflicts: 1, failed: 1, remaining: 1, stoppedBy: 'network' })
    expect(sent.map((f) => f.get('device_sequence'))).toEqual(['1', '2', '3', '4'])
    expect(new Set(sent.map((f) => f.get('batch_uuid'))).size).toBe(1)
    expect(sent.every((f) => f.get('was_offline') === '1')).toBe(true)
    // Le refus est gardé (sans QR ni photo) pour les RH ; le départ reste en file.
    expect(await kioskDb.failed.toArray()).toMatchObject([{ type: 'break_end', code: 'badge_unknown' }])
    expect((await kioskDb.outbox.toArray()).map((e) => e.type)).toEqual(['departure'])
    // L'état connu de la tablette suit les pointages envoyés.
    expect(await kioskDb.presence.get('e1')).toMatchObject({ state: 'on_break' })
  })

  it('renumérote un événement dont le numéro est déjà connu du serveur', async () => {
    await enqueue({ qr: QR, type: 'arrival', selectionMode: 'auto', photo: null, gps: null, employeeName: 'Martin', offline: true })
    const seq: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
      seq.push(String((init!.body as FormData).get('device_sequence')))
      return seq.length === 1 ? json({ message: 'Numéro déjà utilisé', code: 'sequence_reused' }, 409) : json({ status: 'accepted', message: '', event: {} }, 201)
    }))
    expect(await flushQueue()).toMatchObject({ sent: 1, remaining: 0 })
    expect(seq).toEqual(['1', '2'])
  })
})
