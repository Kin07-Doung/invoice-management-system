/** Turns an uploaded Excel row into plain-language fields for office staff (no raw data or codes alone). */

export interface UploadRowLookup {
  customer: string | null
  branch: string | null
  products: Record<string, string>
  custom_labels: Record<string, string>
}

export interface UploadRow {
  id: number
  row_number: number
  invoice_no: string | null
  status: 'OK' | 'ERROR' | 'DUPLICATE' | 'HOLD' | string
  error_messages: string[]
  raw: Record<string, unknown> | null
  mapped: Record<string, unknown> | null
  invoice_id: number | null
  lookup?: UploadRowLookup
}

/** What each row status means, in everyday words. `badge` picks the colour style. */
export const ROW_STATUS_INFO: Record<string, { label: string; help: string; badge: string }> = {
  OK: { label: 'Ready to import', help: 'This row is correct and will become an invoice.', badge: 'DONE' },
  ERROR: { label: 'Needs fixing', help: 'Fix this row in the Excel file and upload it again.', badge: 'FAILED' },
  DUPLICATE: { label: 'Already in system', help: 'This invoice is already in the system, so it will be skipped.', badge: 'PARTIAL' },
  HOLD: { label: 'On hold', help: 'This row is kept aside for a check before it is imported.', badge: 'UNASSIGNED' },
}

/** A row that already became an invoice shows "Imported" instead of "Ready to import". */
export function rowStatusInfo(status: string, invoiceId: number | null = null) {
  if (status === 'OK' && invoiceId) return { label: 'Imported', help: 'This row was imported as an invoice.', badge: 'DONE' }
  return ROW_STATUS_INFO[status] ?? { label: status, help: '', badge: status }
}

const PAYMENT_LABELS: Record<string, string> = { COD: 'Cash on delivery', CREDIT: 'Credit' }

export function isEmpty(value: unknown): boolean {
  return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
}

/** "2026-12-19" → "19 Dec 2026"; anything else is shown as typed. */
export function friendlyDate(value: unknown): string {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}/.test(value)) return isEmpty(value) ? '—' : String(value)
  const d = new Date(`${value.slice(0, 10)}T00:00:00`)
  return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

