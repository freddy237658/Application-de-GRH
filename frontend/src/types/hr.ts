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
  badge_validity_days: number | null
  open_session_alert_hours: number
  break_on_departure_policy: 'require_close' | 'auto_close'
  sound_enabled: boolean
}

export const WEEKDAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'] as const
