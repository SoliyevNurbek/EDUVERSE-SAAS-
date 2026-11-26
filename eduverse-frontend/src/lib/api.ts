import type { ApiEnvelope } from './types'

const BASE_URL = (import.meta.env.VITE_API_URL as string | undefined) ?? '/api/v1'
const TOKEN_KEY = 'eduverse.token'

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }

  /** Birinchi maydon xatosi yoki umumiy xabar. */
  get firstMessage(): string {
    const first = Object.values(this.errors)[0]?.[0]
    return first ?? this.message
  }
}

export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY)
  } catch {
    return null
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token)
    else localStorage.removeItem(TOKEN_KEY)
  } catch {
    // brauzer xotirasi bloklangan bo'lishi mumkin
  }
}

type Method = 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE'

export async function api<T>(
  path: string,
  options: { method?: Method; body?: unknown; query?: Record<string, string | undefined> } = {},
): Promise<ApiEnvelope<T>> {
  const url = new URL(BASE_URL + path, window.location.origin)
  for (const [key, value] of Object.entries(options.query ?? {})) {
    if (value !== undefined && value !== '') url.searchParams.set(key, value)
  }

  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  if (options.body !== undefined) headers['Content-Type'] = 'application/json'

  let response: Response
  try {
    response = await fetch(url, {
      method: options.method ?? 'GET',
      headers,
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    })
  } catch {
    throw new ApiError(0, "Server bilan aloqa yo'q. Backend ishga tushirilganini tekshiring.")
  }

  const payload = await response.json().catch(() => ({}))

  if (!response.ok) {
    if (response.status === 401) setToken(null)
    throw new ApiError(
      response.status,
      payload.message ?? `Xatolik yuz berdi (${response.status}).`,
      payload.errors ?? {},
    )
  }

  return payload as ApiEnvelope<T>
}
