import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { DashboardPage } from '../dashboard/DashboardPage'
import { AnomaliesPage } from './AnomaliesPage'
import { PunctualityPage } from './PunctualityPage'
import { SessionDialog } from './SessionDialog'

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

describe('Suivi RH', () => {
  it('affiche le tableau de bord du jour', async () => {
    mockApi({
      'GET /admin/dashboard': { date: '2026-12-28', generated_at: '2026-12-28T09:00:00Z', employees_active: 8, present: 5, on_break: 1, departed: 0, late: 2, early_leaves: 0, anomalies_open: 3, justifications_pending: 1,
        devices: [{ id: 'd1', name: 'Entrée principale', online: true, last_seen_at: '2026-12-28T09:00:00Z', queue_size: 0 }],
        recent: [{ id: 'l1', type: 'arrival', type_label: 'Arrivée', occurred_at: '2026-12-28T07:17:00Z', employee: 'Martin Kamga' }] },
      'GET /health': { status: 'ok', app: 'ok', database: 'ok', redis: 'ok', time: '' },
    })
    renderPage(<DashboardPage />)
    expect(await screen.findByText('Anomalies à traiter')).toBeInTheDocument()
    expect(screen.getByText('Pas encore pointé').nextSibling).toHaveTextContent('2')
    expect(screen.getByText('Entrée principale')).toBeInTheDocument()
    expect(screen.getByText('Martin Kamga')).toBeInTheDocument()
  })

  it('saisit le motif d’un retard', async () => {
    const calls = mockApi({
      'GET /admin/attendance/punctuality': { summary: { count: 1, minutes: 40, employees: 1, unjustified: 1 },
        data: [{ session: 's1', service_date: '2026-12-28', employee: emp, expected: '2026-12-28T07:00:00Z', actual: '2026-12-28T07:40:00Z', minutes: 40, over_tolerance_minutes: 30, event: 'l1', justification: null }] },
      'POST /admin/attendance/logs/l1/justifications': { data: {} },
    })
    renderPage(<PunctualityPage />)
    expect(await screen.findAllByText('40 min')).toHaveLength(2)
    await userEvent.click(screen.getByRole('button', { name: 'Saisir le motif' }))
    await userEvent.type(within(screen.getByRole('dialog')).getByLabelText(/Motif donné/), 'Panne de moto-taxi')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer le motif' }))
    const post = calls.find((c) => c.method === 'POST')
    expect(post?.body).toEqual({ kind: 'late', reason: 'Panne de moto-taxi', channel: 'oral' })
  })

  it('résout une anomalie avec une note', async () => {
    const calls = mockApi({
      'GET /admin/anomalies': { counts: { open: 1, in_progress: 0 }, meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        data: [{ id: 'a1', type: 'open_session', type_label: 'Arrivée sans départ', severity: 'high', status: 'open', status_label: 'À traiter', details: null, created_at: '2026-12-28T20:00:00Z', employee: emp, session: { id: 's1', service_date: '2026-12-28' }, device: null, resolution: null }] },
      'PATCH /admin/anomalies/a1': { data: {} },
    })
    renderPage(<AnomaliesPage />)
    await userEvent.click(await screen.findByRole('button', { name: 'Résoudre' }))
    await userEvent.type(screen.getByLabelText('Note de décision'), 'Départ confirmé par le chef de poste')
    await userEvent.click(screen.getByRole('button', { name: 'Marquer résolue' }))
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ status: 'resolved', note: 'Départ confirmé par le chef de poste' })
  })

  it('corrige un pointage depuis la fiche journée', async () => {
    const calls = mockApi({
      'GET /admin/attendance/sessions/s1': { data: {
        id: 's1', service_date: '2026-12-28', state: 'closed', state_label: 'Terminée', expected_start: '2026-12-28T07:00:00Z', expected_end: '2026-12-28T16:00:00Z',
        opened_at: '2026-12-28T07:40:00Z', closed_at: '2026-12-28T16:00:00Z', late_minutes: 40, early_leave_minutes: 0, break_minutes: 60, net_minutes: 460, is_complete: true, is_off_schedule: false,
        employee: emp, anomalies: [], justifications: [],
        timeline: [
          { type: 'arrival', type_label: 'Arrivée', time: '2026-12-28T07:40:00Z', source: 'kiosk', event: 'l1', device_time: null, received_at: null, capture_status: 'captured', has_photo: true, original_time: null, adjustment: null },
          { type: 'departure', type_label: 'Départ', time: '2026-12-28T16:00:00Z', source: 'kiosk', event: 'l2', device_time: null, received_at: null, capture_status: 'captured', has_photo: true, original_time: null, adjustment: null },
        ] } },
      'POST /admin/attendance-adjustments': { data: { id: 'x', session: 's1' } },
    })
    renderPage(<SessionDialog id="s1" onClose={() => {}} />)
    expect(await screen.findByText('Saisir le motif du retard')).toBeInTheDocument()
    await userEvent.click(screen.getAllByRole('button', { name: /Corriger/ })[0])
    const dialog = screen.getAllByRole('dialog').at(-1)!
    const time = within(dialog).getByLabelText('Heure réelle')
    expect(time).toHaveValue('2026-12-28T08:40')
    await userEvent.clear(time)
    await userEvent.type(time, '2026-12-28T08:05')
    await userEvent.type(within(dialog).getByLabelText(/Motif/), 'Badge oublié, arrivée vérifiée')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Enregistrer la régularisation' }))
    expect(calls.find((c) => c.method === 'POST')?.body).toMatchObject({ employee: 'e1', event_type: 'arrival', corrected_time: '2026-12-28T08:05', source_event: 'l1' })
  })
})
