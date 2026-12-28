import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { AnomaliesPage } from './AnomaliesPage'
import { SyncPage } from './SyncPage'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const renderPage = (page: ReactNode) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{page}</MemoryRouter></QueryClientProvider>)
const emp = { id: 'e1', name: 'Martin Kamga', employee_number: 'E001', department: 'Accueil' }
type Call = { url: string; method: string; body: unknown }

function mockApi(routes: Record<string, unknown>) {
  const calls: Call[] = []
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo, init?: RequestInit) => {
    const url = String(input)
    const method = init?.method ?? 'GET'
    calls.push({ url, method, body: init?.body ? JSON.parse(String(init.body)) : null })
    const key = Object.keys(routes).find((k) => { const [m, p] = k.split(' '); return m === method && url.includes(p) })
    return key ? json(routes[key]) : json({ message: 'introuvable' }, 404)
  }))
  return calls
}

afterEach(() => vi.unstubAllGlobals())

describe('Hors ligne côté administration', () => {
  it('valide un pointage hors ligne en conflit avec une note', async () => {
    const calls = mockApi({
      'GET /admin/anomalies': { counts: { open: 1, in_progress: 0 }, meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        data: [{ id: 'a1', type: 'sync_conflict', type_label: 'Conflit de synchronisation', severity: 'high', status: 'open', status_label: 'À traiter',
          details: { message: 'Badge révoqué. Adressez-vous aux RH.' }, created_at: '2026-12-28T17:00:00Z', employee: emp, session: null, device: 'Entrée', resolution: null,
          event: { id: 'l9', type: 'departure', type_label: 'Départ', occurred_at: '2026-12-28T16:02:00Z', received_at: '2026-12-28T16:30:00Z', was_offline: true, processing_status: 'conflict' } }] },
      'POST /admin/anomalies/a1/accept-event': { data: {} },
    })
    renderPage(<AnomaliesPage />)
    expect(await screen.findByText(/Départ à 17:02 · Badge révoqué/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Valider le pointage' }))
    expect(screen.getByText(/reçu à 17:30/)).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Note de décision'), 'Départ confirmé par le vigile')
    await userEvent.click(screen.getAllByRole('button', { name: 'Valider le pointage' }).at(-1)!)
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ note: 'Départ confirmé par le vigile' })
  })

  it('affiche les files des kiosques et les lots reçus', async () => {
    mockApi({
      'GET /admin/sync-batches': {
        devices: [{ id: 'd1', name: 'Entrée principale', status: 'active', last_seen_at: '2026-12-28T16:30:00Z', online: false, queue_size: 3, clock_skew_seconds: 4, last_sync_at: '2026-12-28T16:00:00Z', offline_events_7d: 12 }],
        data: [{ id: 'b1', device: 'Entrée principale', received_at: '2026-12-28T16:00:00Z', updated_at: '2026-12-28T16:00:05Z', events: 6, accepted: 4, duplicates: 0, conflicts: 1, rejected: 1, status: 'partial', status_label: 'Avec conflits', errors: { badge_revoked: 1, badge_unknown: 1 } }],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
      },
    })
    renderPage(<SyncPage />)
    expect(await screen.findByText('Avec conflits')).toBeInTheDocument()
    expect(screen.getByText('1 badge révoqué, 1 badge inconnu')).toBeInTheDocument()
    expect(screen.getByText('Hors ligne')).toBeInTheDocument()
    expect(screen.getAllByText('Entrée principale')).toHaveLength(2)
  })
})
