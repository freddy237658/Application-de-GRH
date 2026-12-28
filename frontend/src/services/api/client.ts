// Client HTTP vers l'API Laravel (/api/v1).
// Session Sanctum : cookie HttpOnly + jeton CSRF lu dans le cookie XSRF-TOKEN.

export class ApiError extends Error {
  status: number
  code: string | undefined
  errors: Record<string, string[]>

  constructor(status: number, code: string | undefined, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.code = code
    this.errors = errors
  }
}

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.split('=')[1]) : null
}

let csrfReady: Promise<void> | null = null

/** Obtient le cookie CSRF une fois par chargement de page. */
export function ensureCsrfCookie(): Promise<void> {
  csrfReady ??= fetch('/sanctum/csrf-cookie', { credentials: 'include' }).then(() => undefined)
  return csrfReady
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase()
  if (method !== 'GET') await ensureCsrfCookie()

  const xsrf = readCookie('XSRF-TOKEN')
  const response = await fetch(`/api/v1${path}`, {
    ...init,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
      ...init.headers,
    },
  })

  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    if (response.status === 419) csrfReady = null
    throw new ApiError(response.status, body.code, body.message ?? 'Erreur inattendue', body.errors ?? {})
  }
  return body as T
}

export const post = <T>(path: string, data?: unknown) => api<T>(path, { method: 'POST', body: JSON.stringify(data ?? {}) })

export const put = <T>(path: string, data?: unknown) => api<T>(path, { method: 'PUT', body: JSON.stringify(data ?? {}) })

/** Transforme les erreurs de validation Laravel en messages par champ (premier message). */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError)) return {}
  return Object.fromEntries(Object.entries(error.errors).map(([key, messages]) => [key, messages[0]]))
}

export function toQuery(params: Record<string, string | number | undefined | null>): string {
  const entries = Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')
  return entries.length ? '?' + new URLSearchParams(entries.map(([k, v]) => [k, String(v)])).toString() : ''
}

/** POST qui renvoie un fichier (PDF…) : déclenche le téléchargement dans le navigateur. */
export async function download(path: string, data: unknown, fallbackName: string): Promise<void> {
  await ensureCsrfCookie()
  const xsrf = readCookie('XSRF-TOKEN')
  const response = await fetch(`/api/v1${path}`, {
    method: 'POST',
    credentials: 'include',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}) },
    body: JSON.stringify(data),
  })
  if (!response.ok) {
    const body = await response.json().catch(() => ({}))
    throw new ApiError(response.status, body.code, body.message ?? 'Téléchargement impossible', body.errors ?? {})
  }
  const name = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? fallbackName
  const url = URL.createObjectURL(await response.blob())
  const link = document.createElement('a')
  link.href = url
  link.download = name
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 30_000)
}
