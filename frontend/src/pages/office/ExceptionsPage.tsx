import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { fetchList } from '../../lib/api'
import { Badge, Card, Empty, ErrorBox, fmtDate, fmtDateTime, inputCls, Loading, num, PageHeader, Pagination, rowCls, strongCls, Tabs, tdCls, tdNumCls, thCls, thNumCls } from '../../components/ui'

const REASONS = ['', 'MELTED', 'WARM', 'DAMAGED', 'WRONG_ITEM', 'REFUSED', 'OTHER']

export default function ExceptionsPage() {
  const { t } = useTranslation()
  const [tab, setTab] = useState<'jobs' | 'returns'>('jobs')
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [type, setType] = useState('')
  const [reason, setReason] = useState('')

  const jobsQuery = useQuery({
    queryKey: ['exceptions-jobs', page, search, status, type],
    queryFn: () => fetchList<any>('/api/v1/exceptions', {
      page, search: search || undefined, status: status || undefined, type: type || undefined,
    }),
    enabled: tab === 'jobs',
  })

  const returnsQuery = useQuery({
    queryKey: ['exceptions-returns', page, reason],
    queryFn: () => fetchList<any>('/api/v1/exceptions/returns', { page, reason: reason || undefined }),
    enabled: tab === 'returns',
  })

  const active = tab === 'jobs' ? jobsQuery : returnsQuery

  return (
    <div>
      <PageHeader title={t('nav.exceptions')} subtitle="Deliveries that failed or were only partly delivered (they are moved to the next day automatically), and goods customers sent back." />
      <ErrorBox error={active.error} />

      <Tabs
        tabs={[{ key: 'jobs', label: 'Failed & partial jobs' }, { key: 'returns', label: 'Product returns' }]}
        value={tab}
        onChange={(key) => { setTab(key as typeof tab); setPage(1) }}
      />

      <Card className="mb-4 p-3">
        {tab === 'jobs' ? (
          <div className="flex flex-wrap gap-2">
            <input className={inputCls} style={{ width: 220 }} placeholder="Search invoice no" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
            <select className={inputCls} style={{ width: 150 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
              <option value="">All exceptions</option><option value="RESCHEDULED">Failed → rescheduled</option><option value="FAILED">FAILED</option><option value="PARTIAL">PARTIAL</option>
            </select>
            <select className={inputCls} style={{ width: 140 }} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
              <option value="">All types</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Dry</option>
            </select>
          </div>
        ) : (
          <select className={inputCls} style={{ width: 200 }} value={reason} onChange={(e) => { setReason(e.target.value); setPage(1) }}>
            {REASONS.map((r) => <option key={r} value={r}>{r === '' ? 'All reasons' : r}</option>)}
          </select>
        )}
      </Card>

      <Card>
        {active.isLoading ? <Loading /> : tab === 'jobs' ? (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Zone</th><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thCls}>Scheduled</th><th className={thNumCls}>Attempt</th><th className={thCls}>Result</th><th className={thCls}>Reason</th><th className={thCls}>Trip</th><th className={thCls}>Driver</th></tr></thead>
              <tbody>
                {(jobsQuery.data?.items ?? []).map((job: any) => (
                  <tr key={job.id} className={rowCls}>
                    <td className={tdCls}><span className={strongCls}>{job.invoice?.invoice_no ?? '—'}</span></td>
                    <td className={tdCls}>{job.invoice?.customer?.name ?? '—'}</td>
                    <td className={tdCls}>{job.invoice?.address?.zone?.name ?? '—'}</td>
                    <td className={tdCls}><Badge value={job.delivery_type} /></td>
                    <td className={tdCls}><Badge value={job.status} /></td>
                    <td className={`${tdCls} whitespace-nowrap`}>{fmtDate(job.scheduled_date)}</td>
                    <td className={tdNumCls}>{job.attempt_no}</td>
                    <td className={tdCls}>{job.result?.result ?? '—'}</td>
                    <td className={`${tdCls} whitespace-normal!`}>{[job.proof?.failure_reason ?? job.result?.failure_reason, job.result?.return_reason && `Return: ${job.result.return_reason}`].filter(Boolean).join(' · ') || '—'}</td>
                    <td className={tdCls}>{job.trip?.trip_no ?? '—'}</td>
                    <td className={tdCls}>{job.trip?.driver?.name ?? '—'}</td>
                  </tr>
                ))}
                {(jobsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={10}><Empty text="No failed or partial jobs." /></td></tr>}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Product</th><th className={thCls}>Item code</th><th className={thNumCls}>Qty</th><th className={thCls}>Reason</th><th className={thCls}>Credit note</th><th className={thCls}>Recorded</th></tr></thead>
              <tbody>
                {(returnsQuery.data?.items ?? []).map((r: any) => (
                  <tr key={r.id} className={rowCls}>
                    <td className={tdCls}><span className={strongCls}>{r.invoice_no ?? '—'}</span></td>
                    <td className={tdCls}>{r.customer_name ?? '—'}</td>
                    <td className={tdCls}>{r.product_name ?? '—'}</td>
                    <td className={tdCls}>{r.item_code ?? '—'}</td>
                    <td className={tdNumCls}>{num(r.qty, 2)}</td>
                    <td className={tdCls}>{['MELTED', 'WARM'].includes(r.reason) ? <span className="font-medium text-red-700">{r.reason}</span> : r.reason}</td>
                    <td className={tdCls}>{r.credit_note_no ?? '—'}</td>
                    <td className={`${tdCls} whitespace-nowrap`}>{fmtDateTime(r.created_at)}</td>
                  </tr>
                ))}
                {(returnsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No product returns recorded." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={active.data?.meta} onPage={setPage} />
      </Card>
    </div>
  )
}
