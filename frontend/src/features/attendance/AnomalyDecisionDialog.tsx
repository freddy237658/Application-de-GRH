import { useState, type FormEvent } from 'react'
import { Btn, Dialog, TextArea } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import { useUpdateAnomaly, type Anomaly } from './api'

/** Résoudre ou ignorer une anomalie : la note de décision est obligatoire et tracée. */
export function AnomalyDecisionDialog({ anomaly, decision, onClose }: { anomaly: Anomaly; decision: 'resolved' | 'ignored'; onClose: () => void }) {
  const update = useUpdateAnomaly()
  const [note, setNote] = useState('')
  const submit = (e: FormEvent) => { e.preventDefault(); update.mutate({ id: anomaly.id, status: decision, note }, { onSuccess: onClose }) }

  return (
    <Dialog title={`${decision === 'resolved' ? 'Résoudre' : 'Ignorer'} · ${anomaly.type_label}${anomaly.employee ? ` · ${anomaly.employee.name}` : ''}`} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <TextArea label="Note de décision" name="note" placeholder={decision === 'resolved' ? 'Ex. : départ confirmé par le chef de poste, régularisation saisie.' : 'Ex. : test de la tablette par le technicien.'}
          value={note} onChange={(e) => setNote(e.target.value)} error={fieldErrors(update.error).note} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={update.isPending}>{decision === 'resolved' ? 'Marquer résolue' : 'Ignorer l’anomalie'}</Btn>
        </div>
      </form>
    </Dialog>
  )
}
