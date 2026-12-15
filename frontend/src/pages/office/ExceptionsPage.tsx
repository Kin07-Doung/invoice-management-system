import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { fetchList } from '../../lib/api'
import { Badge, btnSecondary, Card, Empty, ErrorBox, inputCls, Loading, num, PageHeader, Pagination, tdCls, thCls } from '../../components/ui'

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
      <PageHeader title={t('nav.exceptions')} subtitle="Failed/partial jobs (auto-rescheduled) and returned products with reasons." />
      <ErrorBox error={active.error} />

      <div className="mb-4 flex gap-2">
        <button className={btnSecondary} style={tab === 'jobs' ? { background: '#344da1', color: '#fff', borderColor: '#344da1' } : undefined} onClick={() => { setTab('jobs'); setPage(1) }}>Failed &amp; partial jobs</button>
        <button className={btnSecondary} style={tab === 'returns' ? { background: '#344da1', color: '#fff', borderColor: '#344da1' } : undefined} onClick={() => { setTab('returns'); setPage(1) }}>Product returns</button>
      </div>

      <Card className="mb-4 p-3">
        {tab === 'jobs' ? (
          <div className="flex flex-wrap gap-2">
            <input className={inputCls} style={{ width: 220 }} placeholder="Search invoice no" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
            <select className={inputCls} style={{ width: 150 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
              <option value="">FAILED + PARTIAL</option><option value="FAILED">FAILED</option><option value="PARTIAL">PARTIAL</option>
            </select>
            <select className={inputCls} style={{ width: 140 }} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
              <option value="">All types</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Normal</option>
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
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thCls}>Scheduled</th><th className={thCls}>Attempt</th><th className={thCls}>Result / reason</th><th className={thCls}>Trip / driver</th></tr></thead>
              <tbody>
                {(jobsQuery.data?.items ?? []).map((job: any) => (
                  <tr key={job.id} className="border-t border-slate-100">
                    <td className={tdCls}>{job.invoice?.invoice_no ?? '—'}</td>
                    <td className={tdCls}>{job.invoice?.customer?.name ?? '—'}<div className="text-xs text-slate-400">{job.invoice?.address?.zone?.name ?? ''}</div></td>
                    <td className={tdCls}><Badge value={job.delivery_type} /></td>
                    <td className={tdCls}><Badge value={job.status} /></td>
                    <td className={tdCls}>{job.scheduled_date}</td>
                    <td className={tdCls}>{job.attempt_no}</td>
                    <td className={tdCls}>{job.result?.result ?? '—'}{job.result?.failure_reason ? <div className="text-xs text-red-700">{job.result.failure_reason}</div> : null}{job.result?.return_reason ? <div className="text-xs text-slate-500">Return: {job.result.return_reason}</div> : null}</td>
                    <td className={tdCls}>{job.trip?.trip_no ?? '—'}<div className="text-xs text-slate-400">{job.trip?.driver?.name ?? ''}</div></td>
                  </tr>
                ))}
                {(jobsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={8}><Empty text="No failed or partial jobs." /></td></tr>}
              </tbody>
            </table>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Product</th><th className={thCls}>Qty</th><th className={thCls}>Reason</th><th className={thCls}>Credit note</th><th className={thCls}>Recorded</th></tr></thead>
              <tbody>
                {(returnsQuery.data?.items ?? []).map((r: any) => (
                  <tr key={r.id} className="border-t border-slate-100">
                    <td className={tdCls}>{r.invoice_no ?? '—'}</td>
                    <td className={tdCls}>{r.customer_name ?? '—'}</td>
                    <td className={tdCls}>{r.product_name ?? '—'}<div className="text-xs text-slate-400">{r.item_code}</div></td>
                    <td className={tdCls}>{num(r.qty, 2)}</td>
                    <td className={tdCls}>{['MELTED', 'WARM'].includes(r.reason) ? <span className="font-medium text-red-700">{r.reason}</span> : r.reason}</td>
                    <td className={tdCls}>{r.credit_note_no ?? '—'}</td>
                    <td className={tdCls}>{r.created_at ? new Date(r.created_at).toLocaleString() : '—'}</td>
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
