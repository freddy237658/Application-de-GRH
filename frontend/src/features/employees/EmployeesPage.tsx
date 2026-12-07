import { useState } from 'react'
import { Plus } from 'lucide-react'
import { Link } from 'react-router'
import { Btn, ErrorBox, Loading, PageHeader, Pagination, StatusBadge, Table } from '../../components/ui/kit'
import { useDepartments } from '../departments/api'
import { useEmployees } from './api'
import { EmployeeForm } from './EmployeeForm'

export function EmployeesPage() {
  const [filters, setFilters] = useState({ q: '', status: 'active', department: '', page: 1 })
  const [creating, setCreating] = useState(false)
  const list = useEmployees(filters)
  const departments = useDepartments({ per_page: 100 })
  const set = (patch: Partial<typeof filters>) => setFilters((f) => ({ ...f, page: 1, ...patch }))

  return (
    <>
      <PageHeader title="Employés" actions={<Btn onClick={() => setCreating(true)}><Plus className="size-4" /> Nouvel employé</Btn>} />
      <div className="mb-4 flex flex-wrap gap-3">
        <input type="search" placeholder="Nom ou matricule" aria-label="Rechercher un employé" value={filters.q}
          onChange={(e) => set({ q: e.target.value })} className="w-64 rounded-md border border-slate-300 px-3 py-2 text-sm" />
        <select aria-label="Filtrer par statut" value={filters.status} onChange={(e) => set({ status: e.target.value })} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="active">Actifs</option>
          <option value="inactive">Désactivés</option>
          <option value="">Tous</option>
        </select>
        <select aria-label="Filtrer par département" value={filters.department} onChange={(e) => set({ department: e.target.value })} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="">Tous les départements</option>
          {departments.data?.data.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
        </select>
      </div>
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les employés.</ErrorBox> : (
        <>
          <Table head={['Matricule', 'Nom', 'Poste', 'Département', 'Statut']} empty={list.data.data.length === 0}>
            {list.data.data.map((e) => (
              <tr key={e.id} className="hover:bg-slate-50">
                <td className="px-4 py-3 font-mono text-xs">{e.employee_number}</td>
                <td className="px-4 py-3"><Link to={`/admin/employees/${e.id}`} className="font-medium text-brand-700 hover:underline">{e.last_name.toUpperCase()} {e.first_name}</Link></td>
                <td className="px-4 py-3 text-slate-600">{e.job_title ?? '—'}</td>
                <td className="px-4 py-3 text-slate-600">{e.department?.name ?? '—'}</td>
                <td className="px-4 py-3"><StatusBadge status={e.status} /></td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={(page) => setFilters((f) => ({ ...f, page }))} />
        </>
      )}
      {creating && <EmployeeForm onClose={() => setCreating(false)} />}
    </>
  )
}
