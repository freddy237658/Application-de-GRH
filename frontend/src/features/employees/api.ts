import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, put, toQuery } from '../../services/api/client'
import type { Employee, Paginated } from '../../types/hr'

export type EmployeeInput = {
  employee_number: string
  first_name: string
  last_name: string
  department_id: string | null
  email: string | null
  phone: string | null
  job_title: string | null
  hire_date: string | null
}

export type EmployeeFilters = { q?: string; status?: string; department?: string; page?: number; sort?: string }

export function useEmployees(params: EmployeeFilters) {
  return useQuery({
    queryKey: ['employees', params],
    queryFn: () => api<Paginated<Employee>>(`/admin/employees${toQuery(params)}`),
    placeholderData: (previous) => previous,
  })
}

export function useEmployee(id: string | undefined) {
  return useQuery({
    queryKey: ['employee', id],
    queryFn: () => api<{ data: Employee }>(`/admin/employees/${id}`).then((r) => r.data),
    enabled: !!id,
  })
}

export function useSaveEmployee(id?: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: EmployeeInput) =>
      (id ? put<{ data: Employee }>(`/admin/employees/${id}`, input) : post<{ data: Employee }>('/admin/employees', input)).then((r) => r.data),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['employees'] })
      client.invalidateQueries({ queryKey: ['employee'] })
    },
  })
}

export function useToggleEmployee() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (e: Employee) => post(`/admin/employees/${e.id}/${e.status === 'active' ? 'deactivate' : 'activate'}`),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['employees'] })
      client.invalidateQueries({ queryKey: ['employee'] })
    },
  })
}
