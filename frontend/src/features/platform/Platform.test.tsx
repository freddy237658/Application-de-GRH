import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { OrganizationsPage } from './OrganizationsPage'
import { PlatformLoginPage } from './PlatformLoginPage'
import { RequirePlatform } from './RequirePlatform'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const org = {
  id: 'o1', name: 'Hôtel Akwa', slug: 'hotel-akwa', timezone: 'Africa/Douala', city: 'Douala', contact_phone: null,
  status: 'active', status_label: 'Active', suspended_at: null, suspension_reason: null, created_at: '2026-12-28T10:00:00Z',
  employees_count: 20, users_count: 2, devices_count: 1, admin: { name: 'Mme Ngo', email: 'ngo@akwa.cm', status: 'invited' },
}

function renderAt(path: string, routes: ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}><Routes>{routes}</Routes></MemoryRouter></QueryClientProvider>)
}

afterEach(() => vi.unstubAllGlobals())

describe('Espace INNOVTECH', () => {
  it('se connecte par l’API plateforme, pas par celle des entreprises', async () => {
    const calls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url}`)
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      if (url.endsWith('/platform/auth/login')) return json({ user: { name: 'Équipe INNOVTECH', role: 'platform_operator' } })
      return json({ message: 'Non authentifié.' }, 401)
    }))
    renderAt('/innovtech/connexion', <>
      <Route path="/innovtech/connexion" element={<PlatformLoginPage />} />
      <Route path="/innovtech" element={<p>Console</p>} />
    </>)

    await userEvent.type(await screen.findByLabelText('E-mail'), 'superadmin@innovtech.local')
    await userEvent.type(screen.getByLabelText('Mot de passe'), 'Demo2026!pointage')
    await userEvent.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByText('Console')).toBeInTheDocument()
    expect(calls).toContain('POST /api/v1/platform/auth/login')
    expect(calls.some((c) => c.endsWith('/api/v1/auth/login'))).toBe(false)
  })

  it('refuse un compte d’entreprise sur la console', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({ code: 'platform_only', message: 'Espace réservé.' }, 403)))
    renderAt('/innovtech', <Route path="/innovtech" element={<RequirePlatform><p>Console</p></RequirePlatform>} />)
    expect(await screen.findByText('Espace réservé à l’équipe INNOVTECH')).toBeInTheDocument()
    expect(screen.queryByText('Console')).not.toBeInTheDocument()
  })

  it('crée une organisation avec son administrateur', async () => {
    const posts: unknown[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      if (init?.method === 'POST') { posts.push(JSON.parse(String(init.body))); return json({ data: { ...org, id: 'o2' } }, 201) }
      return json({ data: [org], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } })
    }))
    renderAt('/innovtech/organisations', <>
      <Route path="/innovtech/organisations" element={<OrganizationsPage />} />
      <Route path="/innovtech/organisations/:id" element={<p>Fiche créée</p>} />
    </>)

    expect(await screen.findByText('Hôtel Akwa')).toBeInTheDocument()
    expect(screen.getByText(/invitation en attente/)).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Nouvelle organisation/ }))
    await userEvent.type(screen.getByLabelText('Nom de l’entreprise'), 'Clinique Bastos')
    await userEvent.type(screen.getByLabelText('Nom complet'), 'Dr Ebo')
    await userEvent.type(screen.getByLabelText('E-mail'), 'ebo@clinique.cm')
    await userEvent.click(screen.getByRole('button', { name: 'Créer et envoyer l’invitation' }))

    expect(await screen.findByText('Fiche créée')).toBeInTheDocument()
    expect(posts[0]).toMatchObject({ name: 'Clinique Bastos', timezone: 'Africa/Douala', admin_name: 'Dr Ebo', admin_email: 'ebo@clinique.cm' })
  })
})
