import { describe, expect, it } from 'vitest'
import { batchSummary, detailFields, excelCells, friendlyDate, friendlyMoney, productLines, rowStatusInfo, type UploadRow } from './uploadRows'

const row = (over: Partial<UploadRow> = {}): UploadRow => ({
  id: 1, row_number: 2, invoice_no: 'CKBTI2026-8000123', status: 'OK', error_messages: [], invoice_id: null,
  raw: { 'Invoice No': 'CKBTI2026-8000123', 'Customer Code': 'CUST-001' },
  mapped: {
    qty: 10, unit: 'CTN', lines: null, amount: 150, remarks: 'Deliver before 10:00', item_code: 'FRZ-DUMPLING-1KG',
    invoice_no: 'CKBTI2026-8000123', line_amount: null, address_code: 'CUST-001-MAIN', invoice_date: '2026-12-19',
    custom_fields: { c4: 'Gate B' }, customer_code: 'CUST-001', payment_terms: 'CREDIT',
  },
  lookup: {
    customer: 'Seoul Garden Restaurant', branch: 'Main branch', products: { 'FRZ-DUMPLING-1KG': 'Frozen Dumplings 1kg' },
    custom_labels: { c4: 'Gate' },
  },
  ...over,
})

describe('upload row in plain language', () => {
  it('shows only details the row does not already show, with names and their codes kept apart', () => {
    const fields = detailFields(row())
    expect(fields).toEqual([
      { label: 'Customer', value: 'Seoul Garden Restaurant', code: 'CUST-001' },
      { label: 'Delivery branch', value: 'Main branch', code: 'CUST-001-MAIN' },
      { label: 'Payment', value: 'Credit' },
      { label: 'Note', value: 'Deliver before 10:00' },
      { label: 'Gate', value: 'Gate B' },
    ])
  })

  it('describes the product line with name, quantity and amount', () => {
    expect(productLines(row())).toEqual([{ product: 'Frozen Dumplings 1kg (FRZ-DUMPLING-1KG)', name: 'Frozen Dumplings 1kg', code: 'FRZ-DUMPLING-1KG', qty: '10 CTN', amount: '$150.00' }])
    const multi = row({ mapped: { lines: [{ item_code: 'A', qty: 2, line_amount: 5 }, { item_code: 'B', qty: 1, unit: 'PCS' }], unit: 'CTN' } })
    expect(productLines(multi)).toMatchObject([
      { product: 'A', qty: '2 CTN', amount: '$5.00' },
      { product: 'B', qty: '1 PCS', amount: '—' },
    ])
  })

  it('shows empty values as a dash and keeps unknown codes readable', () => {
    expect(friendlyDate(null)).toBe('—')
    expect(friendlyMoney('')).toBe('—')
    const fields = Object.fromEntries(detailFields(row({ lookup: undefined, mapped: { customer_code: 'X-9' } })).map((f) => [f.label, f.value]))
    expect(fields.Customer).toBe('X-9')
    expect(fields.Payment).toBe('—')
  })

  it('uses everyday words for row statuses and keeps the Excel cells for unreadable rows', () => {
    expect(rowStatusInfo('ERROR').label).toBe('Needs fixing')
    expect(rowStatusInfo('DUPLICATE').label).toBe('Already in system')
    expect(rowStatusInfo('OK', 12).label).toBe('Imported')
    expect(excelCells(row())).toEqual([{ label: 'Invoice No', value: 'CKBTI2026-8000123' }, { label: 'Customer Code', value: 'CUST-001' }])
  })
})

describe('batchSummary', () => {
  it('says everything is ready when no row has a problem', () => {
    expect(batchSummary({ status: 'VALIDATED', ok_rows: 13, error_rows: 0, duplicate_rows: 0, hold_rows: 0 }))
      .toEqual({ tone: 'success', title: 'All 13 rows are ready', text: 'Press Import to add them to the system.' })
  })

  it('lists the rows that will be skipped', () => {
    const summary = batchSummary({ status: 'VALIDATED', ok_rows: 2, error_rows: 1, duplicate_rows: 1, hold_rows: 0 })
    expect(summary.tone).toBe('warning')
    expect(summary.title).toBe('2 rows ready to import')
    expect(summary.text).toBe('1 row needs fixing, 1 row is already in the system. They will be skipped.')
  })

  it('warns when nothing can be imported', () => {
    expect(batchSummary({ status: 'VALIDATED', ok_rows: 0, error_rows: 3 }).tone).toBe('danger')
  })

  it('reports how many invoices an import created', () => {
    expect(batchSummary({ status: 'CONFIRMED', invoices_created: 1 }).text).toBe('1 invoice was added to the system.')
  })
})
