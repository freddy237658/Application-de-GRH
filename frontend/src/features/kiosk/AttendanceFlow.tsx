import { useCallback, useEffect, useRef, useState } from 'react'
import { Camera, CheckCircle2, CloudOff, Coffee, KeyRound, Loader2, LogIn, LogOut, RotateCcw, ScanLine, Undo2, XCircle, Zap } from 'lucide-react'
import { ApiError } from '../../services/api/client'
import { beep, capturePhoto, closeCamera, openCamera, scanFrame } from '../../services/kiosk/camera'
import { disputeEvent, resolveBadge, resolvePin, sendQueued, type EventType, type ResolvedBadge } from '../../services/kiosk/client'
import { PinPad } from './PinPad'
import { isExpressNow, type ExpressMode } from './express'
import { currentFix, startGps } from '../../services/kiosk/gps'
import { deferToQueue, enqueue, isNetworkError, OfflineRefusal, QueueFull, recordLocalPresence, resolveOffline, settle } from '../../services/kiosk/offline'

const SCAN_EVERY_MS = 250
const AUTO_CONFIRM_SECONDS = 3
const PHOTO_COUNTDOWN_SECONDS = 2
const CHOICE_TIMEOUT_MS = 15_000
const RESULT_MS = 3_500
const SAME_BADGE_COOLDOWN_MS = 6_000
/** Mode rapide : le message reste en bandeau pendant que la caméra lit le badge suivant. */
const EXPRESS_BANNER_MS = 5_000

const actions: Record<EventType, { label: string; icon: typeof LogIn; tone: string }> = {
  arrival: { label: 'Arrivée', icon: LogIn, tone: 'bg-emerald-500 hover:bg-emerald-400 text-emerald-950' },
  break_start: { label: 'Début de pause', icon: Coffee, tone: 'bg-amber-400 hover:bg-amber-300 text-amber-950' },
  break_end: { label: 'Retour de pause', icon: RotateCcw, tone: 'bg-sky-400 hover:bg-sky-300 text-sky-950' },
  departure: { label: 'Départ', icon: LogOut, tone: 'bg-rose-500 hover:bg-rose-400 text-rose-950' },
}

/** Confirmation locale (hors ligne), accordée au genre de l'action. */
const savedText: Record<EventType, string> = {
  arrival: 'arrivée enregistrée',
  break_start: 'début de pause enregistré',
  break_end: 'retour de pause enregistré',
  departure: 'départ enregistré',
}

const stateText: Record<ResolvedBadge['presence']['state'], string> = {
  absent: 'Pas encore arrivé aujourd’hui',
  working: 'Au travail',
  on_break: 'En pause',
  closed: 'Départ déjà enregistré',
}

type Step =
  | { kind: 'scan' }
  | { kind: 'checking' }
  | { kind: 'pin' }
  | { kind: 'choose'; qr: string; ticket?: string; resolved: ResolvedBadge; offline: boolean }
  | { kind: 'photo'; qr: string; ticket?: string; resolved: ResolvedBadge; offline: boolean; type: EventType; mode: 'auto' | 'manual'; count: number }
  | { kind: 'sending'; resolved: ResolvedBadge; type: EventType }
  | { kind: 'done'; message: string; type: EventType; photoMissing: boolean; queued: boolean }
  | { kind: 'error'; message: string }

export type FlowSettings = { photoRequired: boolean; soundEnabled: boolean; gpsEnabled: boolean; timezone: string; queueLimit: number; pinEnabled?: boolean; expressMode?: ExpressMode; expressWindows?: string[] }

/** Dernier pointage, montré en bandeau en mode rapide, avec « Pas moi / annuler ». */
type Recent = { message: string; uuid: string | null; at: number; photoMissing: boolean; queued: boolean; disputed?: string; disputing?: boolean }

/**
 * Parcours de pointage (cahier §4.3) : lecture du QR, action proposée ou choisie,
 * photo en direct pour l'arrivée et le départ, puis confirmation.
 */
