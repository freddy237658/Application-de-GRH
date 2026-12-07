import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, put, toQuery } from '../../services/api/client'
import type { CurrentUser } from '../../types/auth'
import type { Paginated } from '../../types/hr'

export type UserInput = { name: string; email?: string; role: 'org_admin' | 'hr' }

export function useAccounts(params: { q?: string; status?: string; page?: number }) {
  return useQuery({ queryKey: ['users', params], queryFn: () => api<Paginated<CurrentUser>>(`/admin/users${toQuery(params)}`) })
}

export function useSaveAccount(id?: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: UserInput) => (id ? put<{ data: CurrentUser }>(`/admin/users/${id}`, input) : post<{ data: CurrentUser }>('/admin/users', input)),
    onSuccess: () => client.invalidateQueries({ queryKey: ['users'] }),
  })
}

export function useAccountAction() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: ({ id, action }: { id: string; action: 'deactivate' | 'activate' | 'resend-invitation' }) =>
      post<{ message?: string }>(`/admin/users/${id}/${action}`),
    onSuccess: () => client.invalidateQueries({ queryKey: ['users'] }),
  })
}
