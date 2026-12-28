import { useId, useLayoutEffect, useRef, type ReactNode } from 'react'
import { apiErrorMessage } from '../lib/api'
import { statusLabel } from '../lib/jobGroups'
import type { PageMeta } from '../lib/types'
import { Icon, type IconName } from './Icon'

export function money(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—'
  return `$${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

/** "2026-12-29" → "29 Dec 2026": one date style everywhere. */
export function fmtDate(value: string | null | undefined): string {
  if (!value) return '—'
  const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value)
  return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

/** A moment in time, e.g. "28 Dec 2026, 11:02". */
export function fmtDateTime(value: string | null | undefined): string {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  return `${fmtDate(value)}, ${d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}`
}

export function num(value: number | string | null | undefined, digits = 3): string {
  if (value === null || value === undefined || value === '') return '—'
  const n = Number(value)
  return Number.isInteger(n) ? String(n) : n.toFixed(digits).replace(/0+$/, '').replace(/\.$/, '')
}

const STATUS_STYLES: Record<string, string> = {
  F: 'bg-sky-100 text-sky-800 ring-sky-300',
  C: 'bg-violet-100 text-violet-800 ring-violet-300',
  N: 'bg-slate-100 text-slate-700 ring-slate-300',
  FREEZER: 'bg-sky-100 text-sky-800 ring-sky-300',
  CHILL: 'bg-violet-100 text-violet-800 ring-violet-300',
  NORMAL: 'bg-slate-100 text-slate-700 ring-slate-300',
  // One colour per stage, so a list can be read at a glance:
  // grey = waiting · blue = on a truck / planned · indigo = at the warehouse · yellow = on the road
  // green = done · orange = needs a look · red = failed or cancelled.
  PENDING: 'bg-slate-100 text-slate-700 ring-slate-300',
  UPLOADED: 'bg-slate-100 text-slate-700 ring-slate-300',
  SCHEDULED: 'bg-slate-100 text-slate-700 ring-slate-300',
  ASSIGNED: 'bg-blue-100 text-blue-800 ring-blue-300',
  PLANNED: 'bg-blue-100 text-blue-800 ring-blue-300',
  VALIDATED: 'bg-blue-100 text-blue-800 ring-blue-300',
  APPROVED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  LOADING: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  PICKED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  LOADED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  OUT_FOR_DELIVERY: 'bg-amber-100 text-amber-900 ring-amber-300',
  ON_TRIP: 'bg-amber-100 text-amber-900 ring-amber-300',
  ON_ROAD: 'bg-amber-100 text-amber-900 ring-amber-300',
  ARRIVED: 'bg-amber-100 text-amber-900 ring-amber-300',
  PARSING: 'bg-amber-100 text-amber-900 ring-amber-300',
  DELIVERED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  COMPLETED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  DONE: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  CONFIRMED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  OK: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  PAID: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  IDLE: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  INVOICE_RETURNED: 'bg-teal-100 text-teal-800 ring-teal-300',
  UNASSIGNED: 'bg-orange-100 text-orange-800 ring-orange-300',
  PARTIAL: 'bg-orange-100 text-orange-800 ring-orange-300',
  HOLD: 'bg-orange-100 text-orange-800 ring-orange-300',
  DUPLICATE: 'bg-orange-100 text-orange-800 ring-orange-300',
  RESCHEDULED: 'bg-orange-100 text-orange-800 ring-orange-300',
  FAILED: 'bg-red-100 text-red-800 ring-red-300',
  ERROR: 'bg-red-100 text-red-800 ring-red-300',
  CANCELLED: 'bg-red-50 text-red-700 ring-red-300',
  CLOSED: 'bg-slate-200 text-slate-800 ring-slate-400',
  INACTIVE: 'bg-slate-200 text-slate-600 ring-slate-300',
}

/** Dot colour per badge tone (taken from the badge's text colour family). */
const DOT_STYLES: Record<string, string> = {
  sky: 'bg-sky-500', violet: 'bg-violet-500', slate: 'bg-slate-400', blue: 'bg-blue-500', orange: 'bg-orange-500',
  indigo: 'bg-indigo-500', cyan: 'bg-cyan-500', leaf: 'bg-leaf-500', amber: 'bg-amber-500', red: 'bg-red-500', teal: 'bg-teal-500',
}

/** Truck / driver types. NORMAL is stored in the database but shown as "Dry". */
export const TRUCK_TYPE_LABELS: Record<string, string> = { NORMAL: 'Dry', FREEZER: 'Frozen', CHILL: 'Chill' }
/** In the order the fleet is listed: Dry, Frozen, Chill. */
export const TRUCK_TYPE_OPTIONS = [
  { value: 'NORMAL', label: 'Dry' },
  { value: 'FREEZER', label: 'Frozen' },
  { value: 'CHILL', label: 'Chill' },
]

/** Delivery type codes on jobs and trips: F = Frozen, C = Chill, N = Dry. */
export const DELIVERY_TYPE_LABELS: Record<string, string> = { F: 'Frozen', C: 'Chill', N: 'Dry' }

export function Badge({ value, children }: { value: string; children?: ReactNode }) {
  const cls = STATUS_STYLES[value] ?? 'bg-slate-100 text-slate-700 ring-slate-300'
  const tone = /text-(\w+)-/.exec(cls)?.[1] ?? 'slate'
  const label = DELIVERY_TYPE_LABELS[value] ?? TRUCK_TYPE_LABELS[value] ?? statusLabel(value)
  return (
    <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${cls}`}>
      <span className={`h-1.5 w-1.5 shrink-0 rounded-full ${DOT_STYLES[tone] ?? 'bg-slate-400'}`} />
      {children ?? label}
    </span>
  )
}

