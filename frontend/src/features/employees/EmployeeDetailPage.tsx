import { useState } from 'react'
import { EmployeePinCard } from './EmployeePinCard'
import { EmployeeAttendanceCard } from '../attendance/EmployeeAttendanceCard'
import { ArrowLeft } from 'lucide-react'
import { Link, useParams } from 'react-router'
import { Btn, Card, ErrorBox, Loading, PageHeader, StatusBadge } from '../../components/ui/kit'
import { formatDate } from '../../lib/format'
import { useEmployee, useToggleEmployee } from './api'
import { EmployeeForm } from './EmployeeForm'
import { EmployeeBadgeCard } from '../badges/EmployeeBadgeCard'

export function EmployeeDetailPage() {
  const { id } = useParams()
  const employee = useEmployee(id)
  const toggle = useToggleEmployee()
  const [editing, setEditing] = useState(false)

  if (employee.isPending) return <Loading />
  if (employee.isError) return <ErrorBox>Employé introuvable.</ErrorBox>
  const e = employee.data

  const rows: [string, string][] = [
    ['Matricule', e.employee_number],
    ['Poste', e.job_title ?? '—'],
    ['Département', e.department?.name ?? '—'],
    ['Date d’embauche', formatDate(e.hire_date)],
    ['E-mail', e.email ?? '—'],
    ['Téléphone', e.phone ?? '—'],
  ]

  return (
    <>
      <Link to="/admin/employees" className="mb-3 inline-flex items-center gap-1 text-sm text-brand-700 hover:underline"><ArrowLeft className="size-4" /> Employés</Link>
      <PageHeader
        title={e.full_name}
        actions={<>
          <Btn variant="secondary" onClick={() => setEditing(true)}>Modifier</Btn>
          <Btn variant={e.status === 'active' ? 'danger' : 'secondary'} loading={toggle.isPending} onClick={() => toggle.mutate(e)}>
            {e.status === 'active' ? 'Désactiver' : 'Réactiver'}
          </Btn>
        </>}
      />
      {e.status === 'inactive' && (
        <p className="mb-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
          Employé désactivé le {formatDate(e.deactivated_at)} : il ne peut plus pointer, son historique reste consultable.
        </p>
      )}
      <div className="grid gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <div className="mb-3 flex items-center justify-between"><h2 className="font-semibold text-slate-900">Informations</h2><StatusBadge status={e.status} /></div>
          <dl className="grid grid-cols-3 gap-y-2 text-sm">
            {rows.map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-500">{k}</dt><dd className="col-span-2 text-slate-900">{v}</dd></div>)}
          </dl>
        </Card>
        <EmployeeBadgeCard employeeId={e.id} employeeName={e.full_name} active={e.status === 'active'} />
        <Card className="p-5">
          <h2 className="mb-3 font-semibold text-slate-900">Horaires</h2>
          {e.schedule_assignments?.length ? (
            <ul className="space-y-2 text-sm">
              {e.schedule_assignments.map((a) => (
                <li key={a.effective_from} className="flex justify-between">
                  <span className="font-medium">{a.schedule.name}</span>
                  <span className="text-slate-600">du {formatDate(a.effective_from)} {a.effective_to ? `au ${formatDate(a.effective_to)}` : '· en cours'}</span>
                </li>
              ))}
            </ul>
          ) : <p className="text-sm text-slate-500">Aucun horaire affecté. Affectez-en un depuis la page Horaires.</p>}
        </Card>
        <EmployeePinCard employee={e} />
        <EmployeeAttendanceCard employeeId={e.id} />
      </div>
      {editing && <EmployeeForm employee={e} onClose={() => setEditing(false)} />}
    </>
  )
}
