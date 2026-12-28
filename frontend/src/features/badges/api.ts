import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, download, post, toQuery } from '../../services/api/client'
import type { Badge, BadgeList } from '../../types/hr'

export type BadgeFilters = { q?: string; badge?: string; department?: string; page?: number }
export type PrintFormat = 'card' | 'a4'

export function useBadges(filters: BadgeFilters) {
  return useQuery({ queryKey: ['badges', filters], queryFn: () => api<BadgeList>(`/admin/badges${toQuery(filters)}`) })
}

export function useBadgeHistory(employeeId: string | undefined) {
  return useQuery({
    queryKey: ['badges', 'employee', employeeId],
    queryFn: () => api<{ data: Badge[] }>(`/admin/employees/${employeeId}/badges`).then((r) => r.data),
    enabled: !!employeeId,
  })
}

function useBadgeMutation<V>(fn: (v: V) => Promise<unknown>) {
  const client = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => client.invalidateQueries({ queryKey: ['badges'] }) })
}

export const useIssueBadge = () => useBadgeMutation((employeeId: string) => post<{ data: Badge }>(`/admin/employees/${employeeId}/badges`))
export const useRenewBadge = () => useBadgeMutation((badgeId: string) => post<{ data: Badge }>(`/admin/badges/${badgeId}/renew`))
export const useRevokeBadge = () => useBadgeMutation(({ id, reason }: { id: string; reason: string }) => post(`/admin/badges/${id}/revoke`, { reason }))
export const usePrintBadges = () =>
  useBadgeMutation(({ ids, format }: { ids: string[]; format: PrintFormat }) => download('/admin/badges/print', { badge_ids: ids, format }, 'badges.pdf'))
