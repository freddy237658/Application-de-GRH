import { useQuery } from '@tanstack/react-query'
import { CheckCircle2, XCircle, Loader2 } from 'lucide-react'
import { api } from '../../services/api/client'

type Health = { status: string; app: string; database: string; redis: string; time: string }

// Vérifie que le frontend, l'API, PostgreSQL et Redis communiquent.
export function HealthCard() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['health'],
    queryFn: () => api<Health>('/health'),
  })

  if (isLoading) {
    return <p className="flex items-center gap-2 text-slate-600"><Loader2 className="size-4 animate-spin" /> Vérification de l'API…</p>
  }
  if (isError || !data) {
    return <p className="flex items-center gap-2 text-red-700"><XCircle className="size-5" /> API injoignable : vérifiez que les conteneurs tournent.</p>
  }
  return (
    <ul className="space-y-2">
      {([['API', data.app], ['PostgreSQL', data.database], ['Redis', data.redis]] as const).map(([label, value]) => (
        <li key={label} className="flex items-center gap-2">
          {value === 'ok' ? <CheckCircle2 className="size-5 text-green-600" /> : <XCircle className="size-5 text-red-600" />}
          <span className="font-medium">{label}</span>
          <span className="text-slate-500">{value}</span>
        </li>
      ))}
    </ul>
  )
}
