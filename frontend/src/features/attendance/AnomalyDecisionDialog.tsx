import { useState, type FormEvent } from 'react'
import { Btn, Dialog, TextArea } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import { useAcceptConflict, useUpdateAnomaly, type Anomaly } from './api'
import { ApiError } from '../../services/api/client'
import { ErrorBox } from '../../components/ui/kit'
import { formatTime } from './format'

export type Decision = 'resolved' | 'ignored' | 'accept'
const titles: Record<Decision, string> = { resolved: 'Résoudre', ignored: 'Ignorer', accept: 'Valider le pointage' }

/**
 * Résoudre ou ignorer une anomalie, ou valider un pointage hors ligne en conflit :
 * la note de décision est obligatoire et tracée.
 */
export function AnomalyDecisionDialog({ anomaly, decision, onClose }: { anomaly: Anomaly; decision: Decision; onClose: () => void }) {
  const update = useUpdateAnomaly()
  const accept = useAcceptConflict()
  const mutation = decision === 'accept' ? accept : update
  const [note, setNote] = useState('')
  const submit = (e: FormEvent) => {
    e.preventDefault()
    if (decision === 'accept') accept.mutate({ id: anomaly.id, note }, { onSuccess: onClose })
    else update.mutate({ id: anomaly.id, status: decision, note }, { onSuccess: onClose })
  }
  const general = mutation.error instanceof ApiError && !Object.keys(mutation.error.errors).length ? mutation.error.message : null

  return (
    <Dialog title={`${titles[decision]} · ${anomaly.type_label}${anomaly.employee ? ` · ${anomaly.employee.name}` : ''}`} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        {general && <ErrorBox>{general}</ErrorBox>}
        {decision === 'accept' && anomaly.event && (
          <p className="rounded-md bg-slate-50 p-3 text-sm text-slate-700">
            {anomaly.event.type_label} à {formatTime(anomaly.event.occurred_at)} (heure de la tablette), reçu à {formatTime(anomaly.event.received_at)}.
            Il sera ajouté à la journée comme régularisation RH, avec votre note.
          </p>
        )}
        <TextArea label="Note de décision" name="note" placeholder={decision === 'accept' ? 'Ex. : présence confirmée par le chef d’équipe.' : decision === 'resolved' ? 'Ex. : départ confirmé par le chef de poste, régularisation saisie.' : 'Ex. : test de la tablette par le technicien.'}
          value={note} onChange={(e) => setNote(e.target.value)} error={fieldErrors(mutation.error).note} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" loading={mutation.isPending}>{decision === 'resolved' ? 'Marquer résolue' : decision === 'accept' ? 'Valider le pointage' : 'Ignorer l’anomalie'}</Btn>
        </div>
      </form>
    </Dialog>
  )
}
