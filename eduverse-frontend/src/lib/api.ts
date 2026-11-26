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

/** API bazasiga nisbiy yo'lni to'liq manzilga aylantiradi (masalan, HLS playlist). */
export function apiUrl(path: string): string {
  return new URL(`${BASE_URL}/${path.replace(/^\//, '')}`, window.location.origin).toString()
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
  const isForm = options.body instanceof FormData
  // FormData uchun Content-Type ni brauzer o'zi (boundary bilan) qo'yadi.
  if (options.body !== undefined && !isForm) headers['Content-Type'] = 'application/json'

  let response: Response
  try {
    response = await fetch(url, {
      method: options.method ?? 'GET',
      headers,
      body: isForm ? (options.body as FormData) : options.body !== undefined ? JSON.stringify(options.body) : undefined,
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

/** Himoyalangan faylni (masalan, to'lov cheki) token bilan yuklab, yangi oynada ochadi. */
export async function openProtectedFile(path: string): Promise<void> {
  // Oynani darhol ochamiz — aks holda brauzer popup'ni bloklaydi.
  const win = window.open('', '_blank')
  const headers: Record<string, string> = { Accept: '*/*' }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`

  try {
    const response = await fetch(new URL(BASE_URL + path, window.location.origin), { headers })
    if (!response.ok) {
      const payload = await response.json().catch(() => ({}))
      throw new ApiError(response.status, payload.message ?? `Fayl ochilmadi (${response.status}).`)
    }
    const url = URL.createObjectURL(await response.blob())
    if (win) win.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (error) {
    win?.close()
    throw error instanceof ApiError ? error : new ApiError(0, "Server bilan aloqa yo'q.")
  }
}