export function PageHeader({ title, subtitle, actions }: { title: string; subtitle?: string; actions?: ReactNode }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
      <div className="min-w-0">
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
        {subtitle && <p className="mt-1 max-w-3xl text-sm text-slate-500">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <div className={`rounded-xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04)] ${className}`}>{children}</div>
}

/** Card title row with optional subtitle and right-side actions. */
export function CardHeader({ title, subtitle, actions }: { title: ReactNode; subtitle?: ReactNode; actions?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
      <div className="min-w-0">
        <h2 className="text-base font-semibold text-slate-900">{title}</h2>
        {subtitle && <p className="mt-0.5 text-xs text-slate-500">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}

/**
 * Pop-up window over the current page. Mount it to open, unmount it (from onClose) to close.
 * Set closeOnBackdrop={false} when it holds a form, so a stray click does not lose typed data.
 */
export function Modal({ title, subtitle, actions, onClose, closeOnBackdrop = true, children }: {
  title: ReactNode; subtitle?: ReactNode; actions?: ReactNode; onClose: () => void; closeOnBackdrop?: boolean; children: ReactNode
}) {
  const ref = useRef<HTMLDialogElement>(null)
  const bodyRef = useRef<HTMLDivElement>(null)
  const titleId = useId()

  useLayoutEffect(() => {
    const dialog = ref.current
    const previousOverflow = document.body.style.overflow
    dialog?.showModal()
    // Start focus on the content, not the close button, so no focus ring shows when the window opens.
    bodyRef.current?.focus()
    document.body.style.overflow = 'hidden'
    return () => {
      dialog?.close()
      document.body.style.overflow = previousOverflow
    }
  }, [])

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(e) => { if (e.target === e.currentTarget) { e.preventDefault(); onClose() } }}
      onMouseDown={(e) => { if (closeOnBackdrop && e.target === e.currentTarget) onClose() }}
      className="mx-auto mt-4 w-[calc(100%-2rem)] max-w-5xl overflow-hidden rounded-xl bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/50 sm:mt-10"
    >
      <div className="flex max-h-[calc(100dvh-2rem)] flex-col sm:max-h-[calc(100dvh-5rem)]">
        <div className="flex items-start gap-3 border-b border-slate-100 px-5 py-4">
          <div className="flex min-w-0 flex-1 flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h2 id={titleId} className="text-lg font-semibold">{title}</h2>
              {subtitle && <div className="text-sm text-slate-500">{subtitle}</div>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
          </div>
          <button type="button" className="shrink-0 rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800" onClick={onClose} aria-label="Close">
            <Icon name="close" />
          </button>
        </div>
        <div ref={bodyRef} tabIndex={-1} className="min-h-0 overflow-y-auto p-5 outline-none">{children}</div>
      </div>
    </dialog>
  )
}

export type Tone = 'brand' | 'leaf' | 'amber' | 'red' | 'sky' | 'violet' | 'slate'

const TONE_TILE: Record<Tone, string> = {
  brand: 'bg-brand-50 text-brand-600 ring-brand-100',
  leaf: 'bg-leaf-50 text-leaf-600 ring-leaf-100',
  amber: 'bg-amber-50 text-amber-600 ring-amber-100',
  red: 'bg-red-50 text-red-600 ring-red-100',
  sky: 'bg-sky-50 text-sky-600 ring-sky-100',
  violet: 'bg-violet-50 text-violet-600 ring-violet-100',
  slate: 'bg-slate-100 text-slate-600 ring-slate-200',
}

export function StatCard({ label, value, sub, icon, tone = 'brand' }: { label: string; value: ReactNode; sub?: string; icon?: IconName; tone?: Tone }) {
  return (
    <Card className="p-5">
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm font-medium text-slate-500">{label}</p>
        {icon && (
          <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ring-1 ring-inset ${TONE_TILE[tone]}`}>
            <Icon name={icon} className="h-4.5 w-4.5" />
          </span>
        )}
      </div>
      <p className="mt-2 text-3xl font-semibold tracking-tight text-slate-900 tabular-nums">{value}</p>
      {sub && <p className="mt-1 text-xs text-slate-500">{sub}</p>}
    </Card>
  )
}

/** Underlined tab bar for switching between sections of a page. */
export function Tabs({ tabs, value, onChange }: { tabs: { key: string; label: ReactNode }[]; value: string; onChange: (key: string) => void }) {
  return (
    <div className="mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-slate-200" role="tablist">
      {tabs.map((tab) => {
        const active = tab.key === value
        return (
          <button
            key={tab.key}
            role="tab"
            aria-selected={active}
            onClick={() => onChange(tab.key)}
            className={`-mb-px whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition-colors ${active
              ? 'border-brand-600 text-brand-700'
              : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800'}`}
          >{tab.label}</button>
        )
      })}
    </div>
  )
}

export function ErrorBox({ error }: { error: unknown }) {
  if (!error) return null
  return (
    <div className="mb-4 flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
      <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0 text-red-600" />
      <span>{apiErrorMessage(error)}</span>
    </div>
  )
}

export function todayLocal(): string {
  const d = new Date()
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

export function Loading({ label = 'Loading…' }: { label?: string }) {
  return (
    <div className="flex items-center justify-center gap-3 py-10 text-sm text-slate-500" role="status">
      <span className="h-4 w-4 animate-spin rounded-full border-2 border-slate-200 border-t-brand-600" />
      {label}
    </div>
  )
}

export function Empty({ text = 'No records found.' }: { text?: string }) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 py-10 text-center">
      <span className="flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
        <Icon name="inbox" className="h-5 w-5" />
      </span>
      <p className="max-w-sm text-sm text-slate-500">{text}</p>
    </div>
  )
}

