import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { KeyRound } from 'lucide-react'
import { Btn, Card, Dialog, ErrorBox } from '../../components/ui/kit'
import { api, ApiError, post } from '../../services/api/client'
import { formatDate } from '../../lib/format'
import type { Employee } from '../../types/hr'

/**
 * Code PIN de secours (badge oublié ou perdu) : tiré au hasard par le serveur,
 * affiché une seule fois pour être remis à l'employé.
 */
export function EmployeePinCard({ employee }: { employee: Employee }) {
  const client = useQueryClient()
  const [shown, setShown] = useState<{ pin: string; number: string } | null>(null)
  const refresh = () => Promise.all([client.invalidateQueries({ queryKey: ['employee', employee.id] }), client.invalidateQueries({ queryKey: ['employees'] })])
  const assign = useMutation({
    mutationFn: () => post<{ pin: string; employee_number: string }>(`/admin/employees/${employee.id}/pin`, {}),
    onSuccess: (r) => { setShown({ pin: r.pin, number: r.employee_number }); void refresh() },
  })
  const remove = useMutation({
    mutationFn: () => api<null>(`/admin/employees/${employee.id}/pin`, { method: 'DELETE' }),
    onSuccess: () => { void refresh() },
  })
  const pin = employee.pin
  const active = employee.status === 'active'
  const error = assign.error ?? remove.error

  return (
    <Card className="p-5">
      <div className="mb-3 flex items-center justify-between">
        <h2 className="font-semibold text-slate-900">Code PIN de secours</h2>
        {pin?.set && <span className="rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-800">Actif</span>}
      </div>
      {error && <div className="mb-3"><ErrorBox>{error instanceof ApiError ? error.message : 'Action impossible.'}</ErrorBox></div>}
      <p className="text-sm text-slate-600">
        En cas de badge oublié, l’employé tape son matricule <strong className="font-mono">{employee.employee_number}</strong> et ce code sur la tablette. La photo est alors obligatoire et chaque pointage est signalé dans Anomalies.
      </p>
      {pin?.set ? (
        <>
          <p className="mt-3 text-sm text-slate-700">Code remis le {formatDate(pin.set_at)}.{pin.locked_until && <span className="text-red-700"> Bloqué après trop d’erreurs : un nouveau code le débloque.</span>}</p>
          <div className="mt-4 flex flex-wrap gap-2">
            <Btn variant="secondary" loading={assign.isPending} disabled={!active}
              onClick={() => { if (window.confirm('Donner un nouveau code ? L’ancien cessera de fonctionner.')) assign.mutate() }}>Nouveau code</Btn>
            <Btn variant="danger" loading={remove.isPending} onClick={() => { if (window.confirm('Retirer le code PIN de cet employé ?')) remove.mutate() }}>Retirer</Btn>
          </div>
        </>
      ) : (
        <div className="mt-4">
          {active ? <Btn loading={assign.isPending} onClick={() => assign.mutate()}><KeyRound className="size-4" /> Créer un code</Btn>
            : <p className="text-sm text-slate-500">Employé désactivé.</p>}
        </div>
      )}
      {shown && (
        <Dialog title={`Code PIN · ${employee.full_name}`} open onClose={() => setShown(null)}>
          <div className="space-y-4 text-center">
            <p className="text-sm text-slate-600">Matricule</p>
            <p className="font-mono text-2xl font-semibold text-slate-900">{shown.number}</p>
            <p className="text-sm text-slate-600">Code</p>
            <p className="font-mono text-5xl font-bold tracking-[0.4em] text-brand-900" data-testid="pin">{shown.pin}</p>
            <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-900">Notez ce code et remettez-le à l’employé en main propre. Il ne sera plus affiché : en cas d’oubli, créez-en un nouveau.</p>
            <Btn onClick={() => setShown(null)}>C’est noté</Btn>
          </div>
        </Dialog>
      )}
    </Card>
  )
}
