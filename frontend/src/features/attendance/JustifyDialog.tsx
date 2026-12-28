import { useState, type FormEvent } from 'react'
import { Btn, Dialog, ErrorBox, Select, TextArea } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import { useCreateJustification, type Justification } from './api'

/** Saisie par les RH du motif transmis par l'employé (cahier §6.1 : jamais au kiosque). */
export function JustifyDialog({ event, kind, employee, onClose }: { event: string; kind: Justification['kind']; employee: string; onClose: () => void }) {
  const create = useCreateJustification()
  const [reason, setReason] = useState('')
  const [channel, setChannel] = useState('oral')
  const errors = fieldErrors(create.error)
  const submit = (e: FormEvent) => { e.preventDefault(); create.mutate({ event, kind, reason, channel }, { onSuccess: onClose }) }

  return (
    <Dialog title={`${kind === 'late' ? 'Motif du retard' : 'Motif du départ anticipé'} · ${employee}`} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {create.error instanceof ApiError && !Object.keys(create.error.errors).length && <ErrorBox>{create.error.message}</ErrorBox>}
        <TextArea label="Motif donné par l’employé" name="reason" value={reason} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
        <Select label="Reçu par" name="channel" value={channel} onChange={(e) => setChannel(e.target.value)}>
          <option value="oral">Oral</option>
          <option value="written">Écrit (mot, certificat)</option>
          <option value="email">E-mail</option>
          <option value="other">Autre</option>
        </Select>
        <p className="text-xs text-slate-500">Le motif est enregistré « en attente ». Il sera ensuite accepté ou rejeté. Le retard reste visible dans tous les cas.</p>
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={create.isPending}>Enregistrer le motif</Btn>
        </div>
      </form>
    </Dialog>
  )
}