/** Page numbers to show around the current page, with null for a "…" gap: 1 … 4 5 [6] 7 8 … 20 */
export function pageWindow(current: number, last: number): (number | null)[] {
  if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1)
  const start = Math.max(2, Math.min(current - 1, last - 4))
  const end = Math.min(last - 1, Math.max(current + 1, 5))
  const pages: (number | null)[] = [1]
  if (start > 2) pages.push(null)
  for (let p = start; p <= end; p++) pages.push(p)
  if (end < last - 1) pages.push(null)
  pages.push(last)
  return pages
}

/**
 * Footer for a server-paginated table: "Showing 26–50 of 340", rows-per-page (when onPerPage
 * is given), and First / Prev / page numbers / Next / Last.
 */
export function Pagination({ meta, onPage, perPage, onPerPage, pageSizes = [10, 25, 50, 100] }: {
  meta?: PageMeta
  onPage: (page: number) => void
  perPage?: number
  onPerPage?: (size: number) => void
  pageSizes?: readonly number[]
}) {
  if (!meta || meta.total === 0) return null
  if (meta.last_page <= 1 && !onPerPage) return null
  const pageBtn = 'inline-flex h-8 min-w-8 items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:pointer-events-none disabled:opacity-40'
  const current = meta.current_page
  const from = meta.from ?? (meta.per_page ? (current - 1) * meta.per_page + 1 : null)
  const to = meta.to ?? (meta.per_page ? Math.min(current * meta.per_page, meta.total) : null)
  const first = current <= 1
  const last = current >= meta.last_page
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm text-slate-500">
      <div className="flex flex-wrap items-center gap-4">
        <span>
          {from !== null && to !== null
            ? <>Showing <span className="font-medium text-slate-700">{from}–{to}</span> of <span className="font-medium text-slate-700">{meta.total.toLocaleString()}</span></>
            : <>Page <span className="font-medium text-slate-700">{current}</span> of {meta.last_page} · {meta.total.toLocaleString()} record(s)</>}
        </span>
        {onPerPage && (
          <label className="flex items-center gap-2">
            Rows per page
            <select
              className="h-8 rounded-md border border-slate-300 bg-white px-2 text-sm text-slate-700 hover:border-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/15"
              value={perPage ?? meta.per_page}
              onChange={(e) => onPerPage(Number(e.target.value))}
            >
              {pageSizes.map((size) => <option key={size} value={size}>{size}</option>)}
            </select>
          </label>
        )}
      </div>
      {meta.last_page > 1 && (
        <nav className="flex flex-wrap items-center gap-1" aria-label="Pagination">
          <button className={pageBtn} disabled={first} onClick={() => onPage(1)} aria-label="First page" title="First page">
            <Icon name="chevronsLeft" className="h-4 w-4" />
          </button>
          <button className={pageBtn} disabled={first} onClick={() => onPage(current - 1)}>
            <Icon name="chevronLeft" className="h-4 w-4" />Prev
          </button>
          <span className="hidden items-center gap-1 sm:flex">
            {pageWindow(current, meta.last_page).map((p, i) => p === null
              ? <span key={`gap-${i}`} className="px-1 text-slate-400">…</span>
              : (
                <button
                  key={p}
                  className={p === current ? `${pageBtn} border-brand-600 bg-brand-600 text-white hover:bg-brand-600` : pageBtn}
                  aria-current={p === current ? 'page' : undefined}
                  aria-label={`Page ${p}`}
                  onClick={() => p !== current && onPage(p)}
                >
                  {p}
                </button>
              ))}
          </span>
          <button className={pageBtn} disabled={last} onClick={() => onPage(current + 1)}>
            Next<Icon name="chevronRight" className="h-4 w-4" />
          </button>
          <button className={pageBtn} disabled={last} onClick={() => onPage(meta.last_page)} aria-label="Last page" title="Last page">
            <Icon name="chevronsRight" className="h-4 w-4" />
          </button>
        </nav>
      )}
    </div>
  )
}

const btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none disabled:opacity-50'

export const inputCls = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-xs transition placeholder:text-slate-400 hover:border-slate-400 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/15 disabled:bg-slate-50 disabled:text-slate-500 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100'
export const btnPrimary = `${btnBase} bg-brand-600 text-white shadow-xs hover:bg-brand-700 focus-visible:outline-brand-600`
export const btnSecondary = `${btnBase} border border-slate-300 bg-white text-slate-700 shadow-xs hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-brand-600`
export const btnDanger = `${btnBase} border border-red-200 bg-white text-red-700 shadow-xs hover:border-red-300 hover:bg-red-50 focus-visible:outline-red-600`
export const btnDangerSolid = `${btnBase} bg-red-600 text-white shadow-xs hover:bg-red-700 focus-visible:outline-red-600`
export const btnSuccess = `${btnBase} bg-leaf-600 text-white shadow-xs hover:bg-leaf-700 focus-visible:outline-leaf-600`
export const labelCls = 'mb-1.5 block text-xs font-medium text-slate-700'
/* ── Tables ─────────────────────────────────────────────────────────────
 * One look for every data table: quiet header, even row height, numbers
 * right-aligned in tabular figures, a muted second line, compact row actions.
 */
/** Column name: bold and dark, a little smaller than the values. */
export const thCls = 'h-10 whitespace-nowrap border-b border-slate-300 bg-slate-50 text-[13px] font-semibold text-slate-700 px-2 py-2 first:pl-4 last:pr-4 text-center align-middle'
/** Table value: one piece of information per cell, on one line. */
export const tdCls = 'px-2 py-2 first:pl-4 last:pr-4 text-xs leading-5 text-slate-700 align-middle whitespace-nowrap'
/** Header (centered like every column name) / cell for amounts, quantities and counts: digits right-aligned so they line up. */
export const thNumCls = thCls
export const tdNumCls = `${tdCls} whitespace-nowrap text-right tabular-nums`
/** Header / cell for the row-action column (Edit, Delete, …): right-aligned, never wraps. */
export const thActCls = `${thCls} w-px text-right`
export const tdActCls = `${tdCls} w-px whitespace-nowrap text-right`
/** Row: thin divider; add rowClickCls when the whole row opens something. */
export const rowCls = 'border-t border-slate-200'
export const rowClickCls = `${rowCls} cursor-pointer hover:bg-brand-50/60`
export const rowSelectedCls = 'bg-brand-50 hover:bg-brand-50'
/** Muted second line under a cell's main value (date, code, address…). */
export const subCls = 'mt-0.5 text-xs leading-4 text-slate-500'
/** Primary value in a cell (invoice no, trip no, name). */
export const strongCls = 'font-medium text-slate-900'

