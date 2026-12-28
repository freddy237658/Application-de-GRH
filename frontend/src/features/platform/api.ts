import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, api, post, put, toQuery } from '../../services/api/client'
import type { CurrentUser } from '../../types/auth'
import type { Paginated } from '../../types/hr'
import type { OrganizationDetail, OrganizationInput, PlatformDashboard, PlatformOrganization } from './types'

export const platformSessionKey = ['platform-session'] as const

/** Session de l'espace INNOVTECH : null si personne n'est connecté, « forbidden » si c'est un compte d'organisation. */
export function usePlatformSession() {
  return useQuery({
    queryKey: platformSessionKey,
    queryFn: async (): Promise<{ user: CurrentUser } | null | 'forbidden'> => {
      try {
        return await api<{ user: CurrentUser }>('/platform/auth/me')
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return null
        if (error instanceof ApiError && error.status === 403) return 'forbidden'
        throw error
      }
    },
    staleTime: 5 * 60_000,
  })
}

export function usePlatformLogin() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (values: { email: string; password: string }) => post<{ user: CurrentUser }>('/platform/auth/login', values),
    onSuccess: (session) => {
      client.setQueryData(platformSessionKey, session)
      client.removeQueries({ queryKey: ['session'] })
    },
  })
}

export function usePlatformLogout() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: () => post('/platform/auth/logout'),
    onSettled: () => {
      client.setQueryData(platformSessionKey, null)
      client.removeQueries({ predicate: (q) => q.queryKey[0] !== 'platform-session' })
    },
  })
}

export function usePlatformDashboard() {
  return useQuery({ queryKey: ['platform', 'dashboard'], queryFn: () => api<PlatformDashboard>('/platform/dashboard') })
}

export function useOrganizations(params: { q?: string; status?: string; page?: number }) {
  return useQuery({
    queryKey: ['platform', 'organizations', params],
    queryFn: () => api<Paginated<PlatformOrganization>>(`/platform/organizations${toQuery(params)}`),
  })
}

export function useOrganization(id: string) {
  return useQuery({ queryKey: ['platform', 'organization', id], queryFn: () => api<OrganizationDetail>(`/platform/organizations/${id}`) })
}

function useInvalidatePlatform() {
  const client = useQueryClient()
  return () => client.invalidateQueries({ queryKey: ['platform'] })
}

export function useSaveOrganization(id?: string) {
  const invalidate = useInvalidatePlatform()
  return useMutation({
    mutationFn: (input: OrganizationInput) => (id
      ? put<{ data: PlatformOrganization }>(`/platform/organizations/${id}`, input)
      : post<{ data: PlatformOrganization }>('/platform/organizations', input)),
    onSuccess: invalidate,
  })
}

export function useSuspendOrganization(id: string) {
  const invalidate = useInvalidatePlatform()
  return useMutation({
    mutationFn: (reason: string) => post<{ data: PlatformOrganization }>(`/platform/organizations/${id}/suspend`, { reason }),
    onSuccess: invalidate,
  })
}

export function useActivateOrganization(id: string) {
  const invalidate = useInvalidatePlatform()
  return useMutation({
    mutationFn: () => post<{ data: PlatformOrganization }>(`/platform/organizations/${id}/activate`),
    onSuccess: invalidate,
  })
}

export function useInviteAdmin(id: string) {
  const invalidate = useInvalidatePlatform()
  return useMutation({
    mutationFn: (input: { name: string; email: string }) => post<{ data: CurrentUser }>(`/platform/organizations/${id}/admins`, input),
    onSuccess: invalidate,
  })
}

export function useResendInvitation(id: string) {
  const invalidate = useInvalidatePlatform()
  return useMutation({
    mutationFn: (userId: string) => post<{ message: string }>(`/platform/organizations/${id}/users/${userId}/resend-invitation`),
    onSuccess: invalidate,
  })
}
