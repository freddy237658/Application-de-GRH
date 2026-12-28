import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Loader2, Wifi, WifiOff } from 'lucide-react'
import { ApiError } from '../../services/api/client'
import { getMeta, kioskDb, wipeKiosk } from '../../services/kiosk/db'
import { fetchConfig, pairKiosk, sendHeartbeat, syncRegistry, type KioskConfig, type KioskIdentity } from '../../services/kiosk/client'
import { AttendanceFlow } from './AttendanceFlow'

const HEARTBEAT_MS = 60_000
const REGISTRY_MS = 15 * 60_000

type State = { kind: 'loading' } | { kind: 'unpaired'; reason?: string } | { kind: 'ready'; identity: KioskIdentity }

/** Kiosque : jumelage de la tablette puis écran de pointage (lecture QR, action, photo). */
export function KioskHomePage() {
  const [state, setState] = useState<State>({ kind: 'loading' })

  useEffect(() => {
    getMeta<string>('token').then(async (token) => {
      const identity = await getMeta<KioskIdentity>('identity')
      setState(token && identity ? { kind: 'ready', identity } : { kind: 'unpaired' })
    }).catch(() => setState({ kind: 'unpaired' }))
  }, [])

  const onRevoked = useCallback(async () => {
    await wipeKiosk()
    setState({ kind: 'unpaired', reason: 'Ce kiosque a été révoqué ou jumelé sur une autre tablette. Demandez un nouveau code à votre administrateur.' })
  }, [])

  if (state.kind === 'loading') return <div className="flex flex-1 items-center justify-center"><Loader2 className="size-8 animate-spin" aria-label="Chargement" /></div>
  if (state.kind === 'unpaired') return <PairingScreen reason={state.reason} onPaired={(identity) => setState({ kind: 'ready', identity })} />
  return <ReadyScreen identity={state.identity} onRevoked={onRevoked} />
}

function PairingScreen({ reason, onPaired }: { reason?: string; onPaired: (i: KioskIdentity) => void }) {
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const identity = await pairKiosk(code)
      await syncRegistry().catch(() => undefined)
      onPaired(identity)
    } catch (err) {
      setError(err instanceof ApiError
        ? err.status === 429 ? 'Trop d’essais. Patientez une minute.' : err.message
        : 'Serveur injoignable. Vérifiez la connexion Internet de la tablette.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-6 p-8 text-center">
      <p className="text-sm uppercase tracking-widest text-blue-200">INNOVPOINTAGE · Kiosque</p>
      <h1 className="text-3xl font-semibold">Jumeler cette tablette</h1>
      <p className="max-w-md text-blue-100">Dans l’administration, ouvrez <strong>Kiosques</strong>, choisissez le kiosque puis <strong>Jumeler</strong>. Saisissez le code affiché.</p>
      {reason && <p role="alert" className="max-w-md rounded-lg bg-amber-400/20 px-4 py-3 text-amber-100">{reason}</p>}
      <form onSubmit={onSubmit} className="flex w-full max-w-sm flex-col gap-3">
        <label htmlFor="pairing-code" className="sr-only">Code de jumelage</label>
        <input id="pairing-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} autoComplete="off" autoCapitalize="characters" inputMode="text"
          placeholder="XXXX-XXXX" maxLength={9} className="rounded-lg bg-white px-4 py-4 text-center font-mono text-3xl tracking-[0.25em] text-slate-900 placeholder:text-slate-300" />
        {error && <p role="alert" className="rounded-md bg-red-500/20 px-3 py-2 text-red-100">{error}</p>}
        <button type="submit" disabled={busy || code.replace(/[^A-Z0-9]/g, '').length < 8}
          className="rounded-lg bg-white/90 px-4 py-3 text-lg font-semibold text-brand-900 hover:bg-white disabled:opacity-50">
          {busy ? 'Jumelage…' : 'Jumeler'}
        </button>
      </form>
    </div>
  )
}

