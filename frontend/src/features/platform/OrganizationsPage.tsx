import { useState } from 'react'
import { Plus } from 'lucide-react'
import { Link, useNavigate } from 'react-router'
import { Btn, ErrorBox, Loading, PageHeader, Pagination, Table } from '../../components/ui/kit'
import { formatDate } from '../../lib/format'
import { useOrganizations } from './api'
import { OrganizationForm } from './OrganizationForm'
import { OrganizationStatusPill } from './OrganizationStatusPill'
import { platformPath } from './paths'

export function OrganizationsPage() {
  const [q, setQ] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [creating, setCreating] = useState(false)
  const list = useOrganizations({ q, status, page })
  const navigate = useNavigate()

  return (
    <>
      <PageHeader
        title="Organisations"
        description="Entreprises clientes d’INNOVPOINTAGE. Chacune est administrée par son propre administrateur et ne voit que ses données."
        actions={<Btn onClick={() => setCreating(true)}><Plus className="size-4" /> Nouvelle organisation</Btn>}
      />
      <div className="mb-4 flex flex-wrap gap-3">
        <input type="search" placeholder="Rechercher par nom, identifiant ou ville" aria-label="Rechercher une organisation" value={q}
          onChange={(e) => { setQ(e.target.value); setPage(1) }} className="w-full max-w-sm rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" />
        <select aria-label="Filtrer par statut" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
          <option value="">Tous les statuts</option>
          <option value="active">Actives</option>
          <option value="suspended">Suspendues</option>
        </select>
      </div>
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les organisations.</ErrorBox> : (
        <>
          <Table head={['Organisation', 'Administrateur', 'Employés', 'Kiosques', 'Statut', 'Créée le']} empty={list.data.data.length === 0}>
            {list.data.data.map((o) => (
              <tr key={o.id} className="hover:bg-slate-50">
                <td className="px-4 py-3">
                  <Link to={platformPath.organization(o.id)} className="font-medium text-slate-900 hover:text-brand-700 hover:underline">{o.name}</Link>
                  <p className="text-xs text-slate-500">{o.slug}{o.city ? ` · ${o.city}` : ''}</p>
                </td>
                <td className="px-4 py-3 text-slate-600">
                  {o.admin ? <>{o.admin.name}<p className="text-xs text-slate-500">{o.admin.email}{o.admin.status === 'invited' && <span className="ml-1 text-amber-700">· invitation en attente</span>}</p></> : '—'}
                </td>
                <td className="px-4 py-3 tabular-nums">{o.employees_count}</td>
                <td className="px-4 py-3 tabular-nums">{o.devices_count}</td>
                <td className="px-4 py-3"><OrganizationStatusPill status={o.status} label={o.status_label} /></td>
                <td className="px-4 py-3 text-slate-600">{formatDate(o.created_at)}</td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {creating && (
        <OrganizationForm
          onClose={() => setCreating(false)}
          onSaved={(org, email) => navigate(platformPath.organization(org.id), { state: { invited: email } })}
        />
      )}
    </>
  )
}
