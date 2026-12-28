import { useState } from 'react'
import { Btn, Card, ErrorBox } from '../../components/ui/kit'
import { ApiError } from '../../services/api/client'
import { formatDate } from '../../lib/format'
import { useBadgeHistory, useIssueBadge, useRenewBadge } from './api'
import { PrintDialog, RevokeDialog } from './BadgeDialogs'
import { BadgeStatusPill } from './BadgeStatusPill'

/** Badge en cours et historique, sur la fiche employé. */
export function EmployeeBadgeCard({ employeeId, employeeName, active }: { employeeId: string; employeeName: string; active: boolean }) {
  const history = useBadgeHistory(employeeId)
  const issue = useIssueBadge()
  const renew = useRenewBadge()
  const [printing, setPrinting] = useState(false)
  const [revoking, setRevoking] = useState(false)
  const badges = history.data ?? []
  const current = badges.find((b) => b.status === 'active' || b.status === 'expired')
  const error = issue.error ?? renew.error

  return (
    <Card className="p-5">
      <div className="mb-3 flex items-center justify-between">
        <h2 className="font-semibold text-slate-900">Badge QR</h2>
        {current && <BadgeStatusPill status={current.status} label={current.status_label} />}
      </div>
      {error && <div className="mb-3"><ErrorBox>{error instanceof ApiError ? (Object.values(error.errors)[0]?.[0] ?? error.message) : 'Action impossible.'}</ErrorBox></div>}
      {current ? (
        <>
          <dl className="grid grid-cols-3 gap-y-1 text-sm">
            <dt className="text-slate-500">Numéro</dt><dd className="col-span-2 font-mono">{current.badge_number}</dd>
            <dt className="text-slate-500">Émis le</dt><dd className="col-span-2">{formatDate(current.issued_at)}</dd>
            <dt className="text-slate-500">Validité</dt><dd className="col-span-2">{current.expires_at ? `jusqu’au ${formatDate(current.expires_at)}` : 'sans limite'}</dd>
            <dt className="text-slate-500">Impression</dt><dd className="col-span-2">{current.printed_at ? `${formatDate(current.printed_at)} (${current.print_count}×)` : 'jamais imprimé'}</dd>
          </dl>
          <div className="mt-4 flex flex-wrap gap-2">
            {current.status === 'active' && <Btn onClick={() => setPrinting(true)}>Imprimer</Btn>}
            <Btn variant="secondary" loading={renew.isPending} disabled={!active}
              onClick={() => { if (window.confirm('Renouveler ce badge ? L’ancien cessera de fonctionner.')) renew.mutate(current.id) }}>Renouveler</Btn>
            {current.status === 'active' && <Btn variant="danger" onClick={() => setRevoking(true)}>Révoquer</Btn>}
          </div>
        </>
      ) : (
        <div className="space-y-3">
          <p className="text-sm text-slate-600">{active ? 'Aucun badge valide : cet employé ne peut pas pointer.' : 'Employé désactivé : aucun badge ne peut être émis.'}</p>
          {active && <Btn loading={issue.isPending} onClick={() => issue.mutate(employeeId)}>Créer le badge</Btn>}
        </div>
      )}
      {badges.length > 1 && (
        <details className="mt-4 text-sm">
          <summary className="cursor-pointer text-slate-600">Historique ({badges.length})</summary>
          <ul className="mt-2 space-y-1">
            {badges.map((b) => (
              <li key={b.id} className="flex items-center justify-between gap-2">
                <span className="font-mono text-xs">{b.badge_number}</span>
                <span className="text-xs text-slate-500">{formatDate(b.issued_at)}{b.revocation_reason ? ` · ${b.revocation_reason}` : ''}</span>
                <BadgeStatusPill status={b.status} label={b.status_label} />
              </li>
            ))}
          </ul>
        </details>
      )}
      {printing && current && <PrintDialog ids={[current.id]} onClose={() => setPrinting(false)} />}
      {revoking && current && <RevokeDialog badge={current} employeeName={employeeName} onClose={() => setRevoking(false)} />}
    </Card>
  )
}
