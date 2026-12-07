import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { SchedulesPage } from './SchedulesPage'

const standard = {
  id: '11111111-1111-4111-8111-111111111111', name: 'Standard', description: null, status: 'active', crosses_midnight: false,
  days: [1, 2, 3, 4, 5].map((weekday) => ({ weekday, start_time: '08:00', end_time: '17:00', late_tolerance_minutes: null, early_leave_tolerance_minutes: null, breaks: [{ start_time: '12:00', end_time: '13:00' }] })),
}

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(<QueryClientProvider client={client}><MemoryRouter><SchedulesPage /></MemoryRouter></QueryClientProvider>)
}

afterEach(() => vi.unstubAllGlobals())

describe('SchedulesPage', () => {
  it('affiche la semaine et le nombre d’employés affectés', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.includes('/weekly')) return new Response(JSON.stringify({ data: [{ id: standard.id, name: 'Standard', employees: 12 }] }))
      return new Response(JSON.stringify({ data: [standard] }))
    }))
    renderPage()

    expect(await screen.findByText('Standard')).toBeInTheDocument()
    expect(await screen.findByText(/12 employé\(s\) affecté\(s\)/)).toBeInTheDocument()
    expect(screen.getAllByText('repos')).toHaveLength(2)
  })

  it('envoie uniquement les jours cochés à la création', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (init?.method === 'POST' && url.includes('/admin/schedules')) {
        bodies.push(JSON.parse(String(init.body)))
        return new Response(JSON.stringify({ data: standard }), { status: 201 })
      }
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      return new Response(JSON.stringify({ data: [] }))
    }))
    renderPage()

    await userEvent.click(await screen.findByRole('button', { name: /Nouvel horaire/ }))
    await userEvent.type(screen.getByLabelText(/Nom/), 'Matin')
    await userEvent.click(screen.getByRole('checkbox', { name: 'Vendredi' }))
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    await vi.waitFor(() => expect(bodies).toHaveLength(1))
    const body = bodies[0] as { name: string; days: { weekday: number; breaks: unknown[] }[] }
    expect(body.name).toBe('Matin')
    expect(body.days.map((d) => d.weekday)).toEqual([1, 2, 3, 4])
    expect(body.days[0].breaks).toEqual([{ start_time: '12:00', end_time: '13:00' }])
  })
})
