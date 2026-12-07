import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, put } from '../../services/api/client'
import type { ScheduleDay, WorkSchedule } from '../../types/hr'

export type ScheduleInput = { name: string; description: string | null; days: ScheduleDay[] }

export function useSchedules() {
  return useQuery({ queryKey: ['schedules'], queryFn: () => api<{ data: WorkSchedule[] }>('/admin/schedules').then((r) => r.data) })
}

export function useWeekly(date: string) {
  return useQuery({
    queryKey: ['schedules', 'weekly', date],
    queryFn: () => api<{ data: { id: string; name: string; employees: number }[] }>(`/admin/schedules/weekly?date=${date}`).then((r) => r.data),
  })
}

export function useSaveSchedule(id?: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: ScheduleInput) => (id ? put(`/admin/schedules/${id}`, input) : post('/admin/schedules', input)),
    onSuccess: () => client.invalidateQueries({ queryKey: ['schedules'] }),
  })
}

export function useAssignSchedule(id: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: { employee_ids?: string[]; department_id?: string; effective_from: string; effective_to?: string | null }) =>
      post<{ data: unknown[] }>(`/admin/schedules/${id}/assignments`, input),
    onSuccess: () => {
      client.invalidateQueries({ queryKey: ['schedules'] })
      client.invalidateQueries({ queryKey: ['employee'] })
    },
  })
}
