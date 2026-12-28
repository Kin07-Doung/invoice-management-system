import { useState, type ReactNode } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, apiUrl, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { CustomFieldInput, ManageColumnsButton } from '../../components/CustomColumns'
import { arrangeColumns, formatCustomValue, useCustomColumns, type CustomColumn, type CustomValues } from '../../lib/customColumns'
import { useAuth } from '../../context/AuthContext'
import { useTableState } from '../../lib/tableState'
import { Icon } from '../../components/Icon'
import { DateRangeFilter } from '../../components/DateFilter'
import { rangeLabel } from '../../lib/dates'
import { statusLabel } from '../../lib/jobGroups'
import { Badge, btnDanger, btnDangerSolid, btnPrimary, btnSecondary, Card, DELIVERY_TYPE_LABELS, Empty, ErrorBox, fmtDate, fmtDateTime, inputCls, labelCls, Loading, Modal, money, num, PageHeader, Pagination, rowClickCls, rowCls, rowSelectedCls, SortHeader, stickyHeadCls, strongCls, tableScrollCls, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

/** Compact filter control: same height for every box so the bar reads as one row. */
const filterCls = 'h-9 shrink-0 rounded-lg border border-slate-300 bg-white pl-3 pr-2 text-sm text-slate-700 shadow-xs hover:border-slate-400 focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/15'

const STATUSES = ['', 'UPLOADED', 'SCHEDULED', 'ON_TRIP', 'DELIVERED', 'PARTIAL', 'FAILED', 'INVOICE_RETURNED', 'PAID', 'CLOSED', 'CANCELLED']

/** Small coloured letter per delivery: F = Frozen, C = Chill, N = Dry (full name on hover). */
const JOB_CHIP: Record<string, string> = { F: 'bg-sky-100 text-sky-800 ring-sky-300', C: 'bg-violet-100 text-violet-800 ring-violet-300', N: 'bg-slate-100 text-slate-700 ring-slate-300' }
const PAYMENT_SHORT: Record<string, string> = { COD: 'Cash', CREDIT: 'Credit' }

/** Columns the list has from the start; an admin can rename, hide and move them. */
const COLUMNS: Array<{ key: string; label: string; nowrap?: boolean; numeric?: boolean; sortable?: boolean; render: (inv: any) => ReactNode }> = [
  { key: 'invoice_no', label: 'Invoice', nowrap: true, sortable: true, render: (inv) => <span className={strongCls}>{inv.invoice_no}</span> },
  { key: 'invoice_date', label: 'Date', nowrap: true, sortable: true, render: (inv) => fmtDate(inv.invoice_date) },
  { key: 'delivery_date', label: 'Delivery', nowrap: true, render: (inv) => fmtDate(inv.delivery_date) },
  { key: 'customer', label: 'Customer', render: (inv) => <div className="max-w-40 truncate text-slate-900" title={inv.customer?.name}>{inv.customer?.name ?? '—'}</div> },
  { key: 'address', label: 'Address', render: (inv) => {
    const address = inv.address?.address_text ?? inv.customer?.default_address?.address_text ?? ''
    return <div className="max-w-32 truncate" title={address}>{address || '—'}</div>
  } },
  { key: 'zone', label: 'Zone', render: (inv) => inv.address?.zone?.name ?? '—' },
  { key: 'amount', label: 'Amount', numeric: true, sortable: true, render: (inv) => money(inv.amount) },
  { key: 'payment_terms', label: 'Payment', sortable: true, render: (inv) => PAYMENT_SHORT[inv.payment_terms] ?? inv.payment_terms ?? '—' },
  { key: 'status', label: 'Status', sortable: true, render: (inv) => <Badge value={inv.status} /> },
  { key: 'jobs', label: 'Jobs', render: (inv) => <span className="flex flex-nowrap gap-1">{(inv.jobs ?? []).map((j: any) => <span key={j.id} title={DELIVERY_TYPE_LABELS[j.delivery_type]} className={`inline-flex h-5 w-5 items-center justify-center rounded text-[11px] font-semibold ring-1 ring-inset ${JOB_CHIP[j.delivery_type] ?? JOB_CHIP.N}`}>{j.delivery_type}</span>)}</span> },
]

/** Amounts and number-type custom columns line up on the right. */
const isNumeric = (c: { key: string; custom?: CustomColumn }) => c.custom ? c.custom.type === 'NUMBER' : Boolean(COLUMNS.find((column) => column.key === c.key)?.numeric)

export default function InvoicesPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const table = useTableState('invoices')
  const { setPage } = table
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [terms, setTerms] = useState('')
  const [type, setType] = useState('')
  const [zoneId, setZoneId] = useState('')
  // Opens on today's invoices; the date boxes always show which dates are listed.
  const [from, setFrom] = useState(todayLocal())
  const [to, setTo] = useState(todayLocal())
  const today = todayLocal()
  const isToday = from === today && to === today
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [askingCancel, setAskingCancel] = useState(false)
  const [cancelReason, setCancelReason] = useState('')

  const { columns: customColumns, layout, error: customError } = useCustomColumns('invoices')
  const shownColumns = arrangeColumns(COLUMNS, customColumns, layout).filter((c) => !c.hidden)
  const zonesQuery = useQuery({ queryKey: ['zones-for-invoices'], queryFn: () => fetchList<any>('/api/v1/zones', { per_page: 100 }) })

  const listQuery = useQuery({
    queryKey: ['invoices', table.params, search, status, terms, type, zoneId, from, to],
    queryFn: () => fetchList<any>('/api/v1/invoices', {
      ...table.params, search: search || undefined, status: status || undefined,
      payment_terms: terms || undefined, delivery_type: type || undefined,
      zone_id: zoneId || undefined, date_from: from, date_to: to,
    }),
    // Keep showing the current rows (dimmed) while the next page or sort loads, instead of a spinner.
    placeholderData: keepPreviousData,
  })

  const detailQuery = useQuery({
    queryKey: ['invoice', selectedId],
    queryFn: () => fetchOne<any>(`/api/v1/invoices/${selectedId}`),
    enabled: selectedId !== null,
  })

  const cancelMutation = useMutation({
    mutationFn: async ({ id, reason }: { id: number; reason: string }) =>
      (await api.post(`/api/v1/invoices/${id}/cancel`, { reason: reason || undefined })).data.data,
    onSuccess: () => {
      toast.success('Invoice cancelled.')
      setAskingCancel(false)
      void queryClient.invalidateQueries({ queryKey: ['invoices'] })
      void queryClient.invalidateQueries({ queryKey: ['invoice', selectedId] })
    },
  })

  const openInvoice = (id: number) => {
    cancelMutation.reset()
    setAskingCancel(false)
    setCancelReason('')
    setSelectedId(id)
  }

  const invoice = detailQuery.data
  const cancellable = invoice && can('invoices.cancel') && !['DELIVERED', 'PARTIAL', 'PAID', 'CLOSED', 'INVOICE_RETURNED', 'CANCELLED'].includes(invoice.status)

  return (
    <div>
      <PageHeader title={t('nav.invoices')} subtitle="Find an invoice and click it to see its products and deliveries. An invoice can be cancelled until it goes out." actions={<ManageColumnsButton table="invoices" label="Invoices" builtIn={COLUMNS} />} />
      <ErrorBox error={listQuery.error ?? customError} />

      <Card className="mb-6 p-3">
        {/* One row on wide screens; wraps only when the screen is too narrow. */}
        <div className="flex flex-wrap items-center gap-2 xl:flex-nowrap">
          <div className="relative min-w-40 flex-2 xl:min-w-28">
            <Icon name="search" className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input className={`${filterCls} w-full pl-9!`} placeholder="Search invoice or customer" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} aria-label="Search invoices" />
          </div>
          <select className={`${filterCls} ${status ? '' : 'text-slate-500!'} w-36 xl:w-auto xl:min-w-0 xl:flex-1`} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} aria-label="Status">
            {STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'Status' : statusLabel(s)}</option>)}
          </select>
          <select className={`${filterCls} ${terms ? '' : 'text-slate-500!'} w-32 xl:w-auto xl:min-w-0 xl:flex-1`} value={terms} onChange={(e) => { setTerms(e.target.value); setPage(1) }} aria-label="Payment">
            <option value="">Payment</option><option value="COD">Cash (COD)</option><option value="CREDIT">Credit</option>
          </select>
          <select className={`${filterCls} ${type ? '' : 'text-slate-500!'} w-28 xl:w-auto xl:min-w-0 xl:flex-1`} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }} aria-label="Type">
            <option value="">Type</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Dry</option>
          </select>
          <select className={`${filterCls} ${zoneId ? '' : 'text-slate-500!'} w-32 xl:w-auto xl:min-w-0 xl:flex-1`} value={zoneId} onChange={(e) => { setZoneId(e.target.value); setPage(1) }} aria-label="Zone">
            <option value="">Zone</option>
            {(zonesQuery.data?.items ?? []).map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
          </select>
          <DateRangeFilter from={from} to={to} onChange={(f, t) => { setFrom(f); setTo(t); setPage(1) }} />
          {(search || status || terms || type || zoneId || !isToday) && (
            <button type="button" className="inline-flex h-9 shrink-0 items-center gap-1 whitespace-nowrap rounded-lg px-2 text-sm font-medium text-brand-700 hover:bg-brand-50"
              onClick={() => { setSearch(''); setStatus(''); setTerms(''); setType(''); setZoneId(''); setFrom(today); setTo(today); setPage(1) }}>
              <Icon name="close" className="h-4 w-4 shrink-0" />Clear
            </button>
          )}
        </div>
      </Card>

      <Card className="mb-6">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
          <p className="text-[15px] text-slate-700">
            Invoices dated <strong className="text-slate-900">{rangeLabel(from, to)}</strong>
            {listQuery.data?.meta && <span className="text-slate-500"> · {listQuery.data.meta.total} invoice{listQuery.data.meta.total === 1 ? '' : 's'}</span>}
          </p>
        </div>
        {listQuery.isLoading ? <Loading /> : (
          <div className={`${tableScrollCls} transition-opacity ${listQuery.isPlaceholderData ? 'opacity-60' : ''}`} aria-busy={listQuery.isFetching}>
            <table className="w-full">
              <thead className={stickyHeadCls}><tr>{shownColumns.map((c) => c.custom || !COLUMNS.find((column) => column.key === c.key)?.sortable
                ? <th key={c.key} className={isNumeric(c) ? thNumCls : thCls}>{c.label}</th>
                : <SortHeader key={c.key} label={c.label} sortKey={c.key} sort={table.sort} onSort={table.toggleSort} numeric={isNumeric(c)} />)}</tr></thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((inv: any) => (
                  <tr key={inv.id} onClick={() => openInvoice(inv.id)} className={`${rowClickCls} ${selectedId === inv.id ? rowSelectedCls : ''}`}>
                    {shownColumns.map((c) => {
                      const builtIn = COLUMNS.find((column) => column.key === c.key)
                      return <td key={c.key} className={isNumeric(c) ? tdNumCls : `${tdCls} ${builtIn?.nowrap ? 'whitespace-nowrap' : ''}`}>{c.custom ? formatCustomValue(c.custom, inv.custom_fields) : builtIn?.render(inv)}</td>
                    })}
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={shownColumns.length}><Empty text="No invoices match these filters." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} perPage={table.perPage} onPerPage={table.setPerPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={invoice ? <>{invoice.invoice_no} <span className="text-sm font-normal text-slate-500">{money(invoice.amount)} · {invoice.payment_terms}</span></> : 'Invoice'}
          subtitle={invoice && <>{invoice.customer?.name} · {invoice.address?.address_text ?? ''} · Zone {invoice.address?.zone?.name ?? '—'}</>}
          actions={invoice && (
            <>
              <Badge value={invoice.status} />
              {cancellable && !askingCancel && <button className={btnDanger} onClick={() => setAskingCancel(true)}><Icon name="xCircle" className="h-4 w-4 shrink-0" />Cancel invoice</button>}
            </>
          )}
          onClose={() => setSelectedId(null)}
        >
          <ErrorBox error={cancelMutation.error} />
          {invoice && cancellable && askingCancel && (
            <form
              className="mb-5 rounded-lg border border-red-200 bg-red-50 p-4"
              onSubmit={(e) => { e.preventDefault(); cancelMutation.mutate({ id: invoice.id, reason: cancelReason.trim() }) }}
            >
              <p className="text-sm font-medium text-red-800">Cancel this invoice and its open delivery jobs?</p>
              <label className={`${labelCls} mt-3`} htmlFor="cancel-reason">Reason (optional)</label>
              <input id="cancel-reason" className={inputCls} maxLength={500} autoFocus value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} />
              <div className="mt-3 flex flex-wrap gap-2">
                <button type="submit" className={btnDangerSolid} disabled={cancelMutation.isPending}><Icon name="xCircle" className="h-4 w-4 shrink-0" />{cancelMutation.isPending ? 'Cancelling…' : 'Yes, cancel invoice'}</button>
                <button type="button" className={btnSecondary} disabled={cancelMutation.isPending} onClick={() => setAskingCancel(false)}><Icon name="undo" className="h-4 w-4 shrink-0" />Keep invoice</button>
              </div>
            </form>
          )}
          {detailQuery.isLoading ? <Loading /> : invoice ? (
            <>
              {customColumns.length > 0 && <InvoiceCustomFields key={invoice.id} invoice={invoice} columns={customColumns} />}
              <h3 className="font-semibold">Lines</h3>
              <div className="mt-2 overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full">
                  <thead><tr><th className={thNumCls}>#</th><th className={thCls}>Product</th><th className={thCls}>Item code</th><th className={thCls}>Unit</th><th className={thCls}>Type</th><th className={thNumCls}>Qty</th><th className={thNumCls}>Cartons</th><th className={thNumCls}>Kg</th><th className={thNumCls}>Amount</th></tr></thead>
                  <tbody>
                    {(invoice.lines ?? []).map((l: any) => (
                      <tr key={l.id} className={rowCls}>
                        <td className={`${tdNumCls} text-slate-500`}>{l.line_no}</td>
                        <td className={tdCls}>{l.product?.name ?? '—'}</td>
                        <td className={tdCls}>{l.product?.item_code ?? '—'}</td>
                        <td className={tdCls}>{l.unit ?? '—'}</td>
                        <td className={tdCls}><Badge value={l.delivery_type} /></td>
                        <td className={tdNumCls}>{num(l.qty, 2)}</td>
                        <td className={tdNumCls}>{num(l.cartons, 1)}</td>
                        <td className={tdNumCls}>{num(l.weight_kg, 2)}</td>
                        <td className={`${tdNumCls} font-medium text-slate-900`}>{money(l.amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <h3 className="mt-5 font-semibold">Delivery jobs</h3>
              <div className="mt-2 space-y-2">
                {(invoice.jobs ?? []).map((j: any) => (
                  <div key={j.id} className="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <div className="flex flex-wrap items-center gap-2">
                      <Badge value={j.delivery_type} />
                      <span>Scheduled {fmtDate(j.scheduled_date)}</span>
                      <Badge value={j.status} />
                      <span className="text-slate-500">Attempt {j.attempt_no} · {num(j.total_cartons, 1)} cartons · {num(j.total_kg, 2)} kg</span>
                      {j.trip && <span className="text-slate-500">Trip {j.trip.trip_no}</span>}
                      <button className={btnSecondary} onClick={() => window.open(`/app/board?date=${j.scheduled_date}`, '_self')}><Icon name="board" className="h-4 w-4 shrink-0" />Open board</button>
                    </div>
                    {j.proof && <ProofOfDelivery proof={j.proof} />}
                  </div>
                ))}
                {(invoice.jobs ?? []).length === 0 && <Empty text="No delivery jobs yet (processing may be queued)." />}
              </div>

              {(invoice.status_history ?? []).length > 0 && (
                <>
                  <h3 className="mt-5 font-semibold">Status history</h3>
                  <ul className="mt-2 space-y-1 text-sm text-slate-600">
                    {(invoice.status_history ?? []).map((h: any, i: number) => (
                      <li key={i}>{h.changed_at ? fmtDateTime(h.changed_at) : ''} — {h.from_status ? statusLabel(h.from_status) : '—'} → <strong>{statusLabel(h.to_status)}</strong>{h.note ? ` (${h.note})` : ''}</li>
                    ))}
                  </ul>
                </>
              )}
            </>
          ) : <Empty text="Invoice not found." />}
        </Modal>
      )}
    </div>
  )
}

/** Values of the columns an admin added; users who manage uploads can change them here. */
function InvoiceCustomFields({ invoice, columns }: { invoice: any; columns: CustomColumn[] }) {
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [values, setValues] = useState<CustomValues | null>(null)

  const saveMutation = useMutation({
    mutationFn: async () => api.put(`/api/v1/invoices/${invoice.id}/custom-fields`, {
      custom_fields: Object.fromEntries(columns.map((c) => [c.key, values?.[c.key] ?? null])),
    }),
    onSuccess: async () => {
      toast.success(`Invoice ${invoice.invoice_no} updated.`)
      void queryClient.invalidateQueries({ queryKey: ['invoices'] })
      await queryClient.invalidateQueries({ queryKey: ['invoice', invoice.id] })
      setValues(null)
    },
  })

  return (
    <section className="mb-5 rounded-lg border border-slate-200 p-4">
      <div className="mb-3 flex items-center justify-between gap-2">
        <h3 className="font-semibold">More information</h3>
        {values === null && can('uploads.manage') && (
          <button type="button" className={btnSecondary} onClick={() => { saveMutation.reset(); setValues({ ...invoice.custom_fields }) }}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
        )}
      </div>
      <ErrorBox error={saveMutation.error} />
      {values === null ? (
        <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
          {columns.map((c) => (
            <div key={c.key}><dt className="text-xs text-slate-500">{c.label}</dt><dd className="wrap-break-word">{formatCustomValue(c, invoice.custom_fields)}</dd></div>
          ))}
        </dl>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); saveMutation.mutate() }}>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {columns.map((c) => <CustomFieldInput key={c.key} column={c} value={values[c.key]} onChange={(v) => setValues({ ...values, [c.key]: v })} />)}
          </div>
          <div className="mt-3 flex gap-2">
            <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save'}</button>
            <button type="button" className={btnSecondary} disabled={saveMutation.isPending} onClick={() => setValues(null)}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>
          </div>
        </form>
      )}
    </section>
  )
}

/** Signed receiver, GPS, signature and photos recorded by the driver for this job's stop. */
function ProofOfDelivery({ proof }: { proof: any }) {
  const photos: string[] = proof.photo_urls ?? []
  return (
    <div className="mt-2 rounded-md bg-slate-50 p-2 text-xs text-slate-600">
      <p className="font-semibold text-slate-700">Proof of delivery</p>
      <p className="mt-0.5">
        {proof.completed_at ? fmtDateTime(proof.completed_at) : ''}
        {proof.receiver_name ? ` · Received by ${proof.receiver_name}` : ''}
        {proof.failure_reason ? ` · Failure: ${proof.failure_reason}` : ''}
        {proof.gps_lat !== null && proof.gps_lng !== null && (
          <> · <a className="text-brand-700 hover:underline" href={`https://www.google.com/maps?q=${proof.gps_lat},${proof.gps_lng}`} target="_blank" rel="noreferrer">GPS location</a></>
        )}
      </p>
      {(proof.signature_url || photos.length > 0) && (
        <div className="mt-2 flex flex-wrap gap-2">
          {proof.signature_url && (
            <a href={apiUrl(proof.signature_url)} target="_blank" rel="noreferrer" title="Signature">
              <img src={apiUrl(proof.signature_url)} alt="Signature" className="h-16 rounded border border-slate-200 bg-white object-contain p-1" />
            </a>
          )}
          {photos.map((url, i) => (
            <a key={url} href={apiUrl(url)} target="_blank" rel="noreferrer" title={`Photo ${i + 1}`}>
              <img src={apiUrl(url)} alt={`Delivery photo ${i + 1}`} className="h-16 w-16 rounded border border-slate-200 object-cover" />
            </a>
          ))}
        </div>
      )}
    </div>
  )
}
