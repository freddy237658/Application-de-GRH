import type { CurrentUser } from '../../types/auth'

export type OrganizationStatus = 'active' | 'suspended' | 'archived'

export type PlatformOrganization = {
  id: string
  name: string
  slug: string
  timezone: string
  city: string | null
  contact_phone: string | null
  status: OrganizationStatus
  status_label: string
  suspended_at: string | null
  suspension_reason: string | null
  created_at: string | null
  employees_count: number
  users_count: number
  devices_count: number
  admin: { name: string; email: string; status: CurrentUser['status'] } | null
}

export type OrganizationDetail = {
  data: PlatformOrganization
  users: CurrentUser[]
  stats: {
    employees_active: number
    departments: number
    badges_active: number
    devices_active: number
    devices_online: number
    last_login_at: string | null
  }
  activity: { action: string; actor: string; at: string }[]
}

export type PlatformDashboard = {
  organizations_active: number
  organizations_suspended: number
  employees_active: number
  devices_active: number
  devices_online: number
  pending_admin_invitations: number
}

export type OrganizationInput = {
  name: string
  slug?: string
  timezone: string
  city?: string
  contact_phone?: string
  admin_name?: string
  admin_email?: string
}
