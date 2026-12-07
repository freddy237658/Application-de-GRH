export type CurrentUser = {
  id: string
  name: string
  email: string
  role: 'org_admin' | 'hr' | 'platform_operator'
  role_label: string
  status: string
  last_login_at: string | null
}

export type CurrentOrganization = {
  id: string
  name: string
  slug: string
  timezone: string
  locale: string
  status: string
}

export type Session = { user: CurrentUser; organization: CurrentOrganization | null }
