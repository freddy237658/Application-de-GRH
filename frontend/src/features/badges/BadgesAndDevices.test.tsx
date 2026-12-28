import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { DevicesPage } from '../devices/DevicesPage'
import { BadgesPage } from './BadgesPage'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const meta = { current_page: 1, last_page: 1, per_page: 25, total: 2 }
const badge = { id: 'b1', badge_number: 'B000001', status: 'active', status_label: 'Actif', issued_at: '2026-12-28T10:00:00Z', expires_at: null, revoked_at: null, revocation_reason: null, printed_at: null, print_count: 0 }
const rows = [
  { employee: { id: 'e1', full_name: 'Martin Kamga', employee_number: 'EMP-1', job_title: 'Technicien', status: 'active', department: null }, badge },
  { employee: { id: 'e2', full_name: 'Awa Ngo', employee_number: 'EMP-2', job_title: null, status: 'active', department: null }, badge: null },
]

function renderPage(page: ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(<QueryClientProvider client={client}><MemoryRouter>{page}</MemoryRouter></QueryClientProvider>)
}

afterEach(() => vi.unstubAllGlobals())

describe('Badges', () => {
  it('crée un badge manquant et imprime la sélection au format A4', async () => {
    const posts: { url: string; body: unknown }[] = []
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => undefined }))
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      if (init?.method === 'POST') {
        posts.push({ url, body: JSON.parse(String(init.body ?? '{}')) })
        if (url.endsWith('/badges/print')) return new Response(new Blob(['%PDF']), { headers: { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="badges.pdf"' } })
        return json({ data: badge }, 201)
      }
      return json({ data: rows, meta, stats: { active: 1, expired: 0, without_badge: 1 } })
    }))
    renderPage(<BadgesPage />)

    expect(await screen.findByText('Martin Kamga')).toBeInTheDocument()
    expect(screen.getByText('Aucun badge')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Créer le badge' }))
    await vi.waitFor(() => expect(posts.some((p) => p.url.endsWith('/employees/e2/badges'))).toBe(true))

    await userEvent.click(screen.getByLabelText('Sélectionner Martin Kamga'))
    await userEvent.click(screen.getByRole('button', { name: /Imprimer la sélection \(1\)/ }))
    await userEvent.click(screen.getByLabelText(/Feuille A4/))
    await userEvent.click(screen.getByRole('button', { name: 'Télécharger le PDF' }))
    await vi.waitFor(() => expect(posts.find((p) => p.url.endsWith('/badges/print'))?.body).toEqual({ badge_ids: ['b1'], format: 'a4' }))
  })
})

describe('Kiosques', () => {
  it('affiche le code de jumelage à saisir sur la tablette', async () => {
    const device = { id: 'd1', name: 'Accueil siège', location_label: null, status: 'pending', status_label: 'En attente', online: false, app_version: null, last_seen_at: null, last_known_queue_size: null, last_clock_skew_seconds: null, paired_at: null, revoked_at: null, created_at: null }
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      if (init?.method === 'POST' && url.endsWith('/pairing-code')) return json({ code: 'ACDE-FG34', expires_at: new Date(Date.now() + 300_000).toISOString(), ttl_seconds: 300, device })
      return json({ data: [device] })
    }))
    renderPage(<DevicesPage />)

    expect(await screen.findByText('À jumeler')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Jumeler' }))
    expect(await screen.findByLabelText('Code de jumelage')).toHaveTextContent('ACDE-FG34')
    expect(screen.getByText(/Valable encore 4:5\d|Valable encore 5:00/)).toBeInTheDocument()
  })
})
