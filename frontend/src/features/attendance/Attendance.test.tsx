import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { AttendanceLogPage } from './AttendanceLogPage'
import { PresencePage } from './PresencePage'

const json = (body: unknown) => new Response(JSON.stringify(body), { status: 200 })
const renderPage = (page: ReactNode) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{page}</MemoryRouter></QueryClientProvider>)
const emp = (id: string, name: string) => ({ id, name, employee_number: id.toUpperCase(), department: 'Accueil' })

afterEach(() => vi.unstubAllGlobals())

describe('Suivi des pointages', () => {
  it('affiche la présence et filtre les non arrivés', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({
      date: '2026-12-28',
      stats: { employees: 2, present: 1, on_break: 0, departed: 0, absent: 1, late: 1 },
      data: [
        { employee: emp('e1', 'Martin Kamga'), state: 'working', arrived_at: '2026-12-28T07:17:00Z', left_at: null, expected_start: null, late_minutes: 17, early_leave_minutes: 0, net_minutes: null, is_off_schedule: false },
        { employee: emp('e2', 'Awa Ngo'), state: 'absent', arrived_at: null, left_at: null, expected_start: null, late_minutes: 0, early_leave_minutes: 0, net_minutes: null, is_off_schedule: false },
      ],
    })))
    renderPage(<PresencePage />)

    expect(await screen.findByText('Martin Kamga')).toBeInTheDocument()
    expect(screen.getByText('08:17')).toBeInTheDocument()
    expect(screen.getByText('17 min')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Non arrivés/ }))
    expect(screen.queryByText('Martin Kamga')).not.toBeInTheDocument()
    expect(screen.getByText('Awa Ngo')).toBeInTheDocument()
  })

  it('ouvre la photo d’un pointage', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({
      data: [{ id: 'u1', type: 'arrival', type_label: 'Arrivée', occurred_at: '2026-12-28T07:17:00Z', selection_mode: 'auto', employee: emp('e1', 'Martin Kamga'), device: 'Entrée', capture_status: 'captured', has_photo: true, late_minutes: 17, early_leave_minutes: null, gps: null },
        { id: 'u2', type: 'departure', type_label: 'Départ', occurred_at: '2026-12-28T16:00:00Z', selection_mode: 'manual', employee: emp('e2', 'Awa Ngo'), device: 'Entrée', capture_status: 'missing', has_photo: false, late_minutes: null, early_leave_minutes: 60, gps: null }],
      meta: { current_page: 1, last_page: 1, per_page: 50, total: 2 },
    })))
    renderPage(<AttendanceLogPage />)

    expect(await screen.findByText('Retard 17 min')).toBeInTheDocument()
    expect(screen.getByText('Manquante')).toBeInTheDocument()
    expect(screen.getByText('Départ anticipé 1 h')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Voir/ }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByRole('img')).toHaveAttribute('src', '/api/v1/admin/attendance/logs/u1/photo')
  })
})
