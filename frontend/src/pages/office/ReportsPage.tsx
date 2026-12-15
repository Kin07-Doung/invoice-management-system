import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api } from '../../lib/api'
import { Badge, Card, ErrorBox, inputCls, Loading, num, PageHeader, StatCard, tdCls, thCls, todayLocal } from '../../components/ui'

interface ReportData {
  from: string
  to: string
  jobs_by_status: Record<string, number>
  on_time_pct: number | null
  returns_by_product: Array<{ item_code: string; name: string; qty: number }>
  driver_performance: Array<{ driver_id: number | null; driver_name: string | null; trips: number; completed_trips: number }>
}

function daysAgo(days: number): string {
  const d = new Date()
  d.setDate(d.getDate() - days)
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

export default function ReportsPage() {
  const { t } = useTranslation()
  const [from, setFrom] = useState(daysAgo(29))
  const [to, setTo] = useState(todayLocal())

  const query = useQuery({
    queryKey: ['reports-summary', from, to],
    queryFn: async () => {
      const res = await api.get('/api/v1/reports/summary', { params: { from, to } })
      return res.data.data as ReportData
    },
  })

  const data = query.data
  const totalJobs = data ? Object.values(data.jobs_by_status).reduce((a, b) => a + b, 0) : 0
  const delivered = data ? (data.jobs_by_status.DELIVERED ?? 0) + (data.jobs_by_status.PARTIAL ?? 0) : 0

  return (
    <div>
      <PageHeader
        title={t('nav.reports')}
        subtitle="Headline KPIs for the selected period (full scheduled reports land in Phase 4)."
        actions={(
          <>
            <input type="date" className={inputCls} style={{ width: 170 }} value={from} onChange={(e) => setFrom(e.target.value)} />
            <span className="self-center text-sm text-slate-400">to</span>
            <input type="date" className={inputCls} style={{ width: 170 }} value={to} onChange={(e) => setTo(e.target.value)} />
          </>
        )}
      />
      <ErrorBox error={query.error} />
      {query.isLoading ? <Loading /> : data && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Jobs in period" value={totalJobs} sub={`${data.from} → ${data.to}`} />
            <StatCard label="Delivered (incl. partial)" value={delivered} sub="Excludes rescheduled/cancelled" />
            <StatCard label="On-time %" value={data.on_time_pct === null ? '—' : `${data.on_time_pct}%`} sub="Completed on scheduled date" />
            <StatCard label="Failed jobs" value={data.jobs_by_status.FAILED ?? 0} sub="Auto-rescheduled attempts" />
          </div>

          <div className="mt-6 grid gap-6 xl:grid-cols-3">
            <Card>
              <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Jobs by status</h2>
              <table className="w-full">
                <thead><tr><th className={thCls}>Status</th><th className={thCls}>Count</th></tr></thead>
                <tbody>
                  {Object.entries(data.jobs_by_status).map(([status, count]) => (
                    <tr key={status} className="border-t border-slate-100">
                      <td className={tdCls}><Badge value={status} /></td>
                      <td className={tdCls}>{count}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Card>

            <Card>
              <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Top returned products</h2>
              <table className="w-full">
                <thead><tr><th className={thCls}>Product</th><th className={thCls}>Qty returned</th></tr></thead>
                <tbody>
                  {data.returns_by_product.map((r) => (
                    <tr key={r.item_code} className="border-t border-slate-100">
                      <td className={tdCls}>{r.name}<div className="text-xs text-slate-400">{r.item_code}</div></td>
                      <td className={tdCls}>{num(r.qty, 2)}</td>
                    </tr>
                  ))}
                  {data.returns_by_product.length === 0 && <tr><td className={tdCls} colSpan={2}>No returns in period.</td></tr>}
                </tbody>
              </table>
            </Card>

            <Card>
              <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Driver performance</h2>
              <table className="w-full">
                <thead><tr><th className={thCls}>Driver</th><th className={thCls}>Trips</th><th className={thCls}>Completed</th></tr></thead>
                <tbody>
                  {data.driver_performance.map((d, i) => (
                    <tr key={d.driver_id ?? `none-${i}`} className="border-t border-slate-100">
                      <td className={tdCls}>{d.driver_name ?? 'Unassigned'}</td>
                      <td className={tdCls}>{d.trips}</td>
                      <td className={tdCls}>{d.completed_trips}</td>
                    </tr>
                  ))}
                  {data.driver_performance.length === 0 && <tr><td className={tdCls} colSpan={3}>No trips in period.</td></tr>}
                </tbody>
              </table>
            </Card>
          </div>
        </>
      )}
    </div>
  )
}
