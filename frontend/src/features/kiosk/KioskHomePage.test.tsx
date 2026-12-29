import 'fake-indexeddb/auto'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { hashQr } from '../../services/kiosk/client'
import { kioskDb, setMeta, wipeKiosk } from '../../services/kiosk/db'

// Caméra simulée : jsdom n'a ni getUserMedia ni décodeur. Le QR est « vu » dès la première image.
const camera = vi.hoisted(() => ({ qr: null as string | null }))
vi.mock('../../services/kiosk/camera', () => ({
  openCamera: vi.fn(async () => ({ getTracks: () => [] })),
  closeCamera: vi.fn(),
  scanFrame: vi.fn(() => camera.qr),
  capturePhoto: vi.fn(async () => new Blob(['jpeg'], { type: 'image/jpeg' })),
  beep: vi.fn(),
}))
import { KioskHomePage } from './KioskHomePage'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const identity = { device: { id: 'd1', name: 'Accueil', location_label: null }, organization: { id: 'o1', name: 'INNOVTECH Démo' } }
const registry = { generated_at: '2026-12-28T10:00:00Z', valid_until: '2099-01-01T00:00:00Z', badges: [{ hash: 'h1', badge_number: 'B000001', expires_at: null, employee: { id: 'e1', name: 'Martin Kamga', employee_number: 'EMP-1', job_title: null, department: null } }], refused: [] }

beforeEach(async () => { await wipeKiosk(); await kioskDb.outbox.clear(); await kioskDb.meta.clear(); camera.qr = null })
afterEach(() => vi.unstubAllGlobals())

