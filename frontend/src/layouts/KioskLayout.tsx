import { Outlet } from 'react-router'
import { useManifestFor } from '../pwa/install'

export function KioskLayout() {
  // La tablette s'installe comme l'application « Pointage », en plein écran.
  useManifestFor('kiosk')
  return (
    <div className="flex min-h-full flex-col bg-brand-900 text-white">
      <Outlet />
    </div>
  )
}
