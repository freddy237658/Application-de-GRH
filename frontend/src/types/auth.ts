export type CurrentUser = {
  id: string
  name: string
  email: string
  role: 'org_admin' | 'hr' | 'platform_operator'
  role_label: string
  status: 'invited' | 'active' | 'disabled'
  status_label: string
  email_verified: boolean
  invited_at: string | null
  last_login_at: string | null
  password_changed_at: string | null
}

export type AuthConfig = { self_registration: boolean }

export type CurrentOrganization = {
  id: string
  name: string
  slug: string
  timezone: string
  locale: string
  status: string
}

export type Session = { user: CurrentUser; organization: CurrentOrganization | null }
