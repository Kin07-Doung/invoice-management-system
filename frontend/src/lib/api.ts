import axios, { type InternalAxiosRequestConfig } from 'axios'
import { idleSeconds, notifySessionExpired, setSessionTimeout } from './idleSession'

const DRIVER_TOKEN_KEY = 'idms_driver_token'

/** Axios instance: relative base URL (Vite dev proxy → Laravel :8000), cookie auth for office. */
export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '',
  withCredentials: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

const storedDriverToken = localStorage.getItem(DRIVER_TOKEN_KEY)
if (storedDriverToken) {
  api.defaults.headers.common.Authorization = `Bearer ${storedDriverToken}`
}

/** Absolute URL for an API path (for <img>/<a> links such as proof-of-delivery files). */
export function apiUrl(path: string): string {
  return `${import.meta.env.VITE_API_URL || ''}${path}`
}

export function setDriverToken(token: string | null): void {
  if (token) {
    localStorage.setItem(DRIVER_TOKEN_KEY, token)
    api.defaults.headers.common.Authorization = `Bearer ${token}`
  } else {
    localStorage.removeItem(DRIVER_TOKEN_KEY)
    delete api.defaults.headers.common.Authorization
  }
}

export function getDriverToken(): string | null {
  return localStorage.getItem(DRIVER_TOKEN_KEY)
}

/** Prime the XSRF cookie before cookie-based login (Sanctum SPA flow). */
export async function ensureCsrf(): Promise<void> {
  await api.get('/sanctum/csrf-cookie')
}

/** Tell the server how long the user has been idle, so background polling does not keep the login alive. */
api.interceptors.request.use((config) => {
  const idle = idleSeconds()
  if (idle !== null) config.headers.set('X-Idle-Seconds', String(idle))
  return config
})

api.interceptors.response.use(
  (response) => {
    const timeout = response.headers['x-session-timeout']
    if (timeout) setSessionTimeout(Number(timeout))
    return response
  },
  (error) => {
    if (axios.isAxiosError(error) && error.response?.status === 401
      && (error.response.data as { code?: string } | undefined)?.code === 'SESSION_EXPIRED') notifySessionExpired()
    return Promise.reject(error)
  },
)

/**
 * 419 = the XSRF cookie is missing or stale (new phone, expired session, a queued offline action
 * sent hours later). Refresh the cookie once and retry the same request instead of failing.
 */
api.interceptors.response.use(undefined, async (error) => {
  const config = error?.config as (InternalAxiosRequestConfig & { _csrfRetried?: boolean }) | undefined
  if (axios.isAxiosError(error) && error.response?.status === 419 && config && !config._csrfRetried) {
    config._csrfRetried = true
    await ensureCsrf()
    return api.request(config)
  }
  return Promise.reject(error)
})

export function apiErrorMessage(err: unknown): string {
  if (axios.isAxiosError(err)) {
    const data = err.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined
    if (data?.errors) {
      return Object.values(data.errors).flat().join(' ')
    }
    if (data?.message) return data.message
    if (err.response?.status === 401) return 'Session expired — please log in again.'
    if (err.response?.status === 403) return 'You do not have permission to do that.'
    return err.message
  }
  return err instanceof Error ? err.message : 'Unexpected error'
}

export interface ListResult<T> {
  items: T[]
  meta?: { current_page: number; last_page: number; total: number }
}

export async function fetchList<T = any>(url: string, params: Record<string, unknown> = {}): Promise<ListResult<T>> {
  const res = await api.get(url, { params })
  return { items: res.data.data ?? [], meta: res.data.meta }
}

export async function fetchOne<T = any>(url: string): Promise<T> {
  const res = await api.get(url)
  return res.data.data
}
