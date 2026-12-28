import { useState, type FormEvent } from 'react'
import { Field } from '../../components/ui/Field'
import { Btn, Dialog, ErrorBox, Select } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import { useSaveOrganization } from './api'
import { timezones } from './timezones'
import type { OrganizationInput, PlatformOrganization } from './types'


/** Création d'une organisation (avec son administrateur) ou modification de ses coordonnées. */
export function OrganizationForm({ organization, onClose, onSaved }: {
  organization?: PlatformOrganization
  onClose: () => void
  onSaved: (organization: PlatformOrganization, adminEmail?: string) => void
}) {
  const creating = !organization
  const save = useSaveOrganization(organization?.id)
  const [values, setValues] = useState<OrganizationInput>({
    name: organization?.name ?? '',
    slug: organization?.slug ?? '',
    timezone: organization?.timezone ?? 'Africa/Douala',
    city: organization?.city ?? '',
    contact_phone: organization?.contact_phone ?? '',
    admin_name: '',
    admin_email: '',
  })
  const errors = fieldErrors(save.error)
  const set = (key: keyof OrganizationInput) => (e: { target: { value: string } }) => setValues((v) => ({ ...v, [key]: e.target.value }))

  const submit = (e: FormEvent) => {
    e.preventDefault()
    const input: OrganizationInput = { ...values, slug: values.slug || undefined }
    if (!creating) { delete input.admin_name; delete input.admin_email }
    save.mutate(input, { onSuccess: (res) => onSaved(res.data, creating ? values.admin_email : undefined) })
  }

  return (
    <Dialog title={creating ? 'Nouvelle organisation' : 'Modifier l’organisation'} open onClose={onClose}>
      <form onSubmit={submit} noValidate className="space-y-5">
        {save.isError && !(save.error instanceof ApiError && save.error.status === 422) && <ErrorBox>Enregistrement impossible.</ErrorBox>}
        <fieldset className="space-y-4">
          <legend className="mb-2 text-sm font-semibold text-slate-900">Entreprise</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Nom de l’entreprise" name="name" value={values.name} onChange={set('name')} error={errors.name} required />
            <Field label="Identifiant court (facultatif)" name="slug" placeholder="hotel-akwa" value={values.slug} onChange={set('slug')} error={errors.slug} />
            <Field label="Ville" name="city" value={values.city} onChange={set('city')} error={errors.city} />
            <Field label="Téléphone de contact" name="contact_phone" type="tel" value={values.contact_phone} onChange={set('contact_phone')} error={errors.contact_phone} />
          </div>
          <Select label="Fuseau horaire" name="timezone" value={values.timezone} onChange={set('timezone')} error={errors.timezone}>
            {timezones.map(([tz, label]) => <option key={tz} value={tz}>{label}</option>)}
            {!timezones.some(([tz]) => tz === values.timezone) && <option value={values.timezone}>{values.timezone}</option>}
          </Select>
        </fieldset>
        {creating && (
          <fieldset className="space-y-4 border-t border-slate-100 pt-4">
            <legend className="mb-2 text-sm font-semibold text-slate-900">Administrateur de l’entreprise</legend>
            <p className="text-sm text-slate-600">Il recevra un e-mail pour choisir son mot de passe, puis configurera lui-même les employés, les badges et les kiosques.</p>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Nom complet" name="admin_name" value={values.admin_name} onChange={set('admin_name')} error={errors.admin_name} required />
              <Field label="E-mail" name="admin_email" type="email" value={values.admin_email} onChange={set('admin_email')} error={errors.admin_email} required />
            </div>
          </fieldset>
        )}
        <div className="flex justify-end gap-2 border-t border-slate-100 pt-4">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={save.isPending}>{creating ? 'Créer et envoyer l’invitation' : 'Enregistrer'}</Btn>
        </div>
      </form>
    </Dialog>
  )
}
