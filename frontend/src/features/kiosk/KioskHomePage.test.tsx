import 'fake-indexeddb/auto'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { kioskDb, setMeta, wipeKiosk } from '../../services/kiosk/db'
import { KioskHomePage } from './KioskHomePage'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const identity = { device: { id: 'd1', name: 'Accueil', location_label: null }, organization: { id: 'o1', name: 'INNOVTECH Démo' } }
const registry = { generated_at: '2026-12-28T10:00:00Z', valid_until: '2099-01-01T00:00:00Z', badges: [{ hash: 'h1', badge_number: 'B000001', expires_at: null, employee: { id: 'e1', name: 'Martin Kamga', employee_number: 'EMP-1', job_title: null, department: null } }], refused: [] }

beforeEach(async () => { await wipeKiosk() })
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

    expect(await screen.findByRole('alert')).toHaveTextContent('révoqué')
    expect(screen.getByLabelText('Code de jumelage')).toBeInTheDocument()
    expect(await kioskDb.meta.get('token')).toBeUndefined()
  })
})
