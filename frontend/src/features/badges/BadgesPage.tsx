import { useState } from 'react'
import { Printer } from 'lucide-react'
import { Link } from 'react-router'
import { Btn, Card, ErrorBox, Loading, PageHeader, Pagination, Table } from '../../components/ui/kit'
import { ApiError } from '../../services/api/client'
import { formatDate } from '../../lib/format'
import type { BadgeRow } from '../../types/hr'
import { useBadges, useIssueBadge, useRenewBadge } from './api'
import { PrintDialog, RevokeDialog } from './BadgeDialogs'
import { BadgeStatusPill } from './BadgeStatusPill'

const FILTERS: [string, string][] = [['', 'Tous'], ['active', 'Actifs'], ['none', 'Sans badge'], ['expired', 'Expirés'], ['revoked', 'Révoqués']]

export function BadgesPage() {
  const [q, setQ] = useState('')
  const [badge, setBadge] = useState('')
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<string[]>([])
  const [printing, setPrinting] = useState<string[] | null>(null)
  const [revoking, setRevoking] = useState<BadgeRow | null>(null)
  const list = useBadges({ q, badge, page })
  const issue = useIssueBadge()
  const renew = useRenewBadge()
  const actionError = issue.error ?? renew.error

  const printable = (r: BadgeRow) => r.badge?.status === 'active'
  const rows = list.data?.data ?? []
  const pagePrintable = rows.filter(printable).map((r) => r.badge!.id)
  const toggle = (id: string) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]))

  return (
    <>
      <PageHeader
        title="Badges QR"
        description="Un seul badge actif par employé. Le QR ne contient aucune donnée personnelle : seul un identifiant opaque."
        actions={<Btn disabled={selected.length === 0} onClick={() => setPrinting(selected)}><Printer className="size-4" /> Imprimer la sélection ({selected.length})</Btn>}
      />
      {list.data && (
        <div className="mb-4 grid gap-3 sm:grid-cols-3">
          <Stat label="Badges actifs" value={list.data.stats.active} />
          <Stat label="Employés sans badge valide" value={list.data.stats.without_badge} tone={list.data.stats.without_badge ? 'warn' : undefined} />
          <Stat label="Badges expirés" value={list.data.stats.expired} tone={list.data.stats.expired ? 'warn' : undefined} />
        </div>
      )}
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <input type="search" placeholder="Nom, matricule ou n° de badge" aria-label="Rechercher" value={q}
          onChange={(e) => { setQ(e.target.value); setPage(1) }} className="w-full max-w-sm rounded-md border border-slate-300 px-3 py-2 text-sm" />
        <div className="flex flex-wrap gap-1" role="group" aria-label="Filtrer par état du badge">
          {FILTERS.map(([value, label]) => (
            <button key={value} type="button" aria-pressed={badge === value} onClick={() => { setBadge(value); setPage(1) }}
              className={`rounded-full px-3 py-1 text-sm ${badge === value ? 'bg-brand-700 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50'}`}>{label}</button>
          ))}
        </div>
      </div>
      {actionError && <div className="mb-4"><ErrorBox>{actionError instanceof ApiError ? (Object.values(actionError.errors)[0]?.[0] ?? actionError.message) : 'Action impossible.'}</ErrorBox></div>}
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les badges.</ErrorBox> : (
        <>
          <Table head={['', 'Employé', 'Matricule', 'Badge', 'État', 'Imprimé', '']} empty={rows.length === 0}>
            {rows.length > 0 && (
              <tr className="bg-slate-50 text-xs text-slate-600">
                <td className="px-4 py-2" colSpan={7}>
                  <label className="flex items-center gap-2">
                    <input type="checkbox" aria-label="Tout sélectionner sur la page"
                      checked={pagePrintable.length > 0 && pagePrintable.every((id) => selected.includes(id))}
                      onChange={(e) => setSelected((s) => e.target.checked ? [...new Set([...s, ...pagePrintable])] : s.filter((id) => !pagePrintable.includes(id)))} />
                    Sélectionner les badges actifs de cette page
                  </label>
                </td>
              </tr>
            )}
            {rows.map((r) => (
              <tr key={r.employee.id} className="hover:bg-slate-50">
                <td className="px-4 py-3">
                  {printable(r) && <input type="checkbox" aria-label={`Sélectionner ${r.employee.full_name}`} checked={selected.includes(r.badge!.id)} onChange={() => toggle(r.badge!.id)} />}
                </td>
                <td className="px-4 py-3">
                  <Link to={`/admin/employees/${r.employee.id}`} className="font-medium text-slate-900 hover:underline">{r.employee.full_name}</Link>
                  <p className="text-xs text-slate-500">{[r.employee.job_title, r.employee.department].filter(Boolean).join(' · ')}</p>
                </td>
                <td className="px-4 py-3 font-mono text-xs">{r.employee.employee_number}</td>
                <td className="px-4 py-3 font-mono text-xs">{r.badge?.badge_number ?? '—'}</td>
                <td className="px-4 py-3">
                  {r.badge ? <BadgeStatusPill status={r.badge.status} label={r.badge.status_label} /> : <BadgeStatusPill status="none" label="Aucun badge" />}
                  {r.badge?.expires_at && r.badge.status === 'active' && <p className="mt-1 text-xs text-slate-500">jusqu’au {formatDate(r.badge.expires_at)}</p>}
                </td>
                <td className="px-4 py-3 text-xs text-slate-600">{r.badge?.printed_at ? `${formatDate(r.badge.printed_at)} (${r.badge.print_count}×)` : r.badge ? 'Jamais' : '—'}</td>
                <td className="space-x-3 px-4 py-3 text-right whitespace-nowrap">
                  {!r.badge || r.badge.status === 'revoked' || r.badge.status === 'replaced' ? (
                    <button type="button" className="text-brand-700 hover:underline disabled:opacity-50" disabled={issue.isPending} onClick={() => issue.mutate(r.employee.id)}>Créer le badge</button>
                  ) : (
                    <>
                      {r.badge.status === 'active' && <button type="button" className="text-brand-700 hover:underline" onClick={() => setPrinting([r.badge!.id])}>Imprimer</button>}
                      <button type="button" className="text-brand-700 hover:underline disabled:opacity-50" disabled={renew.isPending}
                        onClick={() => { if (window.confirm(`Renouveler le badge de ${r.employee.full_name} ? L’ancien badge cessera de fonctionner.`)) renew.mutate(r.badge!.id) }}>Renouveler</button>
                      {r.badge.status === 'active' && <button type="button" className="text-red-700 hover:underline" onClick={() => setRevoking(r)}>Révoquer</button>}
                    </>
                  )}
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {printing && <PrintDialog ids={printing} onClose={() => setPrinting(null)} onDone={() => setSelected([])} />}
      {revoking?.badge && <RevokeDialog badge={revoking.badge} employeeName={revoking.employee.full_name} onClose={() => setRevoking(null)} />}
    </>
  )
}

function Stat({ label, value, tone }: { label: string; value: number; tone?: 'warn' }) {
  return (
    <Card className="p-4">
      <p className="text-sm text-slate-600">{label}</p>
      <p className={`text-2xl font-semibold ${tone === 'warn' ? 'text-amber-700' : 'text-slate-900'}`}>{value}</p>
    </Card>
  )
}
