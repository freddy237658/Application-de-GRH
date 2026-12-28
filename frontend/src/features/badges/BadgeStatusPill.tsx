import type { BadgeStatus } from '../../types/hr'

const styles: Record<BadgeStatus | 'none', string> = {
  active: 'bg-green-50 text-green-800',
  expired: 'bg-amber-50 text-amber-800',
  revoked: 'bg-red-50 text-red-800',
  replaced: 'bg-slate-100 text-slate-600',
  none: 'bg-slate-100 text-slate-600',
}

export function BadgeStatusPill({ status, label }: { status: BadgeStatus | 'none'; label: string }) {
  return <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${styles[status]}`}>{label}</span>
}
