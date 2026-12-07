import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { LoginPage } from './LoginPage'

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter><LoginPage /></MemoryRouter>
    </QueryClientProvider>,
  )
}

afterEach(() => vi.unstubAllGlobals())

describe('LoginPage', () => {
  it('signale les champs manquants sans appeler la connexion', async () => {
    const fetchMock = vi.fn(async (_url: string) => new Response(JSON.stringify({ message: 'Unauthenticated.' }), { status: 401 }))
    vi.stubGlobal('fetch', fetchMock)
    renderPage()

    await userEvent.click(await screen.findByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByText('Saisissez votre e-mail.')).toBeInTheDocument()
    expect(screen.getByText('Saisissez votre mot de passe.')).toBeInTheDocument()
    expect(fetchMock.mock.calls.some(([url]) => String(url).includes('/auth/login'))).toBe(false)
  })

  it("affiche le message d'erreur du serveur", async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.includes('/auth/login')) {
        return new Response(JSON.stringify({ message: 'E-mail ou mot de passe incorrect.', code: 'invalid_credentials' }), { status: 422 })
      }
      if (url.includes('/auth/me')) return new Response('{}', { status: 401 })
      return new Response(null, { status: 204 })
    }))
    renderPage()

    await userEvent.type(await screen.findByLabelText('E-mail'), 'rh@exemple.cm')
    await userEvent.type(screen.getByLabelText('Mot de passe'), 'faux')
    await userEvent.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('E-mail ou mot de passe incorrect.')
  })
})