export function friendlyMoney(value: unknown): string {
  if (isEmpty(value)) return '—'
  const n = Number(value)
  return Number.isFinite(n) ? `$${n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : String(value)
}

/** "Seoul Garden Restaurant (CUST-001)", or just the code when the name is unknown. */
export function withName(code: unknown, name: string | null | undefined): string {
  if (isEmpty(code)) return '—'
  return name ? `${name} (${String(code)})` : String(code)
}

/** One detail of an uploaded row; `code` is the Excel code shown as a small tag next to the name. */
export interface DetailField { label: string; value: string; code?: string }

/** `product` is "Name (CODE)" for text; `name` and `code` let a table show them on two lines. */
export interface ProductLine { product: string; name: string | null; code: string | null; qty: string; amount: string }

/** Product lines of a row: one line for a line-per-row file, several for a file with a lines list. */
export function productLines(row: UploadRow): ProductLine[] {
  const m = row.mapped ?? {}
  const products = row.lookup?.products ?? {}
  const describe = (item: Record<string, unknown>): ProductLine => ({
    product: withName(item.item_code, products[String(item.item_code ?? '')]),
    name: products[String(item.item_code ?? '')] ?? null,
    code: isEmpty(item.item_code) ? null : String(item.item_code),
    qty: isEmpty(item.qty) ? '—' : `${String(item.qty)}${isEmpty(item.unit ?? m.unit) ? '' : ` ${String(item.unit ?? m.unit)}`}`,
    amount: friendlyMoney(item.line_amount ?? item.amount),
  })
  if (Array.isArray(m.lines) && m.lines.length > 0) return (m.lines as Record<string, unknown>[]).map(describe)
  if (isEmpty(m.item_code) && isEmpty(m.qty)) return []
  return [describe({ item_code: m.item_code, qty: m.qty, unit: m.unit, line_amount: m.line_amount ?? m.amount })]
}

/** Every value of the row with a friendly label, in a sensible reading order. Empty values show "—". */
function nameAndCode(label: string, code: unknown, name: string | null | undefined): DetailField {
  if (isEmpty(code)) return { label, value: '—' }
  return name ? { label, value: name, code: String(code) } : { label, value: String(code) }
}

export function detailFields(row: UploadRow): DetailField[] {
  const m = row.mapped ?? {}
  const lookup = row.lookup
  // Invoice number, date, product, quantity and amount are already in the row itself, so they are not repeated here.
  const fields: DetailField[] = [
    nameAndCode('Customer', m.customer_code, lookup?.customer),
    nameAndCode('Delivery branch', m.address_code, lookup?.branch),
    { label: 'Payment', value: isEmpty(m.payment_terms) ? '—' : (PAYMENT_LABELS[String(m.payment_terms)] ?? String(m.payment_terms)) },
    { label: 'Note', value: isEmpty(m.remarks) ? '—' : String(m.remarks) },
  ]
  const custom = (m.custom_fields && typeof m.custom_fields === 'object' && !Array.isArray(m.custom_fields))
    ? m.custom_fields as Record<string, unknown> : {}
  for (const [key, value] of Object.entries(custom)) {
    fields.push({ label: lookup?.custom_labels?.[key] ?? key, value: isEmpty(value) ? '—' : String(value) })
  }
  return fields
}

/** For a row that could not be read into fields: the cells exactly as they are in the Excel file. */
export function excelCells(row: UploadRow): DetailField[] {
  return Object.entries(row.raw ?? {})
    .filter(([header]) => header.trim() !== '')
    .map(([header, value]) => ({ label: header, value: isEmpty(value) ? '—' : String(value) }))
}

/** Upload (batch) statuses in plain words. */
export const BATCH_STATUS_LABELS: Record<string, string> = {
  PARSING: 'Checking file',
  VALIDATED: 'Waiting for import',
  CONFIRMED: 'Imported',
  CANCELLED: 'Cancelled',
  FAILED: 'Could not read file',
}

export const batchStatusLabel = (status: string): string => BATCH_STATUS_LABELS[status] ?? status

export interface BatchCounts {
  status: string
  total_rows?: number | null
  ok_rows?: number | null
  error_rows?: number | null
  duplicate_rows?: number | null
  hold_rows?: number | null
  invoices_created?: number | null
  progress_pct?: number | null
}

export type BatchTone = 'info' | 'success' | 'warning' | 'danger' | 'muted'

const plural = (n: number, one: string, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

/** One headline and one sentence that tell a non-technical user where this upload stands and what to do next. */
export function batchSummary(batch: BatchCounts): { tone: BatchTone; title: string; text: string } {
  const ok = Number(batch.ok_rows ?? 0)
  const errors = Number(batch.error_rows ?? 0)
  const duplicates = Number(batch.duplicate_rows ?? 0)
  const holds = Number(batch.hold_rows ?? 0)

  switch (batch.status) {
    case 'PARSING':
      return { tone: 'info', title: `Checking your file… ${Math.round(Number(batch.progress_pct ?? 0))}%`, text: 'Please wait. This page updates by itself.' }
    case 'CONFIRMED': {
      const created = Number(batch.invoices_created ?? 0)
      return { tone: 'success', title: 'Import finished', text: `${plural(created, 'invoice')} ${created === 1 ? 'was' : 'were'} added to the system.` }
    }
    case 'CANCELLED':
      return { tone: 'muted', title: 'This upload was cancelled', text: 'Nothing from this file was imported.' }
    case 'FAILED':
      return { tone: 'danger', title: 'The file could not be read', text: 'Check that it is the correct Excel file and upload it again.' }
    case 'VALIDATED': {
      if (ok === 0) {
        return { tone: 'danger', title: 'No rows can be imported', text: 'Fix the problems in the Excel file and upload it again.' }
      }
      const skipped = [
        errors > 0 && `${plural(errors, 'row')} ${errors === 1 ? 'needs' : 'need'} fixing`,
        duplicates > 0 && `${plural(duplicates, 'row')} ${duplicates === 1 ? 'is' : 'are'} already in the system`,
        holds > 0 && `${plural(holds, 'row')} ${holds === 1 ? 'is' : 'are'} on hold`,
      ].filter(Boolean)
      if (skipped.length === 0) {
        return { tone: 'success', title: `All ${plural(ok, 'row')} ${ok === 1 ? 'is' : 'are'} ready`, text: 'Press Import to add them to the system.' }
      }
      return { tone: 'warning', title: `${plural(ok, 'row')} ready to import`, text: `${skipped.join(', ')}. ${skipped.length === 1 && errors > 0 ? 'It' : 'They'} will be skipped.` }
    }
    default:
      return { tone: 'muted', title: batchStatusLabel(batch.status), text: '' }
  }
}
