import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { BrandTile } from '../components/Brand'
import { useAuth } from '../context/AuthContext'
import { fetchList } from '../lib/api'
import { setLanguage } from '../lib/i18n'

interface NavItem { to: string; labelKey: string; permission: string }

const NAV: NavItem[] = [
  { to: '/app/dashboard', labelKey: 'nav.dashboard', permission: 'dashboard.view' },
  { to: '/app/uploads', labelKey: 'nav.uploads', permission: 'uploads.manage' },
  { to: '/app/invoices', labelKey: 'nav.invoices', permission: 'invoices.view' },
  { to: '/app/board', labelKey: 'nav.board', permission: 'planning.manage|trips.view|invoices.view' },
  { to: '/app/planning', labelKey: 'nav.planning', permission: 'planning.manage' },
  { to: '/app/trips', labelKey: 'nav.trips', permission: 'trips.view|planning.manage' },
  { to: '/app/exceptions', labelKey: 'nav.exceptions', permission: 'exceptions.manage|trips.view' },
  { to: '/app/handovers', labelKey: 'nav.handovers', permission: 'handover.manage' },
  { to: '/app/master', labelKey: 'nav.master', permission: 'master.view|customers.manage' },
  { to: '/app/alerts', labelKey: 'nav.alerts', permission: 'alerts.view' },
  { to: '/app/settings', labelKey: 'nav.settings', permission: 'settings.manage' },
  { to: '/app/users', labelKey: 'nav.users', permission: 'users.manage' },
  { to: '/app/reports', labelKey: 'nav.reports', permission: 'reports.view' },
]

export default function OfficeLayout() {
  const { user, logout, can } = useAuth()
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()

  const alertsQuery = useQuery({
    queryKey: ['alerts-open-count'],
    queryFn: () => fetchList('/api/v1/alerts', { unresolved: 1, per_page: 1 }),
    enabled: can('alerts.view'),
    refetchInterval: 60_000,
  })
  const openAlerts = alertsQuery.data?.meta?.total ?? 0

  const onLogout = async () => {
    await logout()
    navigate('/login')
  }

  const linkCls = ({ isActive }: { isActive: boolean }) =>
    `block shrink-0 whitespace-nowrap rounded-md border-l-4 px-3 py-2 text-sm font-medium transition-colors ${isActive
      ? 'border-leaf-500 bg-white/10 text-white'
      : 'border-transparent text-brand-100 hover:bg-white/5 hover:text-white'}`

  const langBtn = (lang: string) =>
    `rounded px-2 py-1 text-xs ${i18n.language === lang ? 'bg-leaf-600 text-white' : 'bg-white/10 text-brand-100 hover:bg-white/20'}`

  return (
    <div className="flex min-h-screen flex-col md:flex-row">
      <aside className="bg-gradient-to-b from-brand-900 to-brand-950 text-white md:sticky md:top-0 md:flex md:h-screen md:w-60 md:shrink-0 md:flex-col">
        <div className="flex items-center justify-between gap-3 px-4 py-4">
          <div className="flex items-center gap-3">
            <BrandTile />
            <div className="min-w-0">
              <p className="text-base font-bold leading-tight">{t('app.title')}</p>
              <p className="text-xs leading-snug text-brand-200">{t('app.subtitle')}</p>
            </div>
          </div>
          <div className="flex gap-1 md:hidden">
            <button className={langBtn('en')} onClick={() => setLanguage('en')}>EN</button>
            <button className={langBtn('kh')} onClick={() => setLanguage('kh')}>ខ្មែរ</button>
          </div>
        </div>
        <div className="mx-4 mb-3 hidden h-px bg-gradient-to-r from-leaf-500/70 to-transparent md:block" />
        <nav className="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-1 md:flex-col md:overflow-y-auto md:pb-3">
          {NAV.filter((item) => can(item.permission)).map((item) => (
            <NavLink key={item.to} to={item.to} className={linkCls}>
              {t(item.labelKey)}
              {item.to === '/app/alerts' && openAlerts > 0 && (
                <span className="ml-2 rounded-full bg-red-500 px-1.5 text-xs font-bold">{openAlerts}</span>
              )}
            </NavLink>
          ))}
        </nav>
        <div className="hidden border-t border-white/10 px-4 py-4 md:block">
          <div className="flex items-center gap-3">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-leaf-600 text-sm font-bold uppercase">
              {(user?.name ?? '?').slice(0, 1)}
            </span>
            <div className="min-w-0">
              <p className="truncate text-sm font-medium">{user?.name}</p>
              <p className="truncate text-xs capitalize text-brand-200">{user?.roles.join(', ')}</p>
            </div>
          </div>
          <div className="mt-3 flex gap-2">
            <button className={langBtn('en')} onClick={() => setLanguage('en')}>EN</button>
            <button className={langBtn('kh')} onClick={() => setLanguage('kh')}>ខ្មែរ</button>
          </div>
          <button onClick={onLogout} className="mt-3 w-full rounded-md bg-white/10 px-3 py-2 text-sm hover:bg-white/20">
            {t('common.logout')}
          </button>
        </div>
      </aside>
      <main className="mx-auto w-full max-w-7xl flex-1 p-4 md:p-6">
        <Outlet />
      </main>
    </div>
  )
}
