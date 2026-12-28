import { useState } from 'react'
import { Delete, KeyRound, Loader2 } from 'lucide-react'
import { ApiError } from '../../services/api/client'

const PIN_LENGTH = 4

/**
 * Saisie sans badge : matricule (clavier de la tablette) puis code PIN sur un pavé
 * numérique dont les chiffres ne s'affichent pas. La vérification est faite par le serveur.
 */
export function PinPad({ onSubmit, onCancel, onUnauthorized }: {
  onSubmit: (employeeNumber: string, pin: string) => Promise<void>
  onCancel: () => void
  onUnauthorized: () => void
}) {
  const [number, setNumber] = useState('')
  const [pin, setPin] = useState('')
  const [stage, setStage] = useState<'number' | 'pin'>('number')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const submit = async (code: string) => {
    setBusy(true)
    setError(null)
    try {
      await onSubmit(number, code)
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { onUnauthorized(); return }
      setPin('')
      setError(err instanceof ApiError && err.status < 500 ? err.message : 'Connexion au serveur impossible : le code PIN ne fonctionne qu’en ligne.')
      if (err instanceof ApiError && (err.code === 'employee_inactive' || err.code === 'pin_locked')) setStage('number')
    } finally {
      setBusy(false)
    }
  }

  const press = (digit: string) => {
    if (busy || pin.length >= PIN_LENGTH) return
    const next = pin + digit
    setPin(next)
    if (next.length === PIN_LENGTH) void submit(next)
  }

  return (
    <div className="mx-auto w-full max-w-md text-left" data-testid="pin-pad">
      <h2 className="flex items-center gap-2 text-2xl font-semibold"><KeyRound className="size-6" aria-hidden /> Pointer sans badge</h2>
      {error && <p role="alert" className="mt-4 rounded-lg bg-red-500/20 px-4 py-3 text-red-50">{error}</p>}
      {stage === 'number' ? (
        <form className="mt-6 space-y-4" onSubmit={(e) => { e.preventDefault(); if (number.trim()) { setError(null); setStage('pin') } }}>
          <label className="block">
            <span className="text-blue-100">Votre matricule</span>
            <input autoFocus value={number} onChange={(e) => setNumber(e.target.value.toUpperCase())} autoComplete="off" autoCapitalize="characters"
              className="mt-2 w-full rounded-xl border border-white/30 bg-white/10 px-4 py-4 font-mono text-2xl tracking-wider text-white placeholder:text-blue-200/60 focus:outline-none focus:ring-2 focus:ring-white"
              placeholder="EMP-001" aria-label="Matricule" />
          </label>
          <div className="flex gap-3">
            <button type="button" onClick={onCancel} className="flex-1 rounded-xl border border-white/30 py-4 text-lg hover:bg-white/10">Annuler</button>
            <button type="submit" disabled={!number.trim()} className="flex-1 rounded-xl bg-white py-4 text-lg font-semibold text-brand-900 disabled:opacity-50">Suivant</button>
          </div>
        </form>
      ) : (
        <div className="mt-6">
          <p className="text-blue-100">Code PIN de <span className="font-mono text-white">{number}</span></p>
          <div className="my-5 flex justify-center gap-4" aria-label={`${pin.length} chiffre(s) saisi(s) sur ${PIN_LENGTH}`}>
            {Array.from({ length: PIN_LENGTH }, (_, i) => (
              <span key={i} className={`size-5 rounded-full border-2 border-white ${i < pin.length ? 'bg-white' : ''}`} />
            ))}
          </div>
          <div className="grid grid-cols-3 gap-3">
            {['1', '2', '3', '4', '5', '6', '7', '8', '9'].map((d) => (
              <button key={d} type="button" onClick={() => press(d)} disabled={busy}
                className="rounded-xl bg-white/10 py-5 text-3xl font-semibold hover:bg-white/20 disabled:opacity-50">{d}</button>
            ))}
            <button type="button" onClick={() => { setPin(''); setError(null); setStage('number') }} className="rounded-xl py-5 text-base text-blue-100 hover:bg-white/10">Matricule</button>
            <button type="button" onClick={() => press('0')} disabled={busy} className="rounded-xl bg-white/10 py-5 text-3xl font-semibold hover:bg-white/20 disabled:opacity-50">0</button>
            <button type="button" onClick={() => setPin((p) => p.slice(0, -1))} disabled={busy || !pin} aria-label="Effacer"
              className="flex items-center justify-center rounded-xl py-5 hover:bg-white/10 disabled:opacity-40">{busy ? <Loader2 className="size-7 animate-spin" /> : <Delete className="size-7" />}</button>
          </div>
          <button type="button" onClick={onCancel} className="mt-4 w-full rounded-xl border border-white/30 py-3 text-lg hover:bg-white/10">Annuler</button>
        </div>
      )}
    </div>
  )
}
