import type { OrganizationStatus } from './types'

const style: Record<OrganizationStatus, string> = {
  active: 'bg-green-50 text-green-800 ring-green-600/20',
  suspended: 'bg-red-50 text-red-800 ring-red-600/20',
  archived: 'bg-slate-100 text-slate-600 ring-slate-500/20',
}

export function OrganizationStatusPill({ status, label }: { status: OrganizationStatus; label: string }) {
  return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${style[status]}`}>{label}</span>
}
