import { useState, type ReactNode } from 'react'
import { batchSummary, detailFields, excelCells, friendlyDate, friendlyMoney, productLines, rowStatusInfo, ROW_STATUS_INFO, withName, type UploadRow } from '../lib/uploadRows'
import { Badge, Empty, stickyHeadCls, tableScrollCls } from './ui'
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

const TILE_TONES: Record<string, { num: string; active: string }> = {
  OK: { num: 'text-leaf-700', active: 'ring-leaf-500 bg-leaf-50' },
  ERROR: { num: 'text-red-700', active: 'ring-red-500 bg-red-50' },
  DUPLICATE: { num: 'text-amber-700', active: 'ring-amber-500 bg-amber-50' },
  HOLD: { num: 'text-orange-700', active: 'ring-orange-500 bg-orange-50' },
}

/** Four count boxes (Ready / Needs fixing / Already in system / On hold). Clicking one shows only those rows. */
export function UploadRowTiles({ batch, value, onChange }: { batch: BatchCounts; value: string; onChange: (status: string) => void }) {
  const tiles: Array<[string, number | undefined]> = [['OK', batch.ok_rows], ['ERROR', batch.error_rows], ['DUPLICATE', batch.duplicate_rows], ['HOLD', batch.hold_rows]]
  return (
    <div className="grid grid-cols-2 gap-3 md:grid-cols-4" role="group" aria-label="Show rows">
      {tiles.map(([status, count]) => {
        const n = Number(count ?? 0)
        const active = value === status
        const tone = TILE_TONES[status]
        return (
          <button
            key={status} type="button" disabled={n === 0} aria-pressed={active}
            onClick={() => onChange(active ? '' : status)}
            className={`rounded-xl px-4 py-3 text-left ring-1 ring-inset transition ${active ? `${tone.active} ring-2` : 'bg-white ring-slate-200 hover:bg-slate-50'} disabled:cursor-default disabled:hover:bg-white`}
          >
            <p className={`text-3xl font-bold tabular-nums ${n === 0 ? 'text-slate-300' : tone.num}`}>{n}</p>
            <p className={`text-sm font-semibold ${n === 0 ? 'text-slate-400' : 'text-slate-800'}`}>{status === 'OK' && batch.status === 'CONFIRMED' ? 'Imported' : ROW_STATUS_INFO[status].label}</p>
          </button>
        )
      })}
    </div>
  )
}

/** Uploaded Excel rows as a readable table: what will be imported, and what needs fixing. Click a row for all details. */
export function UploadRowList({ rows }: { rows: UploadRow[] }) {
  if (rows.length === 0) return <Empty text="No rows to show." />
  return (
    <div className={`${tableScrollCls} overflow-x-auto rounded-xl border border-slate-200`}>
      {/* One kind of information per column; long names are cut with "…" (full text on hover). */}
      <table className="w-full whitespace-nowrap text-sm leading-5 text-slate-700">
        <thead className={stickyHeadCls}>
          <tr>
            <th className={head}><span className="sr-only">Details</span></th>
            <th className={`${head} text-right`}>Row</th>
            <th className={head}>Status</th>
            <th className={head}>Invoice</th>
            <th className={head}>Date</th>
            <th className={head}>Customer</th>
            <th className={head}>Product</th>
            <th className={`${head} text-right`}>Qty</th>
            <th className={`${head} text-right`}>Amount</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => <UploadRowLine key={row.id} row={row} />)}
        </tbody>
      </table>
    </div>
  )
}

const COLUMN_COUNT = 9
const head = 'h-10 whitespace-nowrap border-b border-slate-200 bg-slate-50 text-[13px] font-semibold text-slate-700 px-2 text-left align-middle first:pl-3 last:pr-3'
const cell = 'px-2 py-2.5 align-top first:pl-3 last:pr-3'

function UploadRowLine({ row }: { row: UploadRow }) {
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
        className={`cursor-pointer border-t border-slate-100 ${isError ? 'bg-red-50/50 hover:bg-red-50' : 'hover:bg-slate-50'}`}>
        <td className={cell}>
          <button type="button" aria-expanded={open} aria-label={open ? 'Hide details' : 'Show all details'}
            onClick={(e) => { e.stopPropagation(); setOpen(!open) }} className="rounded p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700">
            <Icon name="chevronRight" className={`h-4 w-4 transition-transform ${open ? 'rotate-90' : ''}`} />
          </button>
        </td>
        <td className={`${cell} text-right tabular-nums text-slate-500`}>{row.row_number}</td>
        <td className={cell}><Badge value={info.badge}>{info.label}</Badge></td>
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
        <tr className={isError ? 'bg-red-50/50' : ''}>
          <td />
          <td colSpan={COLUMN_COUNT - 1} className="whitespace-normal px-2 pb-2 pr-3 pt-0">
            {errors.length > 0 ? (
              <div className="rounded-md bg-red-100/70 px-2.5 py-1.5 text-red-800">
                <span className="font-medium">What needs fixing: </span>{errors.join(' · ')}
              </div>
            ) : <div className="text-xs text-slate-500">{note}</div>}
          </td>
        </tr>
      )}

      {open && (
        <tr className="bg-slate-50/70">
          <td />
          <td colSpan={COLUMN_COUNT - 1} className="whitespace-normal px-2 pb-3 pr-3 pt-1">
            <dl className="grid grid-cols-2 gap-x-6 gap-y-2 rounded-lg border border-slate-200 bg-white p-3 lg:grid-cols-4">
              {(hasData ? detailFields(row) : excelCells(row)).map((f) => (
                <div key={f.label} className="min-w-0">
                  <dt className="text-xs text-slate-500">{f.label}</dt>
                  <dd className={`break-words ${f.value === '—' ? 'text-slate-400' : 'text-slate-900'}`}>{f.value}</dd>
                </div>
              ))}
              {lines.length > 1 && lines.map((line, i) => (
                <div key={`line-${i}`} className="min-w-0">
                  <dt className="text-xs text-slate-500">Product line {i + 1}</dt>
                  <dd className="text-slate-900">{line.product} × {line.qty}{line.amount !== '—' ? ` · ${line.amount}` : ''}</dd>
                </div>
              ))}
            </dl>
          </td>
        </tr>
      )}
    </>
  )
}
