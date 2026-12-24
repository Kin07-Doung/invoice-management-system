import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { BrandTile } from '../components/Brand'
import { Icon, type IconName } from '../components/Icon'
import { useAuth } from '../context/AuthContext'
import { fetchList } from '../lib/api'
import { setLanguage } from '../lib/i18n'
import { installColumnResize } from '../lib/columnResize'
import { isDropdownGroup, loadOpenGroups, saveOpenGroups, toggleGroup, withGroupOpen } from '../lib/navGroups'

interface NavItem { to: string; labelKey: string; permission: string; icon: IconName }
interface NavGroup { labelKey: string; icon: IconName; items: NavItem[] }

const NAV_GROUPS: NavGroup[] = [
  {
    labelKey: 'nav.group.overview',
    icon: 'dashboard',
    items: [
      { to: '/app/dashboard', labelKey: 'nav.dashboard', permission: 'dashboard.view', icon: 'dashboard' },
      { to: '/app/board', labelKey: 'nav.board', permission: 'planning.manage|trips.view|invoices.view', icon: 'board' },
    ],
  },
  {
    labelKey: 'nav.group.orders',
    icon: 'invoice',
    items: [
      { to: '/app/uploads', labelKey: 'nav.uploads', permission: 'uploads.manage', icon: 'upload' },
      { to: '/app/invoices', labelKey: 'nav.invoices', permission: 'invoices.view', icon: 'invoice' },
    ],
  },
  {
    labelKey: 'nav.group.delivery',
    icon: 'truck',
    items: [
      { to: '/app/planning', labelKey: 'nav.planning', permission: 'planning.manage', icon: 'route' },
      { to: '/app/trips', labelKey: 'nav.trips', permission: 'trips.view|planning.manage', icon: 'truck' },
      { to: '/app/map', labelKey: 'nav.map', permission: 'trips.view|planning.manage', icon: 'map' },
      { to: '/app/exceptions', labelKey: 'nav.exceptions', permission: 'exceptions.manage|trips.view', icon: 'returns' },
    ],
  },
  {
    labelKey: 'nav.group.finance',
    icon: 'chart',
    items: [
      { to: '/app/handovers', labelKey: 'nav.handovers', permission: 'handover.manage', icon: 'wallet' },
      { to: '/app/reports', labelKey: 'nav.reports', permission: 'reports.view', icon: 'chart' },
      { to: '/app/alerts', labelKey: 'nav.alerts', permission: 'alerts.view', icon: 'bell' },
    ],
  },
  {
    labelKey: 'nav.group.admin',
    icon: 'settings',
    items: [
      { to: '/app/master', labelKey: 'nav.master', permission: 'master.view|customers.manage', icon: 'database' },
      { to: '/app/settings', labelKey: 'nav.settings', permission: 'settings.manage', icon: 'settings' },
      { to: '/app/users', labelKey: 'nav.users', permission: 'users.manage', icon: 'users' },
    ],
  },
]

