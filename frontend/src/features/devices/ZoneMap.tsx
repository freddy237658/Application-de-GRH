import 'leaflet/dist/leaflet.css'
import { useEffect } from 'react'
import { Circle, CircleMarker, MapContainer, TileLayer, Tooltip, useMap, useMapEvents } from 'react-leaflet'

type Point = { latitude: number; longitude: number }

function ClickToPlace({ onPick }: { onPick: (p: Point) => void }) {
  useMapEvents({ click: (e) => onPick({ latitude: e.latlng.lat, longitude: e.latlng.lng }) })
  return null
}

/** Recentre la carte quand le centre change (bouton « position de la tablette », saisie manuelle). */
function Follow({ center, radius }: { center: Point; radius: number }) {
  const map = useMap()
  useEffect(() => {
    const zoom = radius > 1500 ? 14 : radius > 400 ? 16 : 17
    map.setView([center.latitude, center.longitude], zoom)
  }, [map, center.latitude, center.longitude, radius])
  return null
}

/**
 * Carte OpenStreetMap : cercle de la zone (cliquer pour déplacer le centre) et dernière position
 * connue de la tablette, avec sa marge d'erreur.
 */
export default function ZoneMap({ center, radius, tablet, onPick }: {
  center: Point
  radius: number
  tablet?: (Point & { accuracy_m: number | null }) | null
  onPick: (p: Point) => void
}) {
  return (
    <MapContainer center={[center.latitude, center.longitude]} zoom={17} className="h-80 w-full rounded-lg border border-slate-200" scrollWheelZoom>
      <TileLayer attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' url="https://tile.openstreetmap.org/{z}/{x}/{y}.png" maxZoom={19} />
      <Circle center={[center.latitude, center.longitude]} radius={radius} pathOptions={{ color: '#0f3a6e', fillColor: '#3b82f6', fillOpacity: 0.15 }} />
      <CircleMarker center={[center.latitude, center.longitude]} radius={5} pathOptions={{ color: '#0f3a6e', fillOpacity: 1 }} />
      {tablet && (
        <>
          {tablet.accuracy_m !== null && <Circle center={[tablet.latitude, tablet.longitude]} radius={tablet.accuracy_m} pathOptions={{ color: '#d97706', weight: 1, fillOpacity: 0.08, dashArray: '4 4' }} />}
          <CircleMarker center={[tablet.latitude, tablet.longitude]} radius={7} pathOptions={{ color: '#ffffff', weight: 2, fillColor: '#d97706', fillOpacity: 1 }}>
            <Tooltip direction="top" offset={[0, -6]} permanent>Tablette</Tooltip>
          </CircleMarker>
        </>
      )}
      <ClickToPlace onPick={onPick} />
      <Follow center={center} radius={radius} />
    </MapContainer>
  )
}
