import type { ReactNode } from 'react'
import { apiErrorMessage } from '../lib/api'
import type { PageMeta } from '../lib/types'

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

export function Badge({ value, children }: { value: string; children?: ReactNode }) {
  const cls = STATUS_STYLES[value] ?? 'bg-slate-100 text-slate-700 ring-slate-300'
  const label = value === 'F' ? 'Frozen' : value === 'C' ? 'Chill' : value === 'N' ? 'Normal' : value.replaceAll('_', ' ')
  return (
    <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${cls}`}>
      {children ?? label}
    </span>
  )
}

export function PageHeader({ title, subtitle, actions }: { title: string; subtitle?: string; actions?: ReactNode }) {
  return (
    <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 className="text-2xl font-bold text-slate-900">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
    </div>
  )
}

export function Card({ children, className = '' }: { children: ReactNode; className?: string }) {
  return <div className={`rounded-xl border border-slate-200 bg-white shadow-sm ${className}`}>{children}</div>
}

export function StatCard({ label, value, sub }: { label: string; value: ReactNode; sub?: string }) {
  return (
    <Card className="p-4">
      <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-1 text-2xl font-bold text-slate-900">{value}</p>
      {sub && <p className="mt-1 text-xs text-slate-500">{sub}</p>}
    </Card>
  )
}

export function ErrorBox({ error }: { error: unknown }) {
  if (!error) return null
  return (
    <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
      {apiErrorMessage(error)}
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
  return <p className="py-8 text-center text-sm text-slate-500">{label}</p>
}

export function Empty({ text = 'No records found.' }: { text?: string }) {
  return <p className="py-8 text-center text-sm text-slate-400">{text}</p>
}

export function Pagination({ meta, onPage }: { meta?: PageMeta; onPage: (page: number) => void }) {
  if (!meta || meta.last_page <= 1) return null
  return (
    <div className="flex items-center justify-between px-4 py-3 text-sm text-slate-600">
      <span>Page {meta.current_page} of {meta.last_page} · {meta.total} record(s)</span>
      <div className="flex gap-2">
        <button
          className="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40"
          disabled={meta.current_page <= 1}
          onClick={() => onPage(meta.current_page - 1)}
        >Prev</button>
        <button
          className="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onPage(meta.current_page + 1)}
        >Next</button>
      </div>
    </div>
  )
}

export const inputCls = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500'
export const btnPrimary = 'rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 disabled:opacity-50'
export const btnSecondary = 'rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50'
export const btnDanger = 'rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50'
export const labelCls = 'mb-1 block text-xs font-medium text-slate-600'
export const thCls = 'px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500'
export const tdCls = 'px-3 py-2 text-sm text-slate-800'
