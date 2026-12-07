import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, put, toQuery } from '../../services/api/client'
import type { Department, Paginated } from '../../types/hr'
import type { CurrentUser } from '../../types/auth'

export type DepartmentInput = { name: string; code: string; description?: string | null; responsible_id?: string | null }

export function useDepartments(params: { q?: string; status?: string; page?: number; per_page?: number } = {}) {
  return useQuery({
    queryKey: ['departments', params],
    queryFn: () => api<Paginated<Department>>(`/admin/departments${toQuery(params)}`),
  })
}

export function useUsers() {
  return useQuery({ queryKey: ['users'], queryFn: () => api<Paginated<CurrentUser>>('/admin/users') })
}

export function useSaveDepartment(id?: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: DepartmentInput) =>
      id ? put<{ data: Department }>(`/admin/departments/${id}`, input) : post<{ data: Department }>('/admin/departments', input),
    onSuccess: () => client.invalidateQueries({ queryKey: ['departments'] }),
  })
}

export function useToggleDepartment() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (d: Department) => post(`/admin/departments/${d.id}/${d.status === 'active' ? 'deactivate' : 'activate'}`),
    onSuccess: () => client.invalidateQueries({ queryKey: ['departments'] }),
  })
}
