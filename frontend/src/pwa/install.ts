import { useEffect, useState, useSyncExternalStore } from 'react'

/**
 * Deux applications installables sur le même site : l'administration (manifeste généré par
 * vite-plugin-pwa) et la tablette de pointage (public/kiosk.webmanifest). Le navigateur lit le
 * manifeste désigné par <link rel="manifest"> de la page affichée.
 */
const KIOSK_MANIFEST = '/kiosk.webmanifest'
let adminManifest: string | null = null

export function useManifestFor(app: 'admin' | 'kiosk'): void {
  useEffect(() => selectManifest(app), [app])
}

export function selectManifest(app: 'admin' | 'kiosk'): void {
  const link = document.querySelector<HTMLLinkElement>('link[rel="manifest"]')
  if (!link) return
  adminManifest ??= link.getAttribute('href')
  const href = app === 'kiosk' ? KIOSK_MANIFEST : adminManifest
  if (href && link.getAttribute('href') !== href) link.setAttribute('href', href)
}

/** Événement « beforeinstallprompt » de Chrome et Edge (non standard, absent des types DOM). */
type InstallPromptEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> }

let deferred: InstallPromptEvent | null = null
const listeners = new Set<() => void>()
const notify = () => listeners.forEach((l) => l())

/** À appeler au démarrage : l'événement peut arriver avant l'affichage de React. */
export function captureInstallPrompt(): void {
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault()
    deferred = e as InstallPromptEvent
    notify()
  })
  window.addEventListener('appinstalled', () => { deferred = null; notify() })
}

export function isInstalledWindow(): boolean {
  return window.matchMedia?.('(display-mode: standalone)').matches || window.matchMedia?.('(display-mode: fullscreen)').matches || false
}

/** Proposition d'installation, quand le navigateur l'autorise et que l'application n'est pas déjà installée. */
export function useInstallPrompt(): { canInstall: boolean; install: () => Promise<boolean> } {
  const available = useSyncExternalStore((cb) => { listeners.add(cb); return () => listeners.delete(cb) }, () => deferred !== null)
  return {
    canInstall: available && !isInstalledWindow(),
    install: async () => {
      if (!deferred) return false
      const prompt = deferred
      await prompt.prompt()
      const { outcome } = await prompt.userChoice
      if (outcome === 'accepted') { deferred = null; notify() }
      return outcome === 'accepted'
    },
  }
}

/** État du réseau du PC, pour le bandeau « Hors connexion ». */
export function useOnline(): boolean {
  const [online, setOnline] = useState(() => navigator.onLine)
  useEffect(() => {
    const on = () => setOnline(true), off = () => setOnline(false)
    window.addEventListener('online', on)
    window.addEventListener('offline', off)
    return () => { window.removeEventListener('online', on); window.removeEventListener('offline', off) }
  }, [])
  return online
}
