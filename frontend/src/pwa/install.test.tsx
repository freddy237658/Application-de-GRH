import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { captureInstallPrompt, selectManifest, useInstallPrompt, useOnline } from './install'

function Probe() {
  const { canInstall, install } = useInstallPrompt()
  const online = useOnline()
  return (
    <>
      {canInstall && <button type="button" onClick={() => void install()}>Installer</button>}
      <p>{online ? 'en ligne' : 'hors connexion'}</p>
    </>
  )
}

describe('Application installable', () => {
  it('choisit le manifeste de l’administration ou de la tablette', () => {
    const link = document.createElement('link')
    link.rel = 'manifest'
    link.href = '/manifest.webmanifest'
    document.head.append(link)
    selectManifest('kiosk')
    expect(link.getAttribute('href')).toBe('/kiosk.webmanifest')
    selectManifest('admin')
    expect(link.getAttribute('href')).toBe('/manifest.webmanifest')
    link.remove()
  })

  it('propose l’installation quand le navigateur l’autorise, et suit le réseau', async () => {
    captureInstallPrompt()
    render(<Probe />)
    expect(screen.queryByRole('button', { name: 'Installer' })).toBeNull()

    const prompt = vi.fn(async () => undefined)
    const event = Object.assign(new Event('beforeinstallprompt', { cancelable: true }), { prompt, userChoice: Promise.resolve({ outcome: 'accepted' as const }) })
    act(() => { window.dispatchEvent(event) })
    expect(event.defaultPrevented).toBe(true)
    await userEvent.click(screen.getByRole('button', { name: 'Installer' }))
    expect(prompt).toHaveBeenCalled()
    expect(screen.queryByRole('button', { name: 'Installer' })).toBeNull()

    act(() => { window.dispatchEvent(new Event('offline')) })
    expect(screen.getByText('hors connexion')).toBeInTheDocument()
  })
})
