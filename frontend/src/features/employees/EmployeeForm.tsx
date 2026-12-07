import type { FormEvent } from 'react'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Select } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import type { Employee } from '../../types/hr'
import { useDepartments } from '../departments/api'
import { useSaveEmployee } from './api'

export function EmployeeForm({ employee, onClose, onSaved }: { employee?: Employee; onClose: () => void; onSaved?: (e: Employee) => void }) {
  const save = useSaveEmployee(employee?.id)
  const departments = useDepartments({ status: 'active', per_page: 100 })
  const errors = fieldErrors(save.error)

  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    const v = (k: string) => String(f.get(k) ?? '').trim() || null
    save.mutate(
      {
        employee_number: v('employee_number') ?? '',
        first_name: v('first_name') ?? '',
        last_name: v('last_name') ?? '',
        department_id: v('department_id'),
        email: v('email'),
        phone: v('phone'),
        job_title: v('job_title'),
        hire_date: v('hire_date'),
      },
      { onSuccess: (saved) => { onSaved?.(saved); onClose() } },
    )
  }

  return (
    <Dialog title={employee ? 'Modifier l’employé' : 'Nouvel employé'} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4" noValidate>
        {save.isError && !Object.keys(errors).length && <ErrorBox>Enregistrement impossible.</ErrorBox>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Matricule" name="employee_number" required defaultValue={employee?.employee_number} placeholder="EMP-2026-001" error={errors.employee_number} />
          <Select label="Département" name="department_id" defaultValue={employee?.department?.id ?? ''} error={errors.department_id}>
            <option value="">Aucun</option>
            {departments.data?.data.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
          </Select>
          <Field label="Prénom" name="first_name" required defaultValue={employee?.first_name} error={errors.first_name} />
          <Field label="Nom" name="last_name" required defaultValue={employee?.last_name} error={errors.last_name} />
          <Field label="Poste" name="job_title" defaultValue={employee?.job_title ?? ''} error={errors.job_title} />
          <Field label="Date d’embauche" name="hire_date" type="date" defaultValue={employee?.hire_date ?? ''} error={errors.hire_date} />
          <Field label="E-mail (facultatif)" name="email" type="email" defaultValue={employee?.email ?? ''} error={errors.email} />
          <Field label="Téléphone (facultatif)" name="phone" type="tel" defaultValue={employee?.phone ?? ''} error={errors.phone} />
        </div>
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>Enregistrer</Btn>
        </div>
      </form>
    </Dialog>
  )
}
