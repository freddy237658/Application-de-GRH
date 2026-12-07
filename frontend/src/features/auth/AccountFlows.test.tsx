import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { UsersPage } from '../users/UsersPage'
import { AcceptInvitationPage } from './AcceptInvitationPage'
import { RegisterPage } from './RegisterPage'
import { RequireAuth } from './RequireAuth'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status })
const user = (over: Record<string, unknown> = {}) => ({
  id: 'u1', name: 'Awa', email: 'awa@org.cm', role: 'org_admin', role_label: 'Administrateur', status: 'active',
  status_label: 'Actif', email_verified: true, invited_at: null, last_login_at: null, password_changed_at: null, ...over,
})
const session = (over: Record<string, unknown> = {}) => ({ user: user(over), organization: { id: 'o1', name: 'Org', slug: 'org', timezone: 'Africa/Douala', locale: 'fr', status: 'active' } })

function renderAt(path: string, element: ReactNode, routePath = path.split('?')[0]) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path={routePath} element={element} />
          <Route path="/admin" element={<p>Espace admin</p>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

afterEach(() => vi.unstubAllGlobals())

describe('Inscription', () => {
  it('indique que l’inscription est fermée', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => url.includes('/auth/config') ? json({ self_registration: false }) : json({}, 401)))
    renderAt('/register', <RegisterPage />)
    expect(await screen.findByText('Inscription fermée')).toBeInTheDocument()
  })

  it('crée l’espace puis ouvre l’administration', async () => {
    const bodies: Record<string, unknown>[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('/auth/config')) return json({ self_registration: true })
      if (url.includes('/auth/me')) return json({}, 401)
      if (url.includes('csrf-cookie')) return new Response(null, { status: 204 })
      if (url.includes('/auth/register')) { bodies.push(JSON.parse(String(init?.body))); return json(session({ email_verified: false }), 201) }
      return json({})
    }))
    renderAt('/register', <RegisterPage />)

    await userEvent.type(await screen.findByLabelText('Nom de l’entreprise'), 'Boulangerie')
    await userEvent.type(screen.getByLabelText('Votre nom'), 'Awa Mbarga')
    await userEvent.type(screen.getByLabelText('E-mail professionnel'), 'awa@org.cm')
    await userEvent.type(screen.getByLabelText('Mot de passe'), 'court')
    await userEvent.click(screen.getByRole('button', { name: 'Créer mon espace' }))
    expect(await screen.findByText('10 caractères minimum.')).toBeInTheDocument()
    expect(screen.getByText('Vous devez accepter les conditions d’utilisation.')).toBeInTheDocument()

    await userEvent.clear(screen.getByLabelText('Mot de passe'))
    await userEvent.type(screen.getByLabelText('Mot de passe'), 'MotDePasse2026')
    await userEvent.type(screen.getByLabelText('Confirmer le mot de passe'), 'MotDePasse2026')
    await userEvent.click(screen.getByRole('checkbox'))
    await userEvent.click(screen.getByRole('button', { name: 'Créer mon espace' }))

    expect(await screen.findByText('Espace admin')).toBeInTheDocument()
    expect(bodies[0]).toMatchObject({ organization_name: 'Boulangerie', email: 'awa@org.cm', accept_terms: true })
  })
})

describe('Invitation', () => {
  it('signale un lien invalide', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({ message: 'Invitation invalide, expirée ou déjà utilisée.', code: 'invalid_invitation' }, 404)))
    renderAt('/accept-invitation?token=abc', <AcceptInvitationPage />)
    expect(await screen.findByRole('alert')).toHaveTextContent('Invitation invalide, expirée')
  })

  it('active le compte avec le mot de passe choisi', async () => {
    const bodies: Record<string, unknown>[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('/auth/invitations/accept')) { bodies.push(JSON.parse(String(init?.body))); return json(session({ role: 'hr' })) }
      if (url.includes('/auth/invitations/')) return json({ name: 'Paul', email: 'paul@org.cm', role_label: 'RH', organization: 'Org' })
      return new Response(null, { status: 204 })
    }))
    renderAt('/accept-invitation?token=tok123', <AcceptInvitationPage />)

    expect(await screen.findByText(/paul@org\.cm/)).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Choisissez un mot de passe'), 'Nouveau2026x')
    await userEvent.type(screen.getByLabelText('Confirmer le mot de passe'), 'Nouveau2026x')
    await userEvent.click(screen.getByRole('button', { name: 'Activer mon compte' }))

    expect(await screen.findByText('Espace admin')).toBeInTheDocument()
    expect(bodies[0]).toMatchObject({ token: 'tok123', name: 'Paul', password: 'Nouveau2026x' })
  })
})

describe('Accès à l’espace admin', () => {
  it('bloque tant que l’adresse n’est pas confirmée', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json(session({ email_verified: false }))))
    renderAt('/zone', <RequireAuth><p>Contenu protégé</p></RequireAuth>)
    expect(await screen.findByText('Confirmez votre adresse e-mail')).toBeInTheDocument()
    expect(screen.queryByText('Contenu protégé')).not.toBeInTheDocument()
  })

  it('un compte RH ne voit pas les actions de gestion des comptes', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.includes('/auth/me')) return json(session({ role: 'hr', role_label: 'RH' }))
      return json({ data: [user({ id: 'u2', name: 'Bertin' })], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } })
    }))
    renderAt('/users', <UsersPage />)
    expect(await screen.findByText('Bertin')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Inviter/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Désactiver' })).not.toBeInTheDocument()
  })
})
