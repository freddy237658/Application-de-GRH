export type Status = 'active' | 'inactive'

export type Paginated<T> = {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export type Department = {
  id: string
  name: string
  code: string
  description: string | null
  responsible?: { id: string; name: string } | null
  employees_count?: number
  status: Status
}

export type ScheduleAssignment = {
  schedule: { id: string; name: string }
  effective_from: string
  effective_to: string | null
}

export type Employee = {
  id: string
  employee_number: string
  first_name: string
  last_name: string
  full_name: string
  department?: { id: string; name: string; code: string } | null
  email: string | null
  phone: string | null
  job_title: string | null
  hire_date: string | null
  status: Status
  deactivated_at: string | null
  pin?: { set: boolean; set_at: string | null; locked_until: string | null }
  schedule_assignments?: ScheduleAssignment[]
}

export type ScheduleBreak = { start_time: string; end_time: string; is_paid?: boolean }

export type ScheduleDay = {
  weekday: number
  start_time: string
  end_time: string
  late_tolerance_minutes: number | null
  early_leave_tolerance_minutes: number | null
  breaks: ScheduleBreak[]
}

export type WorkSchedule = {
  id: string
  name: string
  description: string | null
  crosses_midnight: boolean
  status: Status
  days: ScheduleDay[]
}

export type Settings = {
  name: string
  timezone: string
  late_tolerance_minutes: number
  early_leave_tolerance_minutes: number
  early_leave_enabled: boolean
  photo_required: boolean
  photo_missing_policy: 'keep_with_anomaly' | 'block'
  photo_retention_days: number
  gps_enabled: boolean
  pin_fallback_enabled?: boolean
  geofence_policy?: 'off' | 'warn' | 'block'
  express_mode?: 'off' | 'peak' | 'always'
  express_windows?: string[]
  badge_validity_days: number | null
  open_session_alert_hours: number
  break_on_departure_policy: 'require_close' | 'auto_close'
  sound_enabled: boolean
}

export const WEEKDAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'] as const

export type BadgeStatus = 'active' | 'expired' | 'revoked' | 'replaced'

export type Badge = {
  id: string
  badge_number: string
  status: BadgeStatus
  status_label: string
  issued_at: string
  expires_at: string | null
  revoked_at: string | null
  revocation_reason: string | null
  printed_at: string | null
  print_count: number
}

export type BadgeRow = {
  employee: { id: string; full_name: string; employee_number: string; job_title: string | null; status: string; department: string | null }
  badge: Badge | null
}

export type BadgeList = Paginated<BadgeRow> & { stats: { active: number; expired: number; without_badge: number } }

export type Device = {
  id: string
  name: string
  location_label: string | null
  status: 'pending' | 'active' | 'revoked'
  status_label: string
  online: boolean
  app_version: string | null
  last_seen_at: string | null
  last_known_queue_size: number | null
  last_clock_skew_seconds: number | null
  paired_at: string | null
  revoked_at: string | null
  created_at: string | null
  zone?: { latitude: number; longitude: number; radius_m: number } | null
  last_position?: {
    latitude: number; longitude: number; accuracy_m: number | null; at: string | null
    zone_status: { status: 'inside' | 'outside' | 'imprecise' | 'no_position'; distance: number | null } | null
  } | null
}
