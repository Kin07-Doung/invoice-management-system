import { useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, apiUrl, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { CustomFieldInput, ManageColumnsButton } from '../../components/CustomColumns'
import { arrangeColumns, formatCustomValue, useCustomColumns, type CustomColumn, type CustomValues } from '../../lib/customColumns'
import { useAuth } from '../../context/AuthContext'
import {
  Badge, btnDanger, btnDangerSolid, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading, Modal, money, num,
  PageHeader, Pagination, tdCls, thCls,
} from '../../components/ui'

const STATUSES = ['', 'UPLOADED', 'SCHEDULED', 'ON_TRIP', 'DELIVERED', 'PARTIAL', 'FAILED', 'INVOICE_RETURNED', 'PAID', 'CLOSED', 'CANCELLED']

/** Columns the list has from the start; an admin can rename, hide and move them. */
const COLUMNS: Array<{ key: string; label: string; nowrap?: boolean; render: (inv: any) => ReactNode }> = [
  { key: 'invoice_no', label: 'Invoice', nowrap: true, render: (inv) => <><span className="font-medium text-slate-900">{inv.invoice_no}</span><div className="text-xs text-slate-400">Deliver {inv.delivery_date ?? '—'}</div></> },
  { key: 'invoice_date', label: 'Date', nowrap: true, render: (inv) => inv.invoice_date },
  { key: 'customer', label: 'Customer', render: (inv) => <>{inv.customer?.name ?? '—'}<div className="text-xs text-slate-400">{inv.address?.address_text ?? inv.customer?.default_address?.address_text ?? ''}</div></> },
  { key: 'zone', label: 'Zone', render: (inv) => inv.address?.zone?.name ?? '—' },
  { key: 'amount', label: 'Amount', render: (inv) => money(inv.amount) },
  { key: 'payment_terms', label: 'Terms', render: (inv) => inv.payment_terms ?? '—' },
  { key: 'status', label: 'Status', render: (inv) => <Badge value={inv.status} /> },
  { key: 'jobs', label: 'Jobs', render: (inv) => <span className="flex flex-wrap gap-1">{(inv.jobs ?? []).map((j: any) => <Badge key={j.id} value={j.delivery_type}>{j.delivery_type}</Badge>)}</span> },
]

export default function InvoicesPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [terms, setTerms] = useState('')
  const [type, setType] = useState('')
  const [zoneId, setZoneId] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [askingCancel, setAskingCancel] = useState(false)
  const [cancelReason, setCancelReason] = useState('')

  const { columns: customColumns, layout, error: customError } = useCustomColumns('invoices')
  const shownColumns = arrangeColumns(COLUMNS, customColumns, layout).filter((c) => !c.hidden)
  const zonesQuery = useQuery({ queryKey: ['zones-for-invoices'], queryFn: () => fetchList<any>('/api/v1/zones', { per_page: 100 }) })

  const listQuery = useQuery({
    queryKey: ['invoices', page, search, status, terms, type, zoneId, from, to],
    queryFn: () => fetchList<any>('/api/v1/invoices', {
      page, search: search || undefined, status: status || undefined,
      payment_terms: terms || undefined, delivery_type: type || undefined,
      zone_id: zoneId || undefined, date_from: from || undefined, date_to: to || undefined,
    }),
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
      <PageHeader title={t('nav.invoices')} subtitle="Search invoices, inspect lines and delivery jobs, and cancel when still pre-delivery." actions={<ManageColumnsButton table="invoices" label="Invoices" builtIn={COLUMNS} />} />
      <ErrorBox error={listQuery.error ?? customError} />

      <Card className="mb-6 p-3">
        <div className="flex flex-wrap gap-2">
          <input className={inputCls} style={{ width: 220 }} placeholder="Search invoice / customer" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
          <select className={inputCls} style={{ width: 170 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
            {STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All statuses' : s.replaceAll('_', ' ')}</option>)}
          </select>
          <select className={inputCls} style={{ width: 150 }} value={terms} onChange={(e) => { setTerms(e.target.value); setPage(1) }}>
            <option value="">COD + Credit</option><option value="COD">COD</option><option value="CREDIT">Credit</option>
          </select>
          <select className={inputCls} style={{ width: 140 }} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
            <option value="">All types</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Normal</option>
          </select>
          <select className={inputCls} style={{ width: 180 }} value={zoneId} onChange={(e) => { setZoneId(e.target.value); setPage(1) }}>
            <option value="">All zones</option>
            {(zonesQuery.data?.items ?? []).map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
          </select>
          <input type="date" className={inputCls} style={{ width: 160 }} value={from} onChange={(e) => { setFrom(e.target.value); setPage(1) }} />
          <span className="self-center text-sm text-slate-400">to</span>
          <input type="date" className={inputCls} style={{ width: 160 }} value={to} onChange={(e) => { setTo(e.target.value); setPage(1) }} />
        </div>
      </Card>

      <Card className="mb-6">
        {listQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr>{shownColumns.map((c) => <th key={c.key} className={thCls}>{c.label}</th>)}</tr></thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((inv: any) => (
                  <tr key={inv.id} onClick={() => openInvoice(inv.id)} className={`cursor-pointer border-t border-slate-100 hover:bg-brand-50 ${selectedId === inv.id ? 'bg-brand-50' : ''}`}>
                    {shownColumns.map((c) => {
                      const builtIn = COLUMNS.find((column) => column.key === c.key)
                      return <td key={c.key} className={`${tdCls} ${builtIn?.nowrap ? 'whitespace-nowrap' : ''}`}>{c.custom ? formatCustomValue(c.custom, inv.custom_fields) : builtIn?.render(inv)}</td>
                    })}
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={shownColumns.length}><Empty text="No invoices match these filters." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={invoice ? <>{invoice.invoice_no} <span className="text-sm font-normal text-slate-500">{money(invoice.amount)} · {invoice.payment_terms}</span></> : 'Invoice'}
          subtitle={invoice && <>{invoice.customer?.name} · {invoice.address?.address_text ?? ''} · Zone {invoice.address?.zone?.name ?? '—'}</>}
          actions={invoice && (
            <>
              <Badge value={invoice.status} />
              {cancellable && !askingCancel && <button className={btnDanger} onClick={() => setAskingCancel(true)}>Cancel invoice</button>}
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
                <button type="submit" className={btnDangerSolid} disabled={cancelMutation.isPending}>{cancelMutation.isPending ? 'Cancelling…' : 'Yes, cancel invoice'}</button>
                <button type="button" className={btnSecondary} disabled={cancelMutation.isPending} onClick={() => setAskingCancel(false)}>Keep invoice</button>
              </div>
            </form>
          )}
          {detailQuery.isLoading ? <Loading /> : invoice ? (
            <>
              {customColumns.length > 0 && <InvoiceCustomFields key={invoice.id} invoice={invoice} columns={customColumns} />}
              <h3 className="font-semibold">Lines</h3>
              <div className="mt-2 overflow-x-auto">
                <table className="w-full">
                  <thead><tr><th className={thCls}>#</th><th className={thCls}>Product</th><th className={thCls}>Type</th><th className={thCls}>Qty</th><th className={thCls}>Cartons</th><th className={thCls}>Kg</th><th className={thCls}>Amount</th></tr></thead>
                  <tbody>
                    {(invoice.lines ?? []).map((l: any) => (
                      <tr key={l.id} className="border-t border-slate-100">
                        <td className={tdCls}>{l.line_no}</td>
                        <td className={tdCls}>{l.product?.name ?? '—'}<div className="text-xs text-slate-400">{l.product?.item_code} · unit {l.unit}</div></td>
                        <td className={tdCls}><Badge value={l.delivery_type} /></td>
                        <td className={tdCls}>{num(l.qty, 2)}</td>
                        <td className={tdCls}>{num(l.cartons)}</td>
                        <td className={tdCls}>{num(l.weight_kg, 2)}</td>
                        <td className={tdCls}>{money(l.amount)}</td>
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
                      <span>Scheduled {j.scheduled_date}</span>
                      <Badge value={j.status} />
                      <span className="text-slate-500">Attempt {j.attempt_no} · {num(j.total_cartons)} cartons · {num(j.total_kg, 2)} kg</span>
                      {j.trip && <span className="text-slate-500">Trip {j.trip.trip_no}</span>}
                      <button className={btnSecondary} onClick={() => window.open(`/app/board?date=${j.scheduled_date}`, '_self')}>Open board</button>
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
                      <li key={i}>{h.changed_at ? new Date(h.changed_at).toLocaleString() : ''} — {h.from_status ?? '—'} → <strong>{h.to_status}</strong>{h.note ? ` (${h.note})` : ''}</li>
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
          <button type="button" className={btnSecondary} onClick={() => { saveMutation.reset(); setValues({ ...invoice.custom_fields }) }}>Edit</button>
        )}
      </div>
      <ErrorBox error={saveMutation.error} />
      {values === null ? (
        <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
          {columns.map((c) => (
            <div key={c.key}><dt className="text-xs text-slate-500">{c.label}</dt><dd className="break-words">{formatCustomValue(c, invoice.custom_fields)}</dd></div>
          ))}
        </dl>
      ) : (
        <form onSubmit={(e) => { e.preventDefault(); saveMutation.mutate() }}>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {columns.map((c) => <CustomFieldInput key={c.key} column={c} value={values[c.key]} onChange={(v) => setValues({ ...values, [c.key]: v })} />)}
          </div>
          <div className="mt-3 flex gap-2">
            <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}>{saveMutation.isPending ? 'Saving…' : 'Save'}</button>
            <button type="button" className={btnSecondary} disabled={saveMutation.isPending} onClick={() => setValues(null)}>Cancel</button>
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
        {proof.completed_at ? new Date(proof.completed_at).toLocaleString() : ''}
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
