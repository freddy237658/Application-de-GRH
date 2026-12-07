import { useEffect, useState } from 'react'

// Écran d'accueil du kiosque ; la lecture QR et la photo arrivent au lot L3.
export function KioskHomePage() {
  const [now, setNow] = useState(() => new Date())
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 1000)
    return () => clearInterval(id)
  }, [])

  const time = now.toLocaleTimeString('fr-FR', { timeZone: 'Africa/Douala', hour: '2-digit', minute: '2-digit', second: '2-digit' })
  const date = now.toLocaleDateString('fr-FR', { timeZone: 'Africa/Douala', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })

  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-4 p-8 text-center">
      <p className="text-sm uppercase tracking-widest text-blue-200">INNOVPOINTAGE</p>
      <p className="text-7xl font-semibold tabular-nums" aria-label="Heure">{time}</p>
      <p className="text-xl capitalize text-blue-100">{date}</p>
      <p className="mt-8 rounded-lg bg-white/10 px-6 py-3 text-lg">Présentez votre badge devant la caméra</p>
    </div>
  )
}
