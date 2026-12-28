import { useState, type FormEvent } from 'react'
import { Btn, Dialog, ErrorBox, TextArea } from '../../components/ui/kit'
import { ApiError, fieldErrors } from '../../services/api/client'
import { usePrintBadges, useRevokeBadge, type PrintFormat } from './api'

export function RevokeDialog({ badge, employeeName, onClose }: { badge: { id: string; badge_number: string }; employeeName: string; onClose: () => void }) {
  const revoke = useRevokeBadge()
  const errors = fieldErrors(revoke.error)
  const onSubmit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    revoke.mutate({ id: badge.id, reason: String(new FormData(e.currentTarget).get('reason') ?? '') }, { onSuccess: onClose })
  }
  return (
    <Dialog title={`Révoquer le badge ${badge.badge_number}`} open onClose={onClose}>
      <form onSubmit={onSubmit} className="space-y-4">
        <p className="text-sm text-slate-700">
          Le badge de <strong>{employeeName}</strong> cessera aussitôt de fonctionner sur les kiosques connectés.
          Un kiosque hors ligne l’apprendra à sa prochaine synchronisation.
        </p>
        {revoke.isError && !errors.reason && <ErrorBox>{revoke.error instanceof ApiError ? revoke.error.message : 'Révocation impossible.'}</ErrorBox>}
        <TextArea label="Motif" name="reason" required rows={2} placeholder="Perte, vol, départ…" error={errors.reason} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" variant="danger" loading={revoke.isPending}>Révoquer</Btn>
        </div>
      </form>
    </Dialog>
  )
}

export function PrintDialog({ ids, onClose, onDone }: { ids: string[]; onClose: () => void; onDone?: () => void }) {
  const print = usePrintBadges()
  const [format, setFormat] = useState<PrintFormat>(ids.length > 1 ? 'a4' : 'card')
  const sheets = Math.ceil(ids.length / 9)
  return (
    <Dialog title={ids.length > 1 ? `Imprimer ${ids.length} badges` : 'Imprimer le badge'} open onClose={onClose}>
      <div className="space-y-4">
        <fieldset className="space-y-2 text-sm">
          <legend className="mb-1 font-medium text-slate-700">Format</legend>
          <label className="flex items-start gap-2 rounded-md border border-slate-200 p-3">
            <input type="radio" name="format" checked={format === 'card'} onChange={() => setFormat('card')} className="mt-0.5" />
            <span><strong>Carte (54 × 85,6 mm)</strong><br /><span className="text-slate-600">Une carte par page, pour une imprimante à cartes PVC.</span></span>
          </label>
          <label className="flex items-start gap-2 rounded-md border border-slate-200 p-3">
            <input type="radio" name="format" checked={format === 'a4'} onChange={() => setFormat('a4')} className="mt-0.5" />
            <span><strong>Feuille A4</strong><br /><span className="text-slate-600">9 cartes par feuille avec traits de coupe ({sheets} feuille{sheets > 1 ? 's' : ''}). Imprimez à 100 %, sans « ajuster à la page ».</span></span>
          </label>
        </fieldset>
        <p className="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">
          Un QR imprimé peut être photocopié. Rangez les badges en lieu sûr et révoquez tout badge perdu.
        </p>
        {print.isError && <ErrorBox>{print.error instanceof ApiError ? print.error.message : 'Impression impossible.'}</ErrorBox>}
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="button" loading={print.isPending} onClick={() => print.mutate({ ids, format }, { onSuccess: () => { onDone?.(); onClose() } })}>Télécharger le PDF</Btn>
        </div>
      </div>
    </Dialog>
  )
}
