import { useQuery } from '@tanstack/react-query'
import { api, toQuery } from '../../services/api/client'
import type { Paginated } from '../../types/hr'

export type PresenceState = 'absent' | 'working' | 'on_break' | 'closed'
export type PresenceRow = {
  employee: { id: string; name: string; employee_number: string; department: string | null }
  state: PresenceState
  arrived_at: string | null
  left_at: string | null
  expected_start: string | null
  late_minutes: number
  early_leave_minutes: number
  net_minutes: number | null
  is_off_schedule: boolean
}
export type Presence = {
  date: string
  stats: { employees: number; present: number; on_break: number; departed: number; absent: number; late: number }
  data: PresenceRow[]
}
export type AttendanceEntry = {
  id: string
  type: 'arrival' | 'break_start' | 'break_end' | 'departure'
  type_label: string
  occurred_at: string
  selection_mode: 'auto' | 'manual'
  employee: { id: string; name: string; employee_number: string }
  device: string
  capture_status: 'captured' | 'pending_upload' | 'missing' | 'not_required'
  has_photo: boolean
  late_minutes: number | null
  early_leave_minutes: number | null
  gps: { lat: number; lng: number; accuracy_m: number | null } | null
}

/** Présence en direct, rafraîchie toutes les 30 secondes. */
export function usePresence() {
  return useQuery({ queryKey: ['attendance', 'presence'], queryFn: () => api<Presence>('/admin/attendance/presence'), refetchInterval: 30_000 })
}

export function useAttendanceLogs(params: { date: string; type?: string; page?: number }) {
  return useQuery({
    queryKey: ['attendance', 'logs', params],
    queryFn: () => api<Paginated<AttendanceEntry>>(`/admin/attendance/logs${toQuery(params)}`),
    refetchInterval: 30_000,
  })
}

export const photoUrl = (id: string) => `/api/v1/admin/attendance/logs/${id}/photo`
