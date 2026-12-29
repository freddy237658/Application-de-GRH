import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, toQuery } from '../../services/api/client'
import type { Paginated } from '../../types/hr'

export type PresenceState = 'absent' | 'working' | 'on_break' | 'closed'
export type PresenceRow = {
  session: string | null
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
  was_offline?: boolean
  identification?: 'qr' | 'pin' | 'nfc'
  zone?: { status: 'inside' | 'outside' | 'imprecise' | 'no_position'; distance_m: number | null } | null
  received_at?: string
  processing_status?: 'accepted' | 'duplicate' | 'conflict' | 'rejected'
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

// ——— Suivi RH (L4) ———

export type EmployeeRef = { id: string; name: string; employee_number: string; department?: string | null }
export type JustificationStatus = 'pending' | 'justified' | 'rejected'
export type Justification = {
  id: string; kind: 'late' | 'early_leave' | 'other'; kind_label: string; reason: string; channel: string; channel_label: string
  status: JustificationStatus; status_label: string; recorded_by: string; created_at: string
  review: { by: string | null; at: string; note: string | null } | null
  event: { id: string; type: string; type_label: string; occurred_at: string }
  employee: EmployeeRef
  session: { id: string; service_date: string; late_minutes: number; early_leave_minutes: number | null } | null
}
export type Anomaly = {
  id: string; type: string; type_label: string; severity: 'low' | 'medium' | 'high'; status: 'open' | 'in_progress' | 'resolved' | 'ignored'; status_label: string
  details: Record<string, unknown> | null; created_at: string; employee: EmployeeRef | null; session: { id: string; service_date: string } | null; device: string | null
  resolution: { by: string | null; at: string; note: string | null } | null
  event?: { id: string; type: string; type_label: string; occurred_at: string; received_at: string; was_offline: boolean; processing_status: string } | null
}
export type SessionSummary = {
  id: string; service_date: string; state: 'working' | 'on_break' | 'closed'; state_label: string
  expected_start: string | null; expected_end: string | null; opened_at: string | null; closed_at: string | null
  late_minutes: number; early_leave_minutes: number; break_minutes: number | null; net_minutes: number | null; is_complete: boolean; is_off_schedule: boolean
}
export type TimelineEvent = {
  type: 'arrival' | 'break_start' | 'break_end' | 'departure'; type_label: string; time: string; source: 'kiosk' | 'adjustment'
  event: string | null; device_time: string | null; received_at: string | null; capture_status: string | null; has_photo: boolean; was_offline?: boolean; identification?: string | null; zone?: { status: string; distance_m: number | null } | null
  original_time: string | null; adjustment: { id: string; reason: string; author: string; at: string } | null
}
export type SessionDetail = SessionSummary & { employee: EmployeeRef; timeline: TimelineEvent[]; anomalies: Anomaly[]; justifications: Justification[] }
export type PunctualityRow = {
  session: string; service_date: string; employee: EmployeeRef; expected: string | null; actual: string | null; minutes: number; over_tolerance_minutes: number | null
  event: string | null; justification: { id: string; status: JustificationStatus; status_label: string; reason: string } | null
}
export type Dashboard = {
  date: string; generated_at: string; employees_active: number; present: number; on_break: number; departed: number; late: number; early_leaves: number
  anomalies_open: number; justifications_pending: number
  devices: { id: string; name: string; online: boolean; last_seen_at: string | null; queue_size: number | null }[]
  recent: { id: string; type: string; type_label: string; occurred_at: string; employee: string }[]
}
export type Adjustment = {
  id: string; service_date: string; event_type: string; event_label: string; kind: 'correction' | 'addition'; original_time: string | null; corrected_time: string
  reason: string; author: string; created_at: string; employee: EmployeeRef; session: string
}

const list = <T,>(path: string) => api<Paginated<T>>(path)

export function useDashboard() {
  return useQuery({ queryKey: ['attendance', 'dashboard'], queryFn: () => api<Dashboard>('/admin/dashboard'), refetchInterval: 60_000 })
}
export function usePunctuality(params: { kind: 'late' | 'early'; from: string; to: string }) {
  return useQuery({ queryKey: ['attendance', 'punctuality', params], queryFn: () => api<{ data: PunctualityRow[]; summary: { count: number; minutes: number; employees: number; unjustified: number } }>(`/admin/attendance/punctuality${toQuery(params)}`) })
}
export function useSessionDetail(id: string | null) {
  return useQuery({ queryKey: ['attendance', 'session', id], queryFn: () => api<{ data: SessionDetail }>(`/admin/attendance/sessions/${id}`), enabled: !!id })
}
export function useEmployeeAttendance(id: string, month: string) {
  return useQuery({
    queryKey: ['attendance', 'employee', id, month],
    queryFn: () => api<{ month: string; summary: { days: number; late_days: number; late_minutes: number; early_days: number; net_minutes: number; incomplete_days: number }; data: (SessionSummary & { open_anomalies: number })[] }>(`/admin/employees/${id}/attendance${toQuery({ month })}`),
  })
}
export function useAnomalies(params: { status?: string; type?: string; page?: number }) {
  return useQuery({ queryKey: ['attendance', 'anomalies', params], queryFn: () => api<Paginated<Anomaly> & { counts: { open: number; in_progress: number } }>(`/admin/anomalies${toQuery(params)}`) })
}
export function useJustifications(params: { status?: string; page?: number }) {
  return useQuery({ queryKey: ['attendance', 'justifications', params], queryFn: () => api<Paginated<Justification> & { pending: number }>(`/admin/justifications${toQuery(params)}`) })
}
export function useAdjustments(page: number) {
  return useQuery({ queryKey: ['attendance', 'adjustments', page], queryFn: () => list<Adjustment>(`/admin/attendance-adjustments${toQuery({ page })}`) })
}

function useAttendanceMutation<I, O>(fn: (input: I) => Promise<O>) {
  const client = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => client.invalidateQueries({ queryKey: ['attendance'] }) })
}
export const useUpdateAnomaly = () => useAttendanceMutation((i: { id: string; status: Anomaly['status']; note?: string }) =>
  api<{ data: Anomaly }>(`/admin/anomalies/${i.id}`, { method: 'PATCH', body: JSON.stringify({ status: i.status, note: i.note }) }))
