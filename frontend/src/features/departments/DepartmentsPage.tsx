import { useState, type FormEvent } from 'react'
import { Plus } from 'lucide-react'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Loading, PageHeader, Pagination, Select, StatusBadge, Table, TextArea } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import type { Department } from '../../types/hr'
import { useDepartments, useSaveDepartment, useToggleDepartment, useUsers } from './api'

export function DepartmentsPage() {
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [editing, setEditing] = useState<Department | 'new' | null>(null)
  const list = useDepartments({ q, page })
  const toggle = useToggleDepartment()

  return (
    <>
      <PageHeader
        title="Départements"
        description="Désactiver un département ne désactive pas ses employés."
        actions={<Btn onClick={() => setEditing('new')}><Plus className="size-4" /> Nouveau département</Btn>}
      />
      <input
        type="search"
        placeholder="Rechercher par nom ou code"
        aria-label="Rechercher un département"
        value={q}
        onChange={(e) => { setQ(e.target.value); setPage(1) }}
        className="mb-4 w-full max-w-sm rounded-md border border-slate-300 px-3 py-2 text-sm"
      />
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les départements.</ErrorBox> : (
        <>
          <Table head={['Code', 'Nom', 'Responsable', 'Employés actifs', 'Statut', '']} empty={list.data.data.length === 0}>
            {list.data.data.map((d) => (
              <tr key={d.id} className="hover:bg-slate-50">
                <td className="px-4 py-3 font-mono text-xs">{d.code}</td>
                <td className="px-4 py-3 font-medium text-slate-900">{d.name}</td>
                <td className="px-4 py-3 text-slate-600">{d.responsible?.name ?? '—'}</td>
                <td className="px-4 py-3">{d.employees_count ?? 0}</td>
                <td className="px-4 py-3"><StatusBadge status={d.status} /></td>
                <td className="px-4 py-3 text-right whitespace-nowrap">
                  <Btn variant="ghost" onClick={() => setEditing(d)}>Modifier</Btn>
                  <Btn variant="ghost" onClick={() => toggle.mutate(d)}>{d.status === 'active' ? 'Désactiver' : 'Réactiver'}</Btn>
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {editing && <DepartmentForm department={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function DepartmentForm({ department, onClose }: { department?: Department; onClose: () => void }) {
  const save = useSaveDepartment(department?.id)
  const users = useUsers()
  const errors = fieldErrors(save.error)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const form = new FormData(e.currentTarget)
    save.mutate(
      {
        name: String(form.get('name') ?? ''),
        code: String(form.get('code') ?? ''),
        description: String(form.get('description') ?? '') || null,
        responsible_id: String(form.get('responsible_id') ?? '') || null,
      },
      { onSuccess: onClose },
    )
  }

  return (
    <Dialog title={department ? 'Modifier le département' : 'Nouveau département'} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        {save.isError && !Object.keys(errors).length && <ErrorBox>Enregistrement impossible.</ErrorBox>}
        <div className="grid gap-4 sm:grid-cols-3">
          <div className="sm:col-span-2"><Field label="Nom" name="name" required defaultValue={department?.name} error={errors.name} /></div>
          <Field label="Code" name="code" required maxLength={20} defaultValue={department?.code} error={errors.code} />
        </div>
        <Select label="Responsable (facultatif)" name="responsible_id" defaultValue={department?.responsible?.id ?? ''} error={errors.responsible_id}>
          <option value="">Aucun</option>
          {users.data?.data.map((u) => <option key={u.id} value={u.id}>{u.name} — {u.role_label}</option>)}
        </Select>
        <TextArea label="Description (facultatif)" name="description" defaultValue={department?.description ?? ''} error={errors.description} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>Enregistrer</Btn>
        </div>
      </form>
    </Dialog>
  )
}
