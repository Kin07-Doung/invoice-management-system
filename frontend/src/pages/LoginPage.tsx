import { useState, type FormEvent } from 'react'
import { Icon } from '../components/Icon'
import { useTranslation } from 'react-i18next'
import { Navigate, useNavigate } from 'react-router-dom'
import { BrandLogo } from '../components/Brand'
import { useAuth } from '../context/AuthContext'
import { apiErrorMessage } from '../lib/api'
import { btnPrimary, Card, inputCls, labelCls } from '../components/ui'

export default function LoginPage() {
  const { user, loading, sessionExpired, login } = useAuth()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [identifier, setIdentifier] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  if (!loading && user) return <Navigate to="/app/dashboard" replace />

  const onSubmit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      await login(identifier.trim(), password)
      navigate('/app/dashboard')
    } catch (err) {
      setError(apiErrorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-900 via-brand-800 to-brand-950 p-4">
      <Card className="relative w-full max-w-md overflow-hidden p-6 pt-8">
        <div className="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-brand-600 via-brand-600 to-leaf-500" />
        <div className="flex flex-col items-center text-center">
          <BrandLogo className="h-24 w-auto" />
          <h1 className="mt-5 text-xl font-bold text-brand-800">{t('app.title')}</h1>
          <p className="text-sm text-slate-500">{t('app.subtitle')}</p>
          <p className="mt-3 text-sm font-medium text-slate-700">{t('login.title')}</p>
        </div>
        {sessionExpired && (
          <p className="mt-5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800" role="status">{t('login.expired')}</p>
        )}
        <form className="mt-6 space-y-4" onSubmit={onSubmit}>
          <div>
            <label className={labelCls} htmlFor="identifier">{t('login.identifier')}</label>
            <input
              id="identifier"
              className={inputCls}
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              autoComplete="username"
              required
            />
          </div>
          <div>
            <label className={labelCls} htmlFor="password">{t('login.password')}</label>
            <input
              id="password"
              type="password"
              className={inputCls}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              autoComplete="current-password"
              required
            />
          </div>
          {error && (
            <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
              {error}
            </div>
          )}
          <button type="submit" className={`${btnPrimary} w-full`} disabled={busy || loading}>
            <Icon name="login" className="h-4 w-4 shrink-0" />{busy ? t('common.loading') : t('common.login')}
          </button>
        </form>
        {/* Never in the built app: it would show everyone a working login. */}
        {import.meta.env.DEV && <div className="mt-6 rounded-md bg-slate-50 p-3 text-xs leading-5 text-slate-600">
          <p className="font-semibold text-slate-700">Demo accounts (seeded locally, password: password)</p>
          <p>admin@ckb.local · dispatcher@ckb.local · warehouse@ckb.local</p>
          <p>accounting@ckb.local · sales@ckb.local · management@ckb.local</p>
        </div>}
      </Card>
    </div>
  )
}
