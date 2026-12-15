import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { api, ensureCsrf, setDriverToken } from '../lib/api'
import type { ApiUser } from '../lib/types'

interface AuthContextValue {
  user: ApiUser | null
  loading: boolean
  login: (identifier: string, password: string) => Promise<void>
  logout: () => Promise<void>
  can: (permission: string | string[]) => boolean
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<ApiUser | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let cancelled = false
    api.get('/api/v1/me')
      .then((res) => { if (!cancelled) setUser(res.data.data) })
      .catch(() => { if (!cancelled) setUser(null) })
      .finally(() => { if (!cancelled) setLoading(false) })
    return () => { cancelled = true }
  }, [])

  const login = useCallback(async (identifier: string, password: string) => {
    await ensureCsrf()
    const res = await api.post('/api/v1/login', { identifier, password })
    setUser(res.data.data)
  }, [])

  const logout = useCallback(async () => {
    try { await api.post('/api/v1/logout') } catch { /* already logged out */ }
    setDriverToken(null)
    setUser(null)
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

  return <AuthContext.Provider value={{ user, loading, login, logout, can }}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider')
  return ctx
}