export const useCreateJustification = () => useAttendanceMutation((i: { event: string; kind: Justification['kind']; reason: string; channel: string }) =>
  post<{ data: Justification }>(`/admin/attendance/logs/${i.event}/justifications`, { kind: i.kind, reason: i.reason, channel: i.channel }))
export const useReviewJustification = () => useAttendanceMutation((i: { id: string; decision: 'justified' | 'rejected'; note?: string }) =>
  post<{ data: Justification }>(`/admin/justifications/${i.id}/review`, { decision: i.decision, note: i.note }))
export const useCreateAdjustment = () => useAttendanceMutation((i: { employee: string; event_type: TimelineEvent['type']; corrected_time: string; reason: string; service_date?: string; source_event?: string | null }) =>
  post<{ data: { id: string; session: string } }>('/admin/attendance-adjustments', i))

export type SyncBatch = {
  id: string; device: string | null; received_at: string; updated_at: string; events: number; accepted: number; duplicates: number; conflicts: number; rejected: number
  status: 'processing' | 'processed' | 'partial' | 'failed'; status_label: string; errors: Record<string, number> | null
}
export type SyncDevice = { id: string; name: string; status: string; last_seen_at: string | null; online: boolean; queue_size: number | null; clock_skew_seconds: number | null; last_sync_at: string | null; offline_events_7d: number }

export function useSyncBatches(page: number) {
  return useQuery({ queryKey: ['attendance', 'sync', page], queryFn: () => api<Paginated<SyncBatch> & { devices: SyncDevice[] }>(`/admin/sync-batches${toQuery({ page })}`), refetchInterval: 60_000 })
}
export const useAcceptConflict = () => useAttendanceMutation((i: { id: string; note: string }) =>
  post<{ data: Anomaly }>(`/admin/anomalies/${i.id}/accept-event`, { note: i.note }))
