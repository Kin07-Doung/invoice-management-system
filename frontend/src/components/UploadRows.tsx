import { useState, type ReactNode } from 'react'
import { batchSummary, detailFields, excelCells, friendlyDate, friendlyMoney, productLines, rowStatusInfo, ROW_STATUS_INFO, withName, type UploadRow } from '../lib/uploadRows'
import { Badge, Empty, stickyHeadCls } from './ui'
import { Icon, type IconName } from './Icon'

interface BatchCounts { status?: string; total_rows?: number; ok_rows?: number; error_rows?: number; duplicate_rows?: number; hold_rows?: number; invoices_created?: number; progress_pct?: number }

const TONE_STYLES: Record<string, { box: string; icon: string; name: IconName }> = {
  info: { box: 'border-cyan-200 bg-cyan-50', icon: 'bg-cyan-600', name: 'clock' },
  success: { box: 'border-leaf-200 bg-leaf-50', icon: 'bg-leaf-600', name: 'check' },
  warning: { box: 'border-amber-200 bg-amber-50', icon: 'bg-amber-500', name: 'alert' },
  danger: { box: 'border-red-200 bg-red-50', icon: 'bg-red-600', name: 'xCircle' },
  muted: { box: 'border-slate-200 bg-slate-50', icon: 'bg-slate-400', name: 'close' },
}

