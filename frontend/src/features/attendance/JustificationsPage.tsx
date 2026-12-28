import { useState, type FormEvent } from 'react'
import { Btn, Dialog, ErrorBox, Loading, PageHeader, Pagination, Table, TextArea } from '../../components/ui/kit'
import { fieldErrors } from '../../services/api/client'
import { useAdjustments, useJustifications, useReviewJustification, type Justification } from './api'
import { formatDay, formatMinutes, formatTime } from './format'
import { SessionDialog } from './SessionDialog'

const statusStyle = { pending: 'bg-amber-50 text-amber-800', justified: 'bg-green-50 text-green-800', rejected: 'bg-red-50 text-red-700' }

/** Justifications et régularisations (cahier module 11). */
export function JustificationsPage() {
  const [tab, setTab] = useState<'justifications' | 'adjustments'>('justifications')
  return (
    <>
      <PageHeader title="Justifications et régularisations" description="Les motifs sont acceptés ou rejetés avec une décision tracée. Les régularisations corrigent un pointage sans jamais modifier l’original." />
      <div role="tablist" className="mb-4 flex w-fit rounded-md border border-slate-300 bg-white p-0.5 text-sm">
        {([['justifications', 'Motifs'], ['adjustments', 'Régularisations']] as const).map(([k, l]) => (
          <button key={k} role="tab" type="button" aria-selected={tab === k} onClick={() => setTab(k)}
            className={`rounded px-3 py-1.5 ${tab === k ? 'bg-brand-900 text-white' : 'text-slate-700 hover:bg-slate-50'}`}>{l}</button>
        ))}
      </div>
      {tab === 'justifications' ? <Justifications /> : <Adjustments />}
    </>
  )
}

function Justifications() {
  const [status, setStatus] = useState('pending')
  const [page, setPage] = useState(1)
  const [review, setReview] = useState<{ j: Justification; decision: 'justified' | 'rejected' } | null>(null)
  const [session, setSession] = useState<string | null>(null)
  const list = useJustifications({ status, page })
  const quick = useReviewJustification()

  return (
    <>
      <select aria-label="État" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="mb-4 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
        <option value="pending">En attente</option>
        <option value="justified">Justifiés</option>
        <option value="rejected">Rejetés</option>
        <option value="">Tous</option>
      </select>
      {list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les motifs.</ErrorBox> : (
        <>
          <Table head={['Journée', 'Employé', 'Objet', 'Motif', 'État', '']} empty={list.data.data.length === 0}>
            {list.data.data.map((j) => (
              <tr key={j.id} className="align-top hover:bg-slate-50">
                <td className="px-4 py-3 whitespace-nowrap">{j.session ? formatDay(j.session.service_date) : '—'}</td>
                <td className="px-4 py-3"><p className="font-medium text-slate-900">{j.employee.name}</p><p className="text-xs text-slate-500">{j.employee.employee_number}</p></td>
                <td className="px-4 py-3">
                  {j.kind_label}
                  <p className="text-xs text-slate-500">{j.event.type_label} à {formatTime(j.event.occurred_at)}{j.kind === 'late' && j.session ? ` · ${formatMinutes(j.session.late_minutes)}` : ''}{j.kind === 'early_leave' && j.session?.early_leave_minutes ? ` · ${formatMinutes(j.session.early_leave_minutes)}` : ''}</p>
                </td>
                <td className="max-w-sm px-4 py-3">« {j.reason} »<p className="text-xs text-slate-500">{j.channel_label} · saisi par {j.recorded_by}</p></td>
                <td className="px-4 py-3">
                  <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${statusStyle[j.status]}`}>{j.status_label}</span>
                  {j.review && <p className="mt-1 text-xs text-slate-500">{j.review.by}{j.review.note ? ` : « ${j.review.note} »` : ''}</p>}
                </td>
                <td className="space-x-2 px-4 py-3 text-right whitespace-nowrap">
                  {j.session && <button type="button" onClick={() => setSession(j.session!.id)} className="text-sm text-slate-600 hover:underline">Journée</button>}
                  {j.status === 'pending' && <>
                    <Btn className="py-1" loading={quick.isPending && quick.variables?.id === j.id} onClick={() => quick.mutate({ id: j.id, decision: 'justified' })}>Accepter</Btn>
                    <Btn variant="danger" className="py-1" onClick={() => setReview({ j, decision: 'rejected' })}>Rejeter</Btn>
                  </>}
                </td>
              </tr>
            ))}
          </Table>
          <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
        </>
      )}
      {review && <RejectDialog j={review.j} onClose={() => setReview(null)} />}
      {session && <SessionDialog id={session} onClose={() => setSession(null)} />}
    </>
  )
}

function RejectDialog({ j, onClose }: { j: Justification; onClose: () => void }) {
  const review = useReviewJustification()
  const [note, setNote] = useState('')
  const submit = (e: FormEvent) => { e.preventDefault(); review.mutate({ id: j.id, decision: 'rejected', note }, { onSuccess: onClose }) }
  return (
    <Dialog title={`Rejeter le motif · ${j.employee.name}`} open onClose={onClose}>
      <form onSubmit={submit} className="space-y-4">
        <p className="text-sm text-slate-600">« {j.reason} »</p>
        <TextArea label="Raison du rejet" name="note" value={note} onChange={(e) => setNote(e.target.value)} error={fieldErrors(review.error).note} />
        <div className="flex justify-end gap-2">
          <Btn type="button" variant="secondary" onClick={onClose}>Annuler</Btn>
          <Btn type="submit" variant="danger" loading={review.isPending}>Rejeter</Btn>
        </div>
      </form>
    </Dialog>
  )
}

function Adjustments() {
  const [page, setPage] = useState(1)
  const [session, setSession] = useState<string | null>(null)
  const list = useAdjustments(page)
  return list.isPending ? <Loading /> : list.isError ? <ErrorBox>Impossible de charger les régularisations.</ErrorBox> : (
    <>
      <Table head={['Journée', 'Employé', 'Pointage', 'Avant', 'Après', 'Motif', 'Auteur']} empty={list.data.data.length === 0}>
        {list.data.data.map((a) => (
          <tr key={a.id} className="align-top hover:bg-slate-50">
            <td className="px-4 py-3 whitespace-nowrap"><button type="button" onClick={() => setSession(a.session)} className="hover:underline">{formatDay(a.service_date)}</button></td>
            <td className="px-4 py-3 font-medium text-slate-900">{a.employee.name}</td>
            <td className="px-4 py-3">{a.event_label}<p className="text-xs text-slate-500">{a.kind === 'correction' ? 'Correction' : 'Ajout'}</p></td>
            <td className="px-4 py-3 tabular-nums text-slate-500">{a.original_time ? formatTime(a.original_time) : '—'}</td>
            <td className="px-4 py-3 font-medium tabular-nums">{formatTime(a.corrected_time)}</td>
            <td className="max-w-sm px-4 py-3">« {a.reason} »</td>
            <td className="px-4 py-3 text-slate-600">{a.author}<p className="text-xs">{formatDay(a.created_at.slice(0, 10))}</p></td>
          </tr>
        ))}
      </Table>
      <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onChange={setPage} />
      {session && <SessionDialog id={session} onClose={() => setSession(null)} />}
    </>
  )
}
