/** Mode rapide (heures de pointe) : l'action évidente part sans attente et le badge suivant est lu tout de suite. */
export type ExpressMode = 'off' | 'peak' | 'always'

function minutes(hhmm: string): number {
  const [h, m] = hhmm.split(':').map(Number)
  return h * 60 + m
}

/** Vrai si l'heure locale de l'organisation tombe dans une des plages « HH:MM-HH:MM ». */
export function isExpressNow(mode: ExpressMode | undefined, windows: string[] | undefined, timezone: string, now = new Date()): boolean {
  if (mode === 'always') return true
  if (mode !== 'peak' || !windows?.length) return false
  const local = now.toLocaleTimeString('fr-FR', { timeZone: timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
  const t = minutes(local)
  return windows.some((w) => {
    const [from, to] = w.split('-')
    if (!from || !to) return false
    const a = minutes(from), b = minutes(to)
    return a <= b ? t >= a && t < b : t >= a || t < b
  })
}
