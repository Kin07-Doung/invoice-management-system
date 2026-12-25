import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { markActivity, onSessionExpired, watchIdle } from '../lib/idleSession'
import { api, ensureCsrf, setDriverToken } from '../lib/api'
import type { ApiUser } from '../lib/types'

interface AuthContextValue {
  user: ApiUser | null
  loading: boolean
  /** True after an automatic logout, so the login page can explain why. */
  sessionExpired: boolean
  login: (identifier: string, password: string) => Promise<void>
  logout: () => Promise<void>
  can: (permission: string | string[]) => boolean
  /** Reload the signed-in user (e.g. after changing their own profile photo). */
  refreshUser: () => Promise<void>
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<ApiUser | null>(null)
  const [loading, setLoading] = useState(true)
  const [sessionExpired, setSessionExpired] = useState(false)
  const queryClient = useQueryClient()

  useEffect(() => {
    let cancelled = false
    api.get('/api/v1/me')
      .then((res) => { if (!cancelled) setUser(res.data.data) })
      .catch(() => { if (!cancelled) setUser(null) })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [])

  const expire = useCallback(() => {
    setUser(null)
    setSessionExpired(true)
    queryClient.clear()
  }, [queryClient])

  useEffect(() => onSessionExpired(expire), [expire])

  // Drivers are excluded: they must be able to keep working without signal.
  const watched = user !== null && !(user.roles.length === 1 && user.roles[0] === 'driver')
  useEffect(() => {
    if (!watched) return
    return watchIdle(() => {
      void api.post('/api/v1/logout').catch(() => { /* the server has already ended the session */ })
      expire()
    })
  }, [watched, expire])

  const login = useCallback(async (identifier: string, password: string) => {
    await ensureCsrf()
    const res = await api.post('/api/v1/login', { identifier, password })
    markActivity()
    setSessionExpired(false)
    queryClient.clear()
    setUser(res.data.data)
  }, [queryClient])

  const logout = useCallback(async () => {
    try { await api.post('/api/v1/logout') } catch { /* already logged out */ }
    setDriverToken(null)
    setUser(null)
  }, [])

  const refreshUser = useCallback(async () => {
    const res = await api.get('/api/v1/me')
    setUser(res.data.data)
  }, [])

  const can = useCallback((permission: string | string[]) => {
    if (!user) return false
    if (user.roles.includes('admin')) return true
    const list = (Array.isArray(permission) ? permission : permission.split('|'))
      .map((p) => p.trim())
      .filter(Boolean)
    const owned = user.permissions ?? []
    return list.some((p) => owned.includes(p))
  }, [user])

  return <AuthContext.Provider value={{ user, loading, sessionExpired, login, logout, can, refreshUser }}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider')
  return ctx
}
