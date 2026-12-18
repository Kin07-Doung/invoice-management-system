import { useId, useLayoutEffect, useRef, type ReactNode } from 'react'
import { apiErrorMessage } from '../lib/api'
import type { PageMeta } from '../lib/types'
import { Icon, type IconName } from './Icon'

export function money(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—'
  return `$${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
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
  PENDING: 'bg-slate-100 text-slate-700 ring-slate-300',
  UPLOADED: 'bg-slate-100 text-slate-700 ring-slate-300',
  SCHEDULED: 'bg-blue-100 text-blue-800 ring-blue-300',
  UNASSIGNED: 'bg-orange-100 text-orange-800 ring-orange-300',
  ASSIGNED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  PICKED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  LOADED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  OUT_FOR_DELIVERY: 'bg-cyan-100 text-cyan-800 ring-cyan-300',
  ON_TRIP: 'bg-cyan-100 text-cyan-800 ring-cyan-300',
  ON_ROAD: 'bg-cyan-100 text-cyan-800 ring-cyan-300',
  DELIVERED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  PARTIAL: 'bg-amber-100 text-amber-800 ring-amber-300',
  FAILED: 'bg-red-100 text-red-800 ring-red-300',
  DONE: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  ARRIVED: 'bg-cyan-100 text-cyan-800 ring-cyan-300',
  PLANNED: 'bg-blue-100 text-blue-800 ring-blue-300',
  APPROVED: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  LOADING: 'bg-indigo-100 text-indigo-800 ring-indigo-300',
  COMPLETED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  CLOSED: 'bg-slate-200 text-slate-800 ring-slate-400',
  CANCELLED: 'bg-red-50 text-red-700 ring-red-300',
  RESCHEDULED: 'bg-amber-50 text-amber-800 ring-amber-300',
  INVOICE_RETURNED: 'bg-teal-100 text-teal-800 ring-teal-300',
  PAID: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  VALIDATED: 'bg-blue-100 text-blue-800 ring-blue-300',
  CONFIRMED: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
  PARSING: 'bg-cyan-100 text-cyan-800 ring-cyan-300',
  ERROR: 'bg-red-100 text-red-800 ring-red-300',
  DUPLICATE: 'bg-amber-100 text-amber-800 ring-amber-300',
  HOLD: 'bg-orange-100 text-orange-800 ring-orange-300',
  OK: 'bg-leaf-100 text-leaf-800 ring-leaf-300',
}

/** Dot colour per badge tone (taken from the badge's text colour family). */
const DOT_STYLES: Record<string, string> = {
  sky: 'bg-sky-500', violet: 'bg-violet-500', slate: 'bg-slate-400', blue: 'bg-blue-500', orange: 'bg-orange-500',
  indigo: 'bg-indigo-500', cyan: 'bg-cyan-500', leaf: 'bg-leaf-500', amber: 'bg-amber-500', red: 'bg-red-500', teal: 'bg-teal-500',
}

export function Badge({ value, children }: { value: string; children?: ReactNode }) {
  const cls = STATUS_STYLES[value] ?? 'bg-slate-100 text-slate-700 ring-slate-300'
  const tone = /text-(\w+)-/.exec(cls)?.[1] ?? 'slate'
  const label = value === 'F' ? 'Frozen' : value === 'C' ? 'Chill' : value === 'N' ? 'Normal' : value.replaceAll('_', ' ')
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
  const titleId = useId()

  useLayoutEffect(() => {
    const dialog = ref.current
    const previousOverflow = document.body.style.overflow
    dialog?.showModal()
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
        <div className="min-h-0 overflow-y-auto p-5">{children}</div>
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

export function Pagination({ meta, onPage }: { meta?: PageMeta; onPage: (page: number) => void }) {
  if (!meta || meta.last_page <= 1) return null
  const pageBtn = 'inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:pointer-events-none disabled:opacity-40'
  return (
    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3 text-sm text-slate-500">
      <span>Page <span className="font-medium text-slate-700">{meta.current_page}</span> of {meta.last_page} · {meta.total} record(s)</span>
      <div className="flex gap-2">
        <button className={pageBtn} disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
          <Icon name="chevronLeft" className="h-4 w-4" />Prev
        </button>
        <button className={pageBtn} disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
          Next<Icon name="chevronRight" className="h-4 w-4" />
        </button>
      </div>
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
export const thCls = 'border-b border-slate-200 bg-slate-50/80 px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500'
export const tdCls = 'px-4 py-3 text-sm text-slate-700'
