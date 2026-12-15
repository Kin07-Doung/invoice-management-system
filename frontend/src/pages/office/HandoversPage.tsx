import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList } from '../../lib/api'
import { Badge, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading, money, PageHeader, Pagination, tdCls, thCls, todayLocal } from '../../components/ui'

export default function HandoversPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [date, setDate] = useState(todayLocal())
  const [page, setPage] = useState(1)
  const [returnSearch, setReturnSearch] = useState('')
  const [returnPage, setReturnPage] = useState(1)
  const [message, setMessage] = useState('')

  const tripsQuery = useQuery({
    queryKey: ['handovers', page, date],
    queryFn: () => fetchList<any>('/api/v1/handovers', { page, date: date || undefined }),
  })

  const returnsQuery = useQuery({
    queryKey: ['invoice-returns', returnPage, returnSearch],
    queryFn: () => fetchList<any>('/api/v1/invoice-returns', { page: returnPage, search: returnSearch || undefined }),
  })

  const invalidate = () => {
    void queryClient.invalidateQueries({ queryKey: ['handovers'] })
    void queryClient.invalidateQueries({ queryKey: ['invoice-returns'] })
  }

  return (
    <div>
      <PageHeader title={t('nav.handovers')} subtitle="Reconcile driver cash and track signed invoice copies back to the office." />
      <ErrorBox error={tripsQuery.error ?? returnsQuery.error} />
      {message && <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{message}</div>}

      <div className="mb-3 flex flex-wrap items-end gap-2">
        <div>
          <label className={labelCls} htmlFor="handover-date">Trip date (blank = all)</label>
          <input id="handover-date" type="date" className={inputCls} style={{ width: 180 }} value={date} onChange={(e) => { setDate(e.target.value); setPage(1) }} />
        </div>
        <button className={btnSecondary} onClick={() => setDate('')}>All dates</button>
      </div>

      <Card className="mb-6">
        <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Cash handover by trip</h2>
        {tripsQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Trip</th><th className={thCls}>Driver</th><th className={thCls}>Status</th><th className={thCls}>Expected cash</th><th className={thCls}>Invoices returned</th><th className={thCls}>Received / difference</th><th className={thCls}>Confirm receipt</th></tr></thead>
              <tbody>
                {(tripsQuery.data?.items ?? []).map((trip: any) => (
                  <HandoverRow
                    key={trip.id}
                    trip={trip}
                    onDone={(msg) => { setMessage(msg); invalidate() }}
                  />
                ))}
                {(tripsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No completed trips awaiting handover." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={tripsQuery.data?.meta} onPage={setPage} />
      </Card>

      <Card>
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
          <h2 className="font-semibold">Signed invoices not yet returned</h2>
          <input className={inputCls} style={{ width: 240 }} placeholder="Search invoice / customer" value={returnSearch} onChange={(e) => { setReturnSearch(e.target.value); setReturnPage(1) }} />
        </div>
        {returnsQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Amount</th><th className={thCls}>Delivery date</th><th className={thCls}>Driver</th><th className={thCls}>Action</th></tr></thead>
              <tbody>
                {(returnsQuery.data?.items ?? []).map((inv: any) => (
                  <ReturnRow key={inv.id} invoice={inv} onDone={(msg) => { setMessage(msg); invalidate() }} />
                ))}
                {(returnsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={6}><Empty text="All signed invoices have been returned. 🎉" /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={returnsQuery.data?.meta} onPage={setReturnPage} />
      </Card>
    </div>
  )
}

function HandoverRow({ trip, onDone }: { trip: any; onDone: (message: string) => void }) {
  const [amount, setAmount] = useState(String(trip.expected_cash ?? 0))
  const [note, setNote] = useState('')
  const mutation = useMutation({
    mutationFn: async () => (await api.post(`/api/v1/handovers/${trip.id}/confirm`, {
      received_amount: Number(amount), note: note || undefined,
    })).data.data,
    onSuccess: (data) => onDone(`Handover confirmed for ${trip.trip_no}: received ${money(data.handover.received_amount)} (difference ${money(data.handover.difference)}).`),
  })

  return (
    <tr className="border-t border-slate-100 align-top">
      <td className={tdCls}><span className="font-medium">{trip.trip_no}</span><div className="text-xs text-slate-400">{trip.trip_date} · {trip.truck?.plate_no ?? ''}</div></td>
      <td className={tdCls}>{trip.driver?.name ?? '—'}</td>
      <td className={tdCls}><Badge value={trip.status} /></td>
      <td className={tdCls}>{money(trip.expected_cash)}</td>
      <td className={tdCls}>{trip.invoices_returned ?? 0} / {trip.invoices_expected ?? 0}</td>
      <td className={tdCls}>
        {trip.cash_handover
          ? <>{money(trip.cash_handover.received_amount)}<div className={`text-xs ${Number(trip.cash_handover.difference) !== 0 ? 'font-medium text-red-700' : 'text-emerald-700'}`}>Diff {money(trip.cash_handover.difference)}</div></>
          : '—'}
      </td>
      <td className={tdCls}>
        <div className="flex flex-wrap gap-1">
          <input className={inputCls} style={{ width: 110 }} inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} aria-label="Received amount" />
          <input className={inputCls} style={{ width: 120 }} placeholder="Note" value={note} onChange={(e) => setNote(e.target.value)} aria-label="Handover note" />
          <button className={btnPrimary} disabled={mutation.isPending || amount === ''} onClick={() => mutation.mutate()}>Confirm</button>
        </div>
        {mutation.error && <p className="mt-1 text-xs text-red-700">Failed — check amount/permission.</p>}
      </td>
    </tr>
  )
}

function ReturnRow({ invoice, onDone }: { invoice: any; onDone: (message: string) => void }) {
  const mutation = useMutation({
    mutationFn: async () => (await api.post('/api/v1/invoice-returns', { invoice_id: invoice.id })).data.data,
    onSuccess: () => onDone(`Signed copy of ${invoice.invoice_no} recorded as returned.`),
  })
  const driverName = invoice.jobs?.find((j: any) => j.trip?.driver?.name)?.trip?.driver?.name
    ?? invoice.jobs?.[0]?.stop?.trip?.driver?.name

  return (
    <tr className="border-t border-slate-100">
      <td className={tdCls}><span className="font-medium">{invoice.invoice_no}</span><div className="text-xs text-slate-400">{invoice.payment_terms}</div></td>
      <td className={tdCls}>{invoice.customer?.name ?? '—'}</td>
      <td className={tdCls}>{money(invoice.amount)}</td>
      <td className={tdCls}>{invoice.delivery_date ?? '—'}</td>
      <td className={tdCls}>{driverName ?? '—'}</td>
      <td className={tdCls}>
        <button className={btnSecondary} disabled={mutation.isPending} onClick={() => mutation.mutate()}>
          {mutation.isPending ? 'Recording…' : 'Record return'}
        </button>
      </td>
    </tr>
  )
}