export default function OfficeLayout() {
  // Every table in the office app: drag a header's right edge to resize the column.
  useEffect(() => installColumnResize(document), [])
  const { user, logout, can } = useAuth()
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const location = useLocation()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [today] = useState(() => new Date().toLocaleDateString(i18n.language === 'kh' ? 'km-KH' : 'en-GB', {
    weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Phnom_Penh',
  }))

  const alertsQuery = useQuery({
    queryKey: ['alerts-open-count'],
    queryFn: () => fetchList('/api/v1/alerts', { unresolved: 1, per_page: 1 }),
    enabled: can('alerts.view'),
    refetchInterval: 60_000,
  })
  const openAlerts = alertsQuery.data?.meta?.total ?? 0

  const groups = NAV_GROUPS
    .map((g) => ({ ...g, items: g.items.filter((item) => can(item.permission)) }))
    .filter((g) => g.items.length > 0)
  const current = groups.flatMap((g) => g.items.map((item) => ({ ...item, group: g.labelKey })))
    .find((item) => location.pathname.startsWith(item.to))

  // Sidebar sections with more than one page are dropdowns. First visit: only the current page's
  // section is open; after that the user's choice is remembered. Going to a page opens its section.
  const [openGroups, setOpenGroups] = useState<Set<string>>(() => withGroupOpen(loadOpenGroups() ?? new Set(), current?.group))
  const [seenGroup, setSeenGroup] = useState(current?.group)
  if (current?.group !== seenGroup) {
    setSeenGroup(current?.group)
    setOpenGroups((prev) => withGroupOpen(prev, current?.group))
  }
  const onToggleGroup = (key: string) => {
    setOpenGroups((prev) => {
      const next = toggleGroup(prev, key)
      saveOpenGroups(next)
      return next
    })
  }

  const onLogout = async () => {
    await logout()
    navigate('/login')
  }

  /** A page link directly in the menu (section with one page). */
  const topLinkCls = ({ isActive }: { isActive: boolean }) =>
    `flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition-colors ${isActive
      ? 'bg-white/10 text-white'
      : 'text-brand-100/85 hover:bg-white/5 hover:text-white'}`

  /** A page inside an open section; the active one is marked on the guide line. */
  const subLinkCls = ({ isActive }: { isActive: boolean }) =>
    `relative flex items-center gap-2.5 rounded-md px-2.5 py-2 text-sm transition-colors ${isActive
      ? 'bg-white/10 font-medium text-white before:absolute before:inset-y-1.5 before:-left-[13px] before:w-0.5 before:rounded-full before:bg-leaf-400'
      : 'text-brand-100/75 hover:bg-white/5 hover:text-white'}`

  const initials = (user?.name ?? '?').split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  const sidebar = (
    <div className="flex h-full flex-col bg-linear-to-b from-brand-900 via-brand-900 to-brand-950 text-white">
      <div className="flex items-center gap-3 px-5 py-5">
        <BrandTile />
        <div className="min-w-0">
          <p className="text-[15px] font-semibold leading-tight tracking-tight">{t('app.title')}</p>
          <p className="text-xs leading-snug text-brand-200/90">{t('app.subtitle')}</p>
        </div>
        <button className="ml-auto rounded-lg p-1.5 text-brand-100 hover:bg-white/10 md:hidden" onClick={() => setMobileOpen(false)} aria-label="Close menu">
          <Icon name="close" />
        </button>
      </div>

      <nav className="scroll-slim flex-1 space-y-1 overflow-y-auto px-3 pb-4 pt-2" aria-label="Main menu">
        {groups.map((group) => {
          const alertBadge = (item: NavItem) => item.to === '/app/alerts' && openAlerts > 0 && (
            <span className="ml-auto rounded-full bg-red-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white">{openAlerts}</span>
          )

          // One page only: a plain top-level link, no dropdown.
          if (!isDropdownGroup(group.items.length)) {
            const item = group.items[0]
            return (
              <NavLink key={group.labelKey} to={item.to} className={topLinkCls} onClick={() => setMobileOpen(false)}>
                <Icon name={item.icon} className="h-5 w-5 shrink-0" />
                <span className="truncate">{t(item.labelKey)}</span>
                {alertBadge(item)}
              </NavLink>
            )
          }

          const isOpen = openGroups.has(group.labelKey)
          const hasCurrent = current?.group === group.labelKey
          const hiddenAlerts = !isOpen && openAlerts > 0 && group.items.some((item) => item.to === '/app/alerts')
          const panelId = `nav-${group.labelKey.replaceAll('.', '-')}`
          return (
            <div key={group.labelKey}>
              <button
                type="button"
                onClick={() => onToggleGroup(group.labelKey)}
                aria-expanded={isOpen}
                aria-controls={panelId}
                className={`flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold transition-colors ${hasCurrent
                  ? 'text-white'
                  : 'text-brand-100/85 hover:bg-white/5 hover:text-white'} ${hasCurrent && !isOpen ? 'bg-white/10' : ''}`}
              >
                <Icon name={group.icon} className={`h-5 w-5 shrink-0 ${hasCurrent ? 'text-leaf-400' : 'opacity-80'}`} />
                <span className="truncate">{t(group.labelKey)}</span>
                {hiddenAlerts && (
                  <span className="rounded-full bg-red-500 px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white">{openAlerts}</span>
                )}
                <Icon name="chevronDown" className={`ml-auto h-4 w-4 shrink-0 opacity-60 transition-transform duration-200 ${isOpen ? 'rotate-180' : ''}`} />
              </button>
              <div id={panelId} className={`grid transition-[grid-template-rows] duration-200 ease-out ${isOpen ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'}`}>
                <div className="overflow-hidden" inert={!isOpen}>
                  <div className="mb-1 ml-5.5 mt-0.5 space-y-0.5 border-l border-white/10 pl-3">
                    {group.items.map((item) => (
                      <NavLink key={item.to} to={item.to} className={subLinkCls} onClick={() => setMobileOpen(false)}>
                        <Icon name={item.icon} className="h-4 w-4 shrink-0 opacity-80" />
                        <span className="min-w-0 leading-snug">{t(item.labelKey)}</span>
                        {alertBadge(item)}
                      </NavLink>
                    ))}
                  </div>
                </div>
              </div>
            </div>
          )
        })}
      </nav>

      <div className="border-t border-white/10 px-5 py-4 text-[11px] text-brand-300/70">
        Camko Brothers Co., Ltd
      </div>
    </div>
  )

  return (
    <div className="min-h-screen md:flex">
      {/* Desktop sidebar */}
      <aside className="hidden md:sticky md:top-0 md:block md:h-screen md:w-64 md:shrink-0">{sidebar}</aside>

      {/* Mobile drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-40 md:hidden">
          <button className="absolute inset-0 bg-slate-900/50" onClick={() => setMobileOpen(false)} aria-label="Close menu" />
          <aside className="relative h-full w-72 max-w-[85vw] shadow-xl">{sidebar}</aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur md:px-8">
          <button className="rounded-lg p-2 text-slate-600 hover:bg-slate-100 md:hidden" onClick={() => setMobileOpen(true)} aria-label="Open menu">
            <Icon name="menu" />
          </button>

          <div className="min-w-0 flex-1">
            {current && (
              <div className="flex items-center gap-2 text-sm">
                <span className="hidden text-slate-400 sm:inline">{t(current.group)}</span>
                <Icon name="chevronRight" className="hidden h-4 w-4 text-slate-300 sm:inline" />
                <span className="truncate font-medium text-slate-800">{t(current.labelKey)}</span>
              </div>
            )}
          </div>

          <span className="hidden items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-600 lg:inline-flex">
            <Icon name="calendar" className="h-4 w-4 text-slate-400" />{today}
          </span>

          <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs font-medium">
            {[['en', 'EN'], ['kh', 'ខ្មែរ']].map(([lang, label]) => (
              <button
                key={lang}
                onClick={() => setLanguage(lang)}
                className={`rounded-md px-2.5 py-1 transition ${i18n.language === lang ? 'bg-white text-brand-700 shadow-xs ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-800'}`}
              >{label}</button>
            ))}
          </div>

          {can('alerts.view') && (
            <Link to="/app/alerts" className="relative rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-800" aria-label={t('nav.alerts')}>
              <Icon name="bell" />
              {openAlerts > 0 && (
                <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold text-white ring-2 ring-white">
                  {openAlerts > 99 ? '99+' : openAlerts}
                </span>
              )}
            </Link>
          )}

          <details className="group relative">
            <summary className="flex cursor-pointer list-none items-center gap-2.5 rounded-lg py-1 pl-1 pr-2 hover:bg-slate-100 [&::-webkit-details-marker]:hidden">
              <span className="flex h-8 w-8 items-center justify-center rounded-full bg-linear-to-br from-brand-500 to-brand-700 text-xs font-semibold text-white">{initials}</span>
              <span className="hidden text-left leading-tight sm:block">
                <span className="block max-w-36 truncate text-sm font-medium text-slate-800">{user?.name}</span>
                <span className="block max-w-36 truncate text-xs capitalize text-slate-500">{user?.roles.join(', ')}</span>
              </span>
              <Icon name="chevronDown" className="hidden h-4 w-4 text-slate-400 transition group-open:rotate-180 sm:block" />
            </summary>
            <div className="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
              <div className="border-b border-slate-100 px-4 py-3">
                <p className="truncate text-sm font-medium text-slate-800">{user?.name}</p>
                <p className="truncate text-xs text-slate-500">{user?.email || user?.phone}</p>
              </div>
              <button onClick={onLogout} className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-slate-700 hover:bg-slate-50">
                <Icon name="logout" className="h-4 w-4 text-slate-400" />{t('common.logout')}
              </button>
            </div>
          </details>
        </header>

        <main className="mx-auto w-full max-w-350 flex-1 px-4 py-6 md:px-8 md:py-8">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