/** Big plain-language headline: where this upload stands and what to do next. */
export function UploadStatusBanner({ batch, children }: { batch: BatchCounts & { status: string }; children?: ReactNode }) {
  const { tone, title, text } = batchSummary(batch)
  const style = TONE_STYLES[tone]
  return (
    <div className={`rounded-xl border px-4 py-4 ${style.box}`}>
      <div className="flex flex-wrap items-center gap-4">
        <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-white ${style.icon}`}>
          <Icon name={style.name} className="h-5 w-5" strokeWidth={2.5} />
        </span>
        <div className="min-w-0 flex-1">
          <p className="text-lg font-bold text-slate-900">{title}</p>
          {text && <p className="text-[15px] text-slate-700">{text}</p>}
        </div>
        {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
      </div>
      {batch.status === 'PARSING' && (
        <div className="mt-3 h-2 overflow-hidden rounded-full bg-white">
          <div className="h-full rounded-full bg-cyan-500 transition-all" style={{ width: `${batch.progress_pct ?? 0}%` }} />
        </div>
      )}
    </div>
  )
}

const KIND_TONES: Record<string, string> = {
  OK: 'text-leaf-700', ERROR: 'text-red-700', DUPLICATE: 'text-amber-700', HOLD: 'text-orange-700',
}

const rowKinds = (batch: BatchCounts): Array<[string, number]> =>
  ([['OK', batch.ok_rows], ['ERROR', batch.error_rows], ['DUPLICATE', batch.duplicate_rows], ['HOLD', batch.hold_rows]] as Array<[string, number | undefined]>)
    .map(([status, n]): [string, number] => [status, Number(n ?? 0)])
    .filter(([, n]) => n > 0)

/** True when the file has rows in more than one state, so the status column and filter are worth showing. */
export const hasMixedRows = (batch: BatchCounts): boolean => rowKinds(batch).length > 1

/**
 * Tabs to show only one kind of row ("All 13 · Needs fixing 1 · Already in system 1").
 * Only kinds that exist are shown, and nothing at all when every row is the same.
 */
export function UploadRowTiles({ batch, value, onChange }: { batch: BatchCounts; value: string; onChange: (status: string) => void }) {
  const kinds = rowKinds(batch)
  if (kinds.length <= 1 && value === '') return null
  const tab = (status: string, label: string, n: number, tone = 'text-slate-500') => {
    const active = value === status
    return (
      <button key={status || 'all'} type="button" aria-pressed={active} onClick={() => onChange(status)}
        className={`inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${active ? 'bg-white text-slate-900 shadow-xs ring-1 ring-slate-200' : 'text-slate-600 hover:text-slate-900'}`}>
        {label}<span className={`tabular-nums font-semibold ${active ? tone : 'text-slate-400'}`}>{n}</span>
      </button>
    )
  }
  return (
    <div className="inline-flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1" role="group" aria-label="Show rows">
      {tab('', 'All rows', Number(batch.total_rows ?? 0), 'text-slate-700')}
      {kinds.map(([status, n]) => tab(status, status === 'OK' && batch.status === 'CONFIRMED' ? 'Imported' : ROW_STATUS_INFO[status].label, n, KIND_TONES[status]))}
    </div>
  )
}

/** Uploaded Excel rows as a readable table: what will be imported, and what needs fixing. Click a row for all details. */
export function UploadRowList({ rows, showStatus = true }: { rows: UploadRow[]; showStatus?: boolean }) {
  if (rows.length === 0) return <Empty text="No rows to show." />
  return (
    <div className="overflow-x-auto rounded-xl border border-slate-200">
      {/* One kind of information per column; long names are cut with "…" (full text on hover). */}
      <table className="w-full whitespace-nowrap text-sm leading-5 text-slate-700">
        <thead className={stickyHeadCls}>
          <tr>
            <th className={head}><span className="sr-only">Details</span></th>
            <th className={head}>Row</th>
            {showStatus && <th className={head}>Status</th>}
            <th className={head}>Invoice</th>
            <th className={head}>Date</th>
            <th className={head}>Customer</th>
            <th className={head}>Product</th>
            <th className={head}>Qty</th>
            <th className={head}>Amount</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => <UploadRowLine key={row.id} row={row} showStatus={showStatus} />)}
        </tbody>
      </table>
    </div>
  )
}

const COLUMN_COUNT = 9
const head = 'h-10 whitespace-nowrap border-b border-slate-200 bg-slate-50 text-[13px] font-semibold text-slate-700 px-2 text-center align-middle first:pl-3 last:pr-3'
const cell = 'px-2 py-2.5 align-top first:pl-3 last:pr-3'

function UploadRowLine({ row, showStatus }: { row: UploadRow; showStatus: boolean }) {
  const columnCount = COLUMN_COUNT - (showStatus ? 0 : 1)
  const [open, setOpen] = useState(false)
  const info = rowStatusInfo(row.status, row.invoice_id)
  const m = row.mapped ?? {}
  const hasData = Object.keys(m).length > 0
  const lines = productLines(row)
  const errors = row.error_messages ?? []
  const isError = row.status === 'ERROR'
  const note = errors.length === 0 && row.status !== 'OK' ? info.help : ''

  return (
    <>
      <tr onClick={() => setOpen(!open)}
        className={`cursor-pointer border-t border-slate-200 ${isError ? 'bg-red-50/50 hover:bg-red-50' : 'hover:bg-slate-50'}`}>
        <td className={cell}>
          <button type="button" aria-expanded={open} aria-label={open ? 'Hide details' : 'Show all details'}
            onClick={(e) => { e.stopPropagation(); setOpen(!open) }} className="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700">
            <Icon name="chevronRight" className={`h-4 w-4 transition-transform ${open ? 'rotate-90' : ''}`} />
          </button>
        </td>
        <td className={`${cell} text-right tabular-nums text-slate-500`}>{row.row_number}</td>
        {showStatus && <td className={cell}><Badge value={info.badge}>{info.label}</Badge></td>}
        <td className={cell}>
          <div className="truncate font-medium tabular-nums text-slate-900" title={row.invoice_no ?? undefined}>{row.invoice_no ?? (m.invoice_no as string | undefined) ?? '—'}</div>
        </td>
        <td className={`${cell} truncate`}>{m.invoice_date ? friendlyDate(m.invoice_date) : <span className="text-slate-400">—</span>}</td>
        <td className={cell}>
          {row.lookup?.customer
            ? <div className="max-w-48 truncate text-slate-900" title={row.lookup.customer}>{row.lookup.customer}</div>
            : <div className="max-w-48 truncate text-slate-900">{withName(m.customer_code, null)}{row.lookup && m.customer_code ? <span className="text-red-700"> (not found)</span> : null}</div>}
        </td>
        <td className={cell}>
          {lines.length === 0 ? <span className="text-slate-400">—</span> : lines.map((line, i) => (
            <div key={i} className="max-w-56 truncate text-slate-800" title={line.product}>{line.name ?? line.code}</div>
          ))}
        </td>
        <td className={`${cell} truncate text-right tabular-nums`}>
          {lines.length === 0 ? <span className="text-slate-400">—</span> : lines.map((line, i) => <div key={i}>{line.qty}</div>)}
        </td>
        <td className={`${cell} truncate text-right font-medium tabular-nums text-slate-900`}>{friendlyMoney(m.amount)}</td>
      </tr>

      {(errors.length > 0 || note) && (
        <tr className={`no-grid ${isError ? 'bg-red-50/50' : ''}`}>
          <td />
          <td colSpan={columnCount - 1} className="whitespace-normal px-2 pb-2 pr-3 pt-0">
            {errors.length > 0 ? (
              <div className="rounded-md bg-red-100/70 px-2.5 py-1.5 text-red-800">
                <span className="font-medium">What needs fixing: </span>{errors.join(' · ')}
              </div>
            ) : <div className="text-xs text-slate-500">{note}</div>}
          </td>
        </tr>
      )}

      {open && (
        <tr className="no-grid bg-slate-50/70">
          <td />
          <td colSpan={columnCount - 1} className="whitespace-normal px-2 pb-3 pr-3 pt-1">
            <div className="rounded-lg border border-slate-200 bg-white px-4 py-3">
              <dl className="grid gap-x-8 gap-y-3 sm:grid-cols-2 xl:grid-cols-4">
                {(hasData ? detailFields(row) : excelCells(row)).filter((f) => f.value !== '—').map((f) => (
                  <div key={f.label} className="min-w-0">
                    <dt className="text-[11px] font-medium uppercase tracking-wide text-slate-400">{f.label}</dt>
                    <dd className="mt-0.5 wrap-break-word leading-snug text-slate-900">{f.value}</dd>
                    {f.code && <dd className="mt-1"><span className="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] tabular-nums text-slate-500">{f.code}</span></dd>}
                  </div>
                ))}
              </dl>
              {lines.length > 1 && (
                <div className="mt-3 border-t border-slate-100 pt-3">
                  <p className="text-[11px] font-medium uppercase tracking-wide text-slate-400">Products in this invoice</p>
                  <ul className="mt-1 space-y-0.5">
                    {lines.map((line, i) => (
                      <li key={i} className="flex gap-3 text-slate-900">
                        <span className="min-w-0 flex-1 truncate">{line.name ?? line.code}</span>
                        <span className="tabular-nums text-slate-600">{line.qty}</span>
                        {line.amount !== '—' && <span className="w-20 text-right tabular-nums">{line.amount}</span>}
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          </td>
        </tr>
      )}
    </>
  )
}