/**
 * Scroll area for a long table: scrolls both ways inside the card and keeps the
 * header row visible. Put `className={stickyHeadCls}` on the table's <thead>.
 */
export const tableScrollCls = 'table-scroll max-h-[70vh] overflow-auto'
/** Sticky header row; the inset shadow stands in for the bottom border, which does not stick. */
export const stickyHeadCls = 'sticky top-0 z-10 shadow-[inset_0_-1px_0_var(--color-slate-200)]'

/**
 * Header cell that sorts the table when clicked (ascending → descending → default order).
 * Screen readers hear the current order through aria-sort.
 */
export function SortHeader({ label, sortKey, sort, onSort, numeric = false }: {
  label: ReactNode
  sortKey: string
  sort: { key: string; dir: 'asc' | 'desc' } | null
  onSort: (key: string) => void
  numeric?: boolean
}) {
  const active = sort?.key === sortKey ? sort.dir : null
  return (
    <th className={numeric ? thNumCls : thCls} aria-sort={active === 'asc' ? 'ascending' : active === 'desc' ? 'descending' : 'none'}>
      <button
        type="button"
        onClick={() => onSort(sortKey)}
        className={`group -mx-1 inline-flex items-center gap-1 rounded px-1 font-semibold hover:text-slate-950 focus-visible:outline-2 focus-visible:outline-brand-600 ${numeric ? 'flex-row-reverse' : ''} ${active ? 'text-slate-900' : ''}`}
        title={active === 'asc' ? 'Sorted ascending – click for descending' : active === 'desc' ? 'Sorted descending – click to clear' : 'Click to sort'}
      >
        {label}
        <Icon
          name={active === 'asc' ? 'chevronUp' : active === 'desc' ? 'chevronDown' : 'chevronsUpDown'}
          className={`h-3.5 w-3.5 shrink-0 ${active ? 'text-brand-600' : 'text-slate-300 group-hover:text-slate-500'}`}
          strokeWidth={2.5}
        />
      </button>
    </th>
  )
}

const btnRowBase = 'inline-flex h-8 items-center justify-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none disabled:opacity-50'
/** Small buttons for actions inside a table row. */
export const btnRow = `${btnRowBase} border border-slate-300 bg-white text-slate-700 hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-brand-600`
export const btnRowPrimary = `${btnRowBase} bg-brand-600 text-white hover:bg-brand-700 focus-visible:outline-brand-600`
export const btnRowDanger = `${btnRowBase} border border-transparent text-red-600 hover:border-red-200 hover:bg-red-50 focus-visible:outline-red-600`
/** Compact input for editing inside a table row. */
export const inputRowCls = 'h-8 rounded-md border border-slate-300 bg-white px-2.5 text-sm text-slate-900 placeholder:text-slate-400 hover:border-slate-400 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/15'

/** Thin fill bar for "used of capacity" in a table cell: green, amber from 85 %, red when over. */
export function LoadMeter({ used, capacity, label }: { used: number | string | null | undefined; capacity: number | string | null | undefined; label?: string }) {
  const u = Number(used ?? 0)
  const c = Number(capacity ?? 0)
  const pct = c > 0 ? Math.round((u / c) * 100) : null
  const bar = pct === null ? 'bg-slate-300' : pct > 100 ? 'bg-red-500' : pct >= 85 ? 'bg-amber-500' : 'bg-leaf-500'
  return (
    <div className="ml-auto w-36" title={pct === null ? undefined : `${pct}% of capacity`}>
      <div className="flex items-baseline justify-end gap-1.5">
        {label && <span className="text-slate-700">{label}</span>}
        {pct !== null && <span className={`text-xs ${pct > 100 ? 'font-medium text-red-700' : 'text-slate-500'}`}>{pct}%</span>}
      </div>
      <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-100">
        <div className={`h-full rounded-full ${bar}`} style={{ width: `${Math.min(pct ?? 0, 100)}%` }} />
      </div>
    </div>
  )
}

/** Card section title above a table (same height and padding everywhere). */
export function TableTitle({ children, actions }: { children: ReactNode; actions?: ReactNode }) {
  return (
    <div className="flex min-h-14 flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
      <h2 className="text-base font-semibold text-slate-900">{children}</h2>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}