describe('Kiosque', () => {
  it('demande un code de jumelage puis enregistre le jeton localement', async () => {
    const calls: { url: string; init?: RequestInit }[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push({ url, init })
      if (url.endsWith('/kiosk/pair')) return json({ token: 't'.repeat(64), ...identity })
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: {}, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)

    await userEvent.type(await screen.findByLabelText('Code de jumelage'), 'abcd-efgh')
    await userEvent.click(screen.getByRole('button', { name: 'Jumeler' }))

    expect(await screen.findByLabelText('Heure')).toBeInTheDocument()
    expect(screen.getByText(/INNOVTECH Démo/)).toBeInTheDocument()
    expect((await kioskDb.meta.get('token'))?.value).toBe('t'.repeat(64))
    expect(await screen.findByText(/1 badge\(s\) en mémoire/)).toBeInTheDocument()
    const pair = calls.find((c) => c.url.endsWith('/kiosk/pair'))?.init
    expect(pair?.credentials).toBe('omit')
    expect(JSON.parse(String(pair?.body))).toMatchObject({ code: 'ABCD-EFGH' })
    const heartbeat = calls.find((c) => c.url.endsWith('/kiosk/heartbeat'))?.init
    expect((heartbeat?.headers as Record<string, string> | undefined)?.Authorization).toBe(`Device ${'t'.repeat(64)}`)
  })

  it('efface tout et revient au jumelage si le kiosque est révoqué', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    vi.stubGlobal('fetch', vi.fn(async () => json({ message: 'Révoqué', code: 'device_revoked' }, 401)))
    render(<KioskHomePage />)

    expect(await screen.findByText(/a été révoqué/)).toBeInTheDocument()
    expect(screen.getByLabelText('Code de jumelage')).toBeInTheDocument()
    expect(await kioskDb.meta.get('token')).toBeUndefined()
  })

  it('lit un badge, propose l’arrivée, prend la photo et confirme', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    const sent: FormData[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/kiosk/badges/resolve')) {
        return json({ badge: { number: 'B000001', expires_at: null }, employee: { id: 'e1', name: 'Martin Kamga', first_name: 'Martin', employee_number: 'EMP-1', job_title: 'Technicien' },
          presence: { state: 'absent', proposed: 'arrival', allowed: ['arrival', 'departure'], opened_at: null, closed_at: null } })
      }
      if (url.endsWith('/kiosk/attendance')) {
        sent.push(init?.body as FormData)
        return json({ status: 'accepted', message: 'Bonjour Martin, arrivée enregistrée à 08:02.', event: { id: 'x', type: 'arrival', label: 'Arrivée', occurred_at: '', capture_status: 'captured' }, employee: {}, session: {} }, 201)
      }
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: { photo_required: true, sound_enabled: false, gps_enabled: false }, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)
    expect(await screen.findByText('Présentez votre badge')).toBeInTheDocument()

    camera.qr = 'IPB1.' + 'a'.repeat(32)
    expect(await screen.findByText('Martin Kamga')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Arrivée/ })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Départ/ })).toBeInTheDocument()

    // L'arrivée proposée part seule après le compte à rebours, puis la photo est prise.
    expect(await screen.findByText('Bonjour Martin, arrivée enregistrée à 08:02.', {}, { timeout: 9000 })).toBeInTheDocument()
    expect(sent).toHaveLength(1)
    expect(sent[0].get('event_type')).toBe('arrival')
    expect(sent[0].get('selection_mode')).toBe('auto')
    expect(sent[0].get('device_sequence')).toBe('1')
    expect(sent[0].get('photo')).toBeInstanceOf(Blob)
  }, 15000)

  it('laisse le choix entre pause et départ, en sélection manuelle', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    const sent: FormData[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/kiosk/badges/resolve')) {
        return json({ badge: {}, employee: { id: 'e1', name: 'Martin Kamga', first_name: 'Martin', employee_number: 'EMP-1', job_title: null },
          presence: { state: 'working', proposed: null, allowed: ['break_start', 'departure'], opened_at: '2026-12-28T07:02:00Z', closed_at: null } })
      }
      if (url.endsWith('/kiosk/attendance')) {
        sent.push(init?.body as FormData)
        return json({ status: 'accepted', message: 'Bonne pause Martin.', event: { capture_status: 'not_required' }, employee: {}, session: {} }, 201)
      }
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: { photo_required: true, sound_enabled: false }, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)
    camera.qr = 'IPB1.' + 'b'.repeat(32)

    expect(await screen.findByText(/Au travail · arrivé à 08:02/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Début de pause/ }))
    expect(await screen.findByText('Bonne pause Martin.')).toBeInTheDocument()
    expect(sent[0].get('event_type')).toBe('break_start')
    expect(sent[0].get('selection_mode')).toBe('manual')
    expect(sent[0].get('photo')).toBeNull()
  })

  it('pointe sans réseau avec le registre local et garde le pointage en file', async () => {
    const qr = 'IPB1.' + 'd'.repeat(32)
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    await setMeta('registry_valid_until', '2099-01-01T00:00:00Z')
    await kioskDb.registry.put({ ...registry.badges[0], hash: await hashQr(qr) })
    // Réseau coupé : toutes les requêtes échouent.
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('Failed to fetch') }))
    render(<KioskHomePage />)
    expect(await screen.findByText('Présentez votre badge')).toBeInTheDocument()

    camera.qr = qr
    expect(await screen.findByText(/Sans réseau/)).toBeInTheDocument()
    expect(screen.getByText('Martin Kamga')).toBeInTheDocument()
    expect(await screen.findByText(/arrivée enregistrée à .* sur la tablette/, {}, { timeout: 9000 })).toBeInTheDocument()
    expect(screen.getByText('Envoi automatique dès le retour du réseau.')).toBeInTheDocument()
    expect(await screen.findByText('1 pointage(s) en attente d’envoi')).toBeInTheDocument()
    const [queued] = await kioskDb.outbox.toArray()
    expect(queued).toMatchObject({ type: 'arrival', wasOffline: true, selectionMode: 'auto' })
    expect(queued.photo).not.toBeNull()
  }, 15000)

  it('pointe sans badge avec le matricule et le code PIN, photo obligatoire même pour une pause', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    const sent: FormData[] = []
    const pins: unknown[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/kiosk/pin/resolve')) {
        const body = JSON.parse(String(init?.body))
        pins.push(body)
        if (body.pin !== '4826') return json({ message: 'Matricule ou code PIN incorrect.', code: 'pin_invalid' }, 422)
        return json({ badge: null, pin_ticket: 'ticket-signe', employee: { id: 'e1', name: 'Martin Kamga', first_name: 'Martin', employee_number: 'EMP-1', job_title: null },
          presence: { state: 'working', proposed: null, allowed: ['break_start', 'departure'], opened_at: '2026-12-28T07:02:00Z', closed_at: null } })
      }
      if (url.endsWith('/kiosk/attendance')) {
        sent.push(init?.body as FormData)
        return json({ status: 'accepted', message: 'Bonne pause Martin.', event: { capture_status: 'captured' }, employee: {}, session: {} }, 201)
      }
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: { photo_required: true, sound_enabled: false, pin_enabled: true }, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)
    await userEvent.click(await screen.findByRole('button', { name: /Pas de badge/ }))
    await userEvent.type(screen.getByLabelText('Matricule'), 'emp-1')
    await userEvent.click(screen.getByRole('button', { name: 'Suivant' }))
    for (const d of '1111') await userEvent.click(screen.getByRole('button', { name: d }))
    expect(await screen.findByText('Matricule ou code PIN incorrect.')).toBeInTheDocument()

    for (const d of '4826') await userEvent.click(screen.getByRole('button', { name: d }))
    expect(await screen.findByText('Martin Kamga')).toBeInTheDocument()
    expect(screen.getByText(/photo obligatoire/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Début de pause/ }))
    expect(await screen.findByText('Bonne pause Martin.', {}, { timeout: 6000 })).toBeInTheDocument()
    expect(pins[1]).toEqual({ employee_number: 'EMP-1', pin: '4826' })
    expect(sent[0].get('pin_ticket')).toBe('ticket-signe')
    expect(sent[0].get('qr')).toBeNull()
    expect(sent[0].get('photo')).toBeInstanceOf(Blob)
    // Le code n'est jamais gardé sur la tablette.
    expect(JSON.stringify(await kioskDb.outbox.toArray())).not.toContain('4826')
  }, 15000)

  it('cache le code PIN quand il est désactivé', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: { pin_enabled: false }, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)
    expect(await screen.findByText('Présentez votre badge')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Pas de badge/ })).toBeNull()
  })

  it('mode rapide : arrivée envoyée dès la lecture, bandeau et « Pas moi »', async () => {
    await setMeta('token', 't'.repeat(64))
    await setMeta('identity', identity)
    const sent: FormData[] = []
    const disputed: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.endsWith('/kiosk/badges/resolve')) {
        return json({ badge: {}, employee: { id: 'e1', name: 'Martin Kamga', first_name: 'Martin', employee_number: 'EMP-1', job_title: null },
          presence: { state: 'absent', proposed: 'arrival', allowed: ['arrival', 'departure'], opened_at: null, closed_at: null } })
      }
      if (url.endsWith('/dispute')) { disputed.push(url); return json({ message: 'C’est noté : ce pointage est signalé aux RH, qui le corrigeront.', code: 'disputed' }) }
      if (url.endsWith('/kiosk/attendance')) {
        sent.push(init?.body as FormData)
        return json({ status: 'accepted', message: 'Bonjour Martin, arrivée enregistrée à 07:58.', event: { capture_status: 'captured' }, employee: {}, session: {} }, 201)
      }
      if (url.endsWith('/kiosk/registry')) return json(registry)
      if (url.endsWith('/kiosk/config')) return json({ ...identity, settings: { photo_required: true, sound_enabled: false, express_mode: 'always', express_windows: [] }, server_time: '' })
      return json({ server_time: '', clock_suspect: false })
    }))
    render(<KioskHomePage />)
    expect(await screen.findByText('Mode rapide')).toBeInTheDocument()
    const started = Date.now()
    camera.qr = 'IPB1.' + 'e'.repeat(32)

    // Pas de compte à rebours : la photo part après 1 s et la lecture reprend aussitôt.
    expect(await screen.findByText('Bonjour Martin, arrivée enregistrée à 07:58.', {}, { timeout: 4000 })).toBeInTheDocument()
    expect(Date.now() - started).toBeLessThan(3000)
    expect(screen.getByText('Au suivant : présentez votre badge')).toBeInTheDocument()
    expect(sent[0].get('photo')).toBeInstanceOf(Blob)

    await userEvent.click(screen.getByRole('button', { name: /Pas moi/ }))
    expect(await screen.findByText(/signalé aux RH/)).toBeInTheDocument()
    expect(disputed[0]).toContain(String(sent[0].get('event_uuid')))
  }, 15000)
})
