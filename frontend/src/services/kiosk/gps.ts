import type { GpsFix } from './client'

/**
 * Position de la tablette en meilleur effort (cahier §4.6) : suivie en continu avec le GPS si la
 * tablette en a un, gardée en mémoire pour chaque pointage et pour le signal de vie.
 * Une position de plus de 10 minutes n'est plus utilisée.
 */
const MAX_AGE_MS = 10 * 60_000
let last: GpsFix | null = null
let watchId: number | null = null

export function startGps(): () => void {
  if (!('geolocation' in navigator) || watchId !== null) return () => undefined
  const keep = (p: GeolocationPosition) => {
    last = { latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: p.coords.accuracy, capturedAt: new Date(p.timestamp).toISOString() }
  }
  const options = { enableHighAccuracy: true, maximumAge: 60_000, timeout: 30_000 }
  navigator.geolocation.getCurrentPosition(keep, () => undefined, options)
  watchId = navigator.geolocation.watchPosition(keep, () => undefined, options)
  return () => {
    if (watchId !== null) navigator.geolocation.clearWatch(watchId)
    watchId = null
  }
}

export function currentFix(): GpsFix | null {
  if (!last || Date.now() - new Date(last.capturedAt).getTime() > MAX_AGE_MS) return null
  return last
}
