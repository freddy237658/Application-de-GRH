import { HealthCard } from './HealthCard'

export function DashboardPage() {
  return (
    <section className="max-w-xl rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
      <h1 className="mb-1 text-xl font-semibold text-slate-900">Environnement de développement</h1>
      <p className="mb-4 text-sm text-slate-600">Si les trois lignes sont vertes, l'installation est terminée.</p>
      <HealthCard />
    </section>
  )
}