export function AttendanceFlow({ settings, onUnauthorized, onNetwork, onQueueChanged }: { settings: FlowSettings; onUnauthorized: () => void; onNetwork: (online: boolean) => void; onQueueChanged: () => void }) {
  const video = useRef<HTMLVideoElement>(null)
  const stream = useRef<MediaStream | null>(null)
  const lastBadge = useRef<{ qr: string; at: number } | null>(null)
  const [step, setStep] = useState<Step>({ kind: 'scan' })
  const [cameraError, setCameraError] = useState<string | null>(null)
  const [countdown, setCountdown] = useState<number | null>(null)
  const [recent, setRecent] = useState<Recent | null>(null)
  const express = useCallback(() => isExpressNow(settings.expressMode, settings.expressWindows, settings.timezone), [settings.expressMode, settings.expressWindows, settings.timezone])

  const startCamera = useCallback(async () => {
    setCameraError(null)
    try {
      if (video.current) stream.current = await openCamera(video.current)
    } catch {
      setCameraError('Caméra indisponible. Autorisez l’accès à la caméra dans le navigateur de la tablette.')
    }
  }, [])

  useEffect(() => {
    // Lancement asynchrone : l'état n'est modifié qu'après la réponse du navigateur.
    const timer = setTimeout(startCamera, 0)
    return () => { clearTimeout(timer); closeCamera(stream.current) }
  }, [startCamera])

  // Position du kiosque en meilleur effort (GPS de la tablette si elle en a un), suivie en continu.
  useEffect(() => (settings.gpsEnabled ? startGps() : undefined), [settings.gpsEnabled])

  const fail = useCallback((err: unknown) => {
    if (err instanceof ApiError && err.status === 401) { onUnauthorized(); return }
    if (settings.soundEnabled) beep(false)
    const message = err instanceof ApiError || err instanceof OfflineRefusal || err instanceof QueueFull
      ? err.message
      : 'Erreur inattendue : pointage non enregistré. Réessayez.'
    setStep({ kind: 'error', message })
  }, [onUnauthorized, settings.soundEnabled])

  /** En ligne : le serveur vérifie le badge. Sans réseau : registre local valide uniquement (§7.2). */
  const check = useCallback(async (qr: string) => {
    if (navigator.onLine) {
      try {
        const resolved = await resolveBadge(qr)
        onNetwork(true)
        return { resolved, offline: false }
      } catch (err) {
        if (!isNetworkError(err)) throw err
        onNetwork(false)
      }
    } else {
      onNetwork(false)
    }
    return { resolved: await resolveOffline(qr, new Date(), settings.timezone), offline: true }
  }, [onNetwork, settings.timezone])

  // 1. Lecture du QR.
  useEffect(() => {
    if (step.kind !== 'scan' || cameraError) return
    const id = setInterval(() => {
      const v = video.current
      const qr = v ? scanFrame(v) : null
      if (!qr) return
      const last = lastBadge.current
      if (last && last.qr === qr && Date.now() - last.at < SAME_BADGE_COOLDOWN_MS) return
      lastBadge.current = { qr, at: Date.now() }
      clearInterval(id)
      setStep({ kind: 'checking' })
      check(qr)
        .then(({ resolved, offline }) => setStep({ kind: 'choose', qr, resolved, offline }))
        .catch(fail)
    }, SCAN_EVERY_MS)
    return () => clearInterval(id)
  }, [step.kind, cameraError, fail, check])

  /**
   * Le pointage est d'abord écrit sur la tablette (§7.1), puis envoyé tout de suite si le réseau répond.
   * Coupure pendant l'envoi : il reste en file et part avec la prochaine synchronisation.
   */
  /** Fin d'un pointage : écran de confirmation, ou en mode rapide un bandeau et retour immédiat à la lecture. */
  const finish = useCallback((r: { message: string; type: EventType; photoMissing: boolean; queued: boolean; uuid: string | null }) => {
    if (express()) {
      setRecent({ message: r.message, uuid: r.uuid, at: Date.now(), photoMissing: r.photoMissing, queued: r.queued })
      setStep({ kind: 'scan' })
    } else {
      setStep({ kind: 'done', message: r.message, type: r.type, photoMissing: r.photoMissing, queued: r.queued })
    }
  }, [express])

  const dispute = useCallback(async () => {
    const r = recent
    if (!r?.uuid || r.disputing || r.disputed) return
    setRecent({ ...r, disputing: true, at: Date.now() })
    try {
      const { message } = await disputeEvent(r.uuid)
      setRecent({ ...r, disputing: false, disputed: message, at: Date.now() })
    } catch (err) {
      setRecent({ ...r, disputing: false, disputed: err instanceof ApiError ? err.message : 'Signalement impossible : adressez-vous aux RH.', at: Date.now() })
    }
  }, [recent])

  // Le bandeau du mode rapide disparaît seul.
  useEffect(() => {
    if (!recent) return
    const t = setTimeout(() => setRecent(null), Math.max(0, recent.at + EXPRESS_BANNER_MS - Date.now()))
    return () => clearTimeout(t)
  }, [recent])

  const send = useCallback(async (qr: string, resolved: ResolvedBadge, type: EventType, mode: 'auto' | 'manual', photo: Blob | null, offline: boolean, ticket?: string) => {
    setStep({ kind: 'sending', resolved, type })
    let entry
    try {
      entry = await enqueue({ qr, pinTicket: ticket ?? null, employeeId: resolved.employee.id, type, selectionMode: mode, photo, gps: settings.gpsEnabled ? currentFix() : null, employeeName: resolved.employee.name, offline, limit: settings.queueLimit })
    } catch (err) {
      fail(err)
      return
    }
    const local = async () => {
      await recordLocalPresence(resolved.employee.id, type, entry.occurredAt, settings.timezone)
      onQueueChanged()
      if (settings.soundEnabled) beep(true)
      lastBadge.current = { qr, at: Date.now() }
      const at = new Date(entry.occurredAt).toLocaleTimeString('fr-FR', { timeZone: settings.timezone, hour: '2-digit', minute: '2-digit' })
      finish({ message: `${resolved.employee.first_name}, ${savedText[type]} à ${at} sur la tablette.`, type, photoMissing: false, queued: true, uuid: null })
    }
    if (offline) { await local(); return }

    try {
      const result = await sendQueued(entry)
      await settle(entry.uuid)
      await recordLocalPresence(resolved.employee.id, type, entry.occurredAt, settings.timezone)
      onNetwork(true)
      onQueueChanged()
      if (settings.soundEnabled) beep(true)
      lastBadge.current = { qr, at: Date.now() }
      finish({ message: result.message, type, photoMissing: result.event.capture_status === 'missing', queued: false, uuid: entry.uuid })
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { onUnauthorized(); return }
      if (isNetworkError(err)) {
        await deferToQueue(entry.uuid)
        onNetwork(false)
        await local()
        return
      }
      // Refus en ligne (règle du cahier) : rien n'est enregistré, l'événement quitte la file.
      await settle(entry.uuid)
      onQueueChanged()
      fail(err)
    }
  }, [fail, finish, onNetwork, onQueueChanged, onUnauthorized, settings.gpsEnabled, settings.queueLimit, settings.soundEnabled, settings.timezone])

  const choose = useCallback((qr: string, resolved: ResolvedBadge, offline: boolean, type: EventType, mode: 'auto' | 'manual', ticket?: string) => {
    // Sans badge (code PIN), la photo est la seule preuve d'identité : prise pour chaque pointage.
    const needsPhoto = !!ticket || (settings.photoRequired && (type === 'arrival' || type === 'departure'))
    // Mode rapide : photo après 1 s au lieu de 3 (la caméra est déjà ouverte).
    if (needsPhoto) setStep({ kind: 'photo', qr, ticket, resolved, offline, type, mode, count: express() ? 0 : PHOTO_COUNTDOWN_SECONDS })
    else void send(qr, resolved, type, mode, null, offline, ticket)
  }, [express, send, settings.photoRequired])

  /** Matricule + code PIN vérifiés par le serveur (jamais sur la tablette). */
  const checkPin = useCallback(async (employeeNumber: string, pin: string) => {
    const r = await resolvePin(employeeNumber, pin)
    onNetwork(true)
    const { pin_ticket: ticket, ...resolved } = r
    setStep({ kind: 'choose', qr: '', ticket, resolved, offline: false })
  }, [onNetwork])

  // 2. Action proposée : confirmée seule après quelques secondes si elle est évidente.
  useEffect(() => {
    if (step.kind !== 'choose') return
    const { proposed, allowed } = step.resolved.presence
    if (allowed.length === 0) {
      const t = setTimeout(() => setStep({ kind: 'scan' }), RESULT_MS)
      return () => clearTimeout(t)
    }
    if (!proposed) {
      const t = setTimeout(() => setStep({ kind: 'scan' }), CHOICE_TIMEOUT_MS)
      return () => clearTimeout(t)
    }
    // Mode rapide : l'action évidente part tout de suite (le PIN garde sa confirmation).
    if (!step.ticket && express()) {
      const t = setTimeout(() => choose(step.qr, step.resolved, step.offline, proposed, 'auto', step.ticket), 0)
      return () => clearTimeout(t)
    }
    let left = AUTO_CONFIRM_SECONDS
    const tick = () => {
      setCountdown(left)
      if (left === 0) { setCountdown(null); choose(step.qr, step.resolved, step.offline, proposed, 'auto', step.ticket); return true }
      left -= 1
      return false
    }
    const first = setTimeout(tick, 0)
    const id = setInterval(() => { if (tick()) clearInterval(id) }, 1000)
    return () => { clearTimeout(first); clearInterval(id); setCountdown(null) }
  }, [step, choose, express])

  // 3. Photo en direct, après un court compte à rebours.
  useEffect(() => {
    if (step.kind !== 'photo') return
    const t = setTimeout(async () => {
      if (step.count > 0) { setStep({ ...step, count: step.count - 1 }); return }
      const v = video.current
      const photo = v ? await capturePhoto(v) : null
      void send(step.qr, step.resolved, step.type, step.mode, photo, step.offline, step.ticket)
    }, 1000)
    return () => clearTimeout(t)
  }, [step, send])

  // 4. Retour à la lecture.
  useEffect(() => {
    if (step.kind !== 'done' && step.kind !== 'error') return
    const t = setTimeout(() => setStep({ kind: 'scan' }), step.kind === 'done' ? RESULT_MS : RESULT_MS + 1000)
    return () => clearTimeout(t)
  }, [step])

  const time = (iso: string | null) => iso ? new Date(iso).toLocaleTimeString('fr-FR', { timeZone: settings.timezone, hour: '2-digit', minute: '2-digit' }) : ''
  const flash = step.kind === 'photo' && step.count === 0

  return (
    <div className="grid flex-1 gap-6 px-6 pb-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
      <div className="relative overflow-hidden rounded-2xl bg-black/40 ring-1 ring-white/10">
        <video ref={video} className="size-full -scale-x-100 object-cover" aria-label="Caméra du kiosque" />
        {step.kind === 'scan' && !cameraError && (
          <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
            <div className="size-56 rounded-3xl border-4 border-white/70 shadow-[0_0_0_9999px_rgba(15,23,42,0.35)]" />
          </div>
        )}
        {step.kind === 'photo' && (
          <div className={`absolute inset-0 flex items-center justify-center transition ${flash ? 'bg-white/80' : ''}`}>
            {!flash && <span className="text-9xl font-bold text-white drop-shadow-lg">{step.count}</span>}
          </div>
        )}
        {cameraError && (
          <div className="absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 text-center">
            <Camera className="size-10 text-amber-300" aria-hidden />
            <p role="alert" className="max-w-sm text-amber-100">{cameraError}</p>
            <button type="button" onClick={startCamera} className="rounded-lg bg-white/90 px-4 py-2 font-semibold text-brand-900">Réessayer</button>
          </div>
        )}
      </div>

      <section className="flex flex-col items-center justify-center rounded-2xl bg-white/5 p-8 text-center ring-1 ring-white/10" aria-live="assertive">
        {step.kind === 'scan' && (
          <>
            {recent ? (
              <div className="mb-8 w-full rounded-2xl bg-emerald-500/15 p-5 ring-1 ring-emerald-400/40" data-testid="express-banner">
                <p className="flex items-center justify-center gap-3 text-2xl font-semibold"><CheckCircle2 className="size-8 shrink-0 text-emerald-400" aria-hidden /> {recent.message}</p>
                {recent.queued && <p className="mt-2 flex items-center justify-center gap-2 text-amber-100"><CloudOff className="size-5" aria-hidden /> Envoi dès le retour du réseau.</p>}
                {recent.photoMissing && <p className="mt-2 text-amber-200">Photo non prise : les RH en sont informés.</p>}
                {recent.disputed ? <p className="mt-3 text-blue-100">{recent.disputed}</p> : recent.uuid && (
                  <button type="button" onClick={() => void dispute()} disabled={recent.disputing}
                    className="mt-3 inline-flex items-center gap-2 rounded-lg border border-white/30 px-4 py-2 text-white hover:bg-white/10 disabled:opacity-50">
                    <Undo2 className="size-4" aria-hidden /> Pas moi / annuler
                  </button>
                )}
              </div>
            ) : <ScanLine className="mb-4 size-14 text-blue-200" aria-hidden />}
            <p className="text-3xl font-semibold">{recent ? 'Au suivant : présentez votre badge' : 'Présentez votre badge'}</p>
            {express() && <p className="mt-3 inline-flex items-center gap-2 rounded-full bg-amber-300/20 px-3 py-1 text-sm text-amber-100"><Zap className="size-4" aria-hidden /> Mode rapide</p>}
            <p className="mt-2 text-lg text-blue-100">Tenez le QR code face à la caméra, à 20 cm environ.</p>
            {settings.pinEnabled && (
              <button type="button" onClick={() => setStep({ kind: 'pin' })}
                className="mt-10 inline-flex items-center gap-2 rounded-xl border border-white/30 px-5 py-3 text-lg text-white hover:bg-white/10">
                <KeyRound className="size-5" aria-hidden /> Pas de badge ? Matricule et code
              </button>
            )}
          </>
        )}
        {step.kind === 'pin' && <PinPad onSubmit={checkPin} onCancel={() => setStep({ kind: 'scan' })} onUnauthorized={onUnauthorized} />}
        {step.kind === 'checking' && <><Loader2 className="mb-4 size-12 animate-spin" aria-hidden /><p className="text-2xl">Vérification du badge…</p></>}

        {(step.kind === 'choose' || step.kind === 'photo' || step.kind === 'sending') && (
          <div className="w-full">
            <p className="text-4xl font-semibold">{step.resolved.employee.name}</p>
            <p className="mt-1 text-lg text-blue-100">{[step.resolved.employee.job_title, step.resolved.employee.employee_number].filter(Boolean).join(' · ')}</p>
            {step.kind === 'choose' && (
              <>
                {step.ticket && <p className="mt-3 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-sm text-blue-100"><KeyRound className="size-4" aria-hidden /> Sans badge : photo obligatoire</p>}
                {step.offline && <p className="mt-3 inline-flex items-center gap-2 rounded-full bg-amber-400/20 px-3 py-1 text-sm text-amber-100"><CloudOff className="size-4" aria-hidden /> Sans réseau : état connu de la tablette</p>}
                <p className="mt-4 text-blue-100">
                  {stateText[step.resolved.presence.state]}
                  {step.resolved.presence.state !== 'absent' && step.resolved.presence.opened_at && ` · arrivé à ${time(step.resolved.presence.opened_at)}`}
                  {step.resolved.presence.state === 'closed' && step.resolved.presence.closed_at && ` · parti à ${time(step.resolved.presence.closed_at)}`}
                </p>
                {step.resolved.presence.allowed.length === 0 ? (
                  <p role="alert" className="mt-8 rounded-lg bg-amber-400/20 px-4 py-3 text-lg text-amber-100">Journée déjà clôturée. Adressez-vous aux RH en cas d’erreur.</p>
                ) : (
                  <div className="mt-8 grid gap-3">
                    {[...step.resolved.presence.allowed]
                      .sort((a, b) => (a === step.resolved.presence.proposed ? -1 : b === step.resolved.presence.proposed ? 1 : 0))
                      .map((type) => {
                        const { label, icon: Icon, tone } = actions[type]
                        const proposed = type === step.resolved.presence.proposed
                        return (
                          <button key={type} type="button"
                            onClick={() => choose(step.qr, step.resolved, step.offline, type, proposed ? 'auto' : 'manual', step.ticket)}
                            className={`flex items-center justify-center gap-3 rounded-xl px-6 font-semibold ${proposed || !step.resolved.presence.proposed ? `py-5 text-2xl ${tone}` : 'border border-white/30 py-3 text-lg text-white hover:bg-white/10'}`}>
                            <Icon className="size-7" aria-hidden /> {label}
                            {proposed && countdown !== null && <span className="ml-2 rounded-full bg-black/15 px-3 py-0.5 text-lg tabular-nums">{countdown}</span>}
                          </button>
                        )
                      })}
                    <button type="button" onClick={() => setStep({ kind: 'scan' })} className="mt-2 text-blue-200 underline-offset-4 hover:underline">Annuler</button>
                  </div>
                )}
              </>
            )}
            {step.kind === 'photo' && <p className="mt-8 text-2xl">{actions[step.type].label} · <strong>Regardez la caméra</strong></p>}
            {step.kind === 'sending' && <p className="mt-8 flex items-center justify-center gap-3 text-2xl"><Loader2 className="size-7 animate-spin" aria-hidden /> Enregistrement…</p>}
          </div>
        )}

        {step.kind === 'done' && (
          <>
            <CheckCircle2 className="mb-4 size-20 text-emerald-400" aria-hidden />
            <p className="text-3xl font-semibold">{step.message}</p>
            {step.queued && <p className="mt-3 flex items-center gap-2 text-amber-100"><CloudOff className="size-5" aria-hidden /> Envoi automatique dès le retour du réseau.</p>}
            {step.photoMissing && <p className="mt-3 text-amber-200">Photo non prise : les RH en sont informés.</p>}
          </>
        )}
        {step.kind === 'error' && (
          <>
            <XCircle className="mb-4 size-20 text-rose-400" aria-hidden />
            <p role="alert" className="text-2xl font-semibold">{step.message}</p>
          </>
        )}
      </section>
    </div>
  )
}