function ReadyScreen({ identity, onRevoked }: { identity: KioskIdentity; onRevoked: () => void }) {
  const [now, setNow] = useState(() => new Date())
  const [online, setOnline] = useState(() => navigator.onLine)
  const [registry, setRegistry] = useState<{ count: number; validUntil: string | null }>({ count: 0, validUntil: null })
  const [clockSuspect, setClockSuspect] = useState(false)
  const [config, setConfig] = useState<KioskConfig | null>(null)
  const timezone = identity.organization.timezone ?? 'Africa/Douala'

  const refreshLocal = useCallback(async () => {
    setRegistry({ count: await kioskDb.registry.count(), validUntil: (await getMeta<string>('registry_valid_until')) ?? null })
  }, [])

  const handle = useCallback((err: unknown) => {
    if (err instanceof ApiError && err.status === 401) onRevoked()
    else setOnline(false)
  }, [onRevoked])

  useEffect(() => {
    const tick = setInterval(() => setNow(new Date()), 1000)
    const up = () => setOnline(true)
    const down = () => setOnline(false)
    window.addEventListener('online', up)
    window.addEventListener('offline', down)

    const beat = () => sendHeartbeat(0).then((r) => { setOnline(true); setClockSuspect(r.clock_suspect) }).catch(handle)
    // Le compteur local est relu après chaque tentative, réussie ou non (hors ligne : registre déjà en mémoire).
    const sync = () => syncRegistry().catch(handle).finally(refreshLocal)
    getMeta<KioskConfig>('config').then((c) => { if (c) setConfig(c) })
    fetchConfig().then(setConfig).catch(handle)
    beat()
    sync()
    const hb = setInterval(beat, HEARTBEAT_MS)
    const rg = setInterval(sync, REGISTRY_MS)
    return () => { clearInterval(tick); clearInterval(hb); clearInterval(rg); window.removeEventListener('online', up); window.removeEventListener('offline', down) }
  }, [handle, refreshLocal])

  const time = now.toLocaleTimeString('fr-FR', { timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit' })
  const date = now.toLocaleDateString('fr-FR', { timeZone: timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  const stale = registry.validUntil !== null && new Date(registry.validUntil).getTime() < now.getTime()

  return (
    <div className="flex flex-1 flex-col">
      <header className="flex items-center justify-between px-6 py-4 text-sm text-blue-100">
        <span><strong className="text-white">{identity.organization.name}</strong> · {identity.device.name}</span>
        <span className="flex items-center gap-2" aria-live="polite">
          {online ? <><Wifi className="size-4" aria-hidden /> En ligne</> : <><WifiOff className="size-4 text-amber-300" aria-hidden /> Hors ligne</>}
        </span>
      </header>
      <div className="flex items-end justify-between px-6 pb-4">
        <div>
          <p className="text-6xl font-semibold tabular-nums" aria-label="Heure">{time}</p>
          <p className="text-lg capitalize text-blue-100">{date}</p>
        </div>
        <div className="flex max-w-md flex-col items-end gap-2">
          {stale && <p role="alert" className="rounded-md bg-amber-400/20 px-4 py-2 text-amber-100">Registre des badges périmé : reconnectez la tablette à Internet.</p>}
          {clockSuspect && <p role="alert" className="rounded-md bg-amber-400/20 px-4 py-2 text-amber-100">L’heure de la tablette est décalée. Corrigez-la dans les réglages Android.</p>}
        </div>
      </div>
      <AttendanceFlow
        settings={{
          photoRequired: config?.settings.photo_required ?? true,
          soundEnabled: config?.settings.sound_enabled ?? true,
          gpsEnabled: config?.settings.gps_enabled ?? false,
          timezone,
        }}
        onUnauthorized={onRevoked}
        onNetwork={setOnline}
      />
      <footer className="px-6 py-3 text-xs text-blue-200">{registry.count} badge(s) en mémoire · 0 pointage en attente</footer>
    </div>
  )
}
