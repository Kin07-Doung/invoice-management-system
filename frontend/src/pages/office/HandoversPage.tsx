import { useState } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList } from '../../lib/api'
import { DateFilter } from '../../components/DateFilter'
import { Badge, btnRow, btnRowPrimary, Card, Empty, ErrorBox, fmtDate, inputCls, inputRowCls, labelCls, Loading, money, PageHeader, Pagination, rowCls, strongCls, TableTitle, tdActCls, tdCls, tdNumCls, thActCls, thCls, thNumCls, todayLocal } from '../../components/ui'
import { toast } from '../../lib/toast'

export default function HandoversPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [date, setDate] = useState(todayLocal())
  const [page, setPage] = useState(1)
  const [returnSearch, setReturnSearch] = useState('')
  const [returnPage, setReturnPage] = useState(1)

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
      <PageHeader title={t('nav.handovers')} subtitle="Check the cash each driver brings back, and the signed invoices still to be returned to the office." />
      <ErrorBox error={tripsQuery.error ?? returnsQuery.error} />

      <div className="mb-3 flex flex-wrap items-end gap-2">
        <div>
          <label className={labelCls}>Trip date</label>
          <DateFilter value={date} onChange={(d) => { setDate(d); setPage(1) }} label="Trip date" />
        </div>
      </div>

      <Card className="mb-6">
        <TableTitle>Cash handover by trip</TableTitle>
        {tripsQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Trip</th><th className={thCls}>Date</th><th className={thCls}>Truck</th><th className={thCls}>Driver</th><th className={thCls}>Status</th><th className={thNumCls}>Expected cash</th><th className={thNumCls}>Invoices returned</th><th className={thNumCls}>Received</th><th className={thNumCls}>Difference</th><th className={thActCls}>Confirm receipt</th></tr></thead>
              <tbody>
                {(tripsQuery.data?.items ?? []).map((trip: any) => (
                  <HandoverRow
                    key={trip.id}
                    trip={trip}
                    onDone={(msg) => { toast.success(msg); invalidate() }}
                  />
                ))}
                {(tripsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={10}><Empty text="No completed trips awaiting handover." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={tripsQuery.data?.meta} onPage={setPage} />
      </Card>

      <Card>
        <TableTitle actions={<input className={inputCls} style={{ width: 240 }} placeholder="Search invoice / customer" value={returnSearch} onChange={(e) => { setReturnSearch(e.target.value); setReturnPage(1) }} />}>
          Signed invoices not yet returned
        </TableTitle>
        {returnsQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Payment</th><th className={thCls}>Customer</th><th className={thNumCls}>Amount</th><th className={thCls}>Delivery date</th><th className={thCls}>Driver</th><th className={thActCls}><span className="sr-only">Action</span></th></tr></thead>
              <tbody>
                {(returnsQuery.data?.items ?? []).map((inv: any) => (
                  <ReturnRow key={inv.id} invoice={inv} onDone={(msg) => { toast.success(msg); invalidate() }} />
                ))}
                {(returnsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="All signed invoices have been returned. 🎉" /></td></tr>}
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
    <tr className={rowCls}>
      <td className={tdCls}><span className={strongCls}>{trip.trip_no}</span></td>
      <td className={`${tdCls} whitespace-nowrap`}>{fmtDate(trip.trip_date)}</td>
      <td className={tdCls}>{trip.truck?.plate_no ?? '—'}</td>
      <td className={tdCls}>{trip.driver?.name ?? '—'}</td>
      <td className={tdCls}><Badge value={trip.status} /></td>
      <td className={tdNumCls}>{money(trip.expected_cash)}</td>
      <td className={tdNumCls}>{trip.invoices_returned ?? 0} / {trip.invoices_expected ?? 0}</td>
      <td className={tdNumCls}>{trip.cash_handover ? money(trip.cash_handover.received_amount) : <span className="text-slate-400">—</span>}</td>
      <td className={`${tdNumCls} ${trip.cash_handover && Number(trip.cash_handover.difference) !== 0 ? 'font-medium text-red-700' : 'text-leaf-700'}`}>{trip.cash_handover ? money(trip.cash_handover.difference) : <span className="text-slate-400">—</span>}</td>
      <td className={tdActCls}>
        <div className="flex items-center justify-end gap-1.5">
          <input className={`${inputRowCls} w-28 text-right tabular-nums`} inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} aria-label="Received amount" />
          <input className={`${inputRowCls} w-32`} placeholder="Note" value={note} onChange={(e) => setNote(e.target.value)} aria-label="Handover note" />
          <button className={btnRowPrimary} disabled={mutation.isPending || amount === ''} onClick={() => mutation.mutate()}><Icon name="check" className="h-4 w-4 shrink-0" />Confirm</button>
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
    <tr className={rowCls}>
      <td className={tdCls}><span className={strongCls}>{invoice.invoice_no}</span></td>
      <td className={tdCls}>{invoice.payment_terms ?? '—'}</td>
      <td className={tdCls}>{invoice.customer?.name ?? '—'}</td>
      <td className={tdNumCls}>{money(invoice.amount)}</td>
      <td className={`${tdCls} whitespace-nowrap`}>{fmtDate(invoice.delivery_date)}</td>
      <td className={tdCls}>{driverName ?? '—'}</td>
      <td className={tdActCls}>
        <button className={btnRow} disabled={mutation.isPending} onClick={() => mutation.mutate()}>
          <Icon name="check" className="h-4 w-4 shrink-0" />{mutation.isPending ? 'Recording…' : 'Record return'}
        </button>
      </td>
    </tr>
  )
}
