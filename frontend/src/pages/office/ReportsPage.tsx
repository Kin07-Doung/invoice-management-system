import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api } from '../../lib/api'
import { rangeLabel } from '../../lib/dates'
import { DateRangeFilter } from '../../components/DateFilter'
import { Icon } from '../../components/Icon'
import { Badge, btnSecondary, Card, Empty, ErrorBox, Loading, num, PageHeader, rowCls, StatCard, TableTitle, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

interface ReportData {
  from: string
  to: string
  jobs_by_status: Record<string, number>
  on_time_pct: number | null
  returns_by_product: Array<{ item_code: string; name: string; qty: number }>
  driver_performance: Array<{ driver_id: number | null; driver_name: string | null; trips: number; completed_trips: number }>
}

export default function ReportsPage() {
  const { t } = useTranslation()
  // Opens on today only; bigger periods are one click away (at most 31 days, to keep the page fast).
  const [from, setFrom] = useState(todayLocal())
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
        subtitle="Key numbers for the dates you choose."
        actions={(
          <>
            <DateRangeFilter from={from} to={to} onChange={(f, t) => { setFrom(f); setTo(t) }} presets />
            <a className={btnSecondary} href={`/api/v1/reports/summary.xlsx?from=${from}&to=${to}`} download>
              <Icon name="download" className="h-4 w-4 shrink-0" />Download Excel
            </a>
          </>
        )}
      />
      <p className="mb-4 text-[15px] text-slate-700">Report for <strong className="text-slate-900">{rangeLabel(from, to)}</strong></p>
      <ErrorBox error={query.error} />
      {query.isLoading ? <Loading /> : data && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Jobs in period" value={totalJobs} sub={rangeLabel(data.from, data.to)} />
            <StatCard label="Delivered" value={delivered} sub="Fully or partly delivered" />
            <StatCard label="On time" value={data.on_time_pct === null ? '—' : `${data.on_time_pct}%`} sub="Delivered on the planned day" />
            <StatCard label="Failed jobs" value={data.jobs_by_status.FAILED ?? 0} sub="Moved to the next delivery day" />
          </div>

          <div className="mt-6 grid gap-6 xl:grid-cols-3">
            <Card>
              <TableTitle>Jobs by status</TableTitle>
              <table className="w-full">
                <thead><tr><th className={thCls}>Status</th><th className={thNumCls}>Count</th></tr></thead>
                <tbody>
                  {Object.entries(data.jobs_by_status).map(([status, count]) => (
                    <tr key={status} className={rowCls}>
                      <td className={tdCls}><Badge value={status} /></td>
                      <td className={tdNumCls}>{count}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </Card>

            <Card>
              <TableTitle>Top returned products</TableTitle>
              <table className="w-full">
                <thead><tr><th className={thCls}>Product</th><th className={thCls}>Item code</th><th className={thNumCls}>Qty returned</th></tr></thead>
                <tbody>
                  {data.returns_by_product.map((r) => (
                    <tr key={r.item_code} className={rowCls}>
                      <td className={tdCls}>{r.name}</td>
                      <td className={tdCls}>{r.item_code}</td>
                      <td className={tdNumCls}>{num(r.qty, 2)}</td>
                    </tr>
                  ))}
                  {data.returns_by_product.length === 0 && <tr><td className={tdCls} colSpan={3}><Empty text="No returns in period." /></td></tr>}
                </tbody>
              </table>
            </Card>

            <Card>
              <TableTitle>Driver performance</TableTitle>
              <table className="w-full">
                <thead><tr><th className={thCls}>Driver</th><th className={thNumCls}>Trips</th><th className={thNumCls}>Completed</th></tr></thead>
                <tbody>
                  {data.driver_performance.map((d, i) => (
                    <tr key={d.driver_id ?? `none-${i}`} className={rowCls}>
                      <td className={tdCls}>{d.driver_name ?? 'Unassigned'}</td>
                      <td className={tdNumCls}>{d.trips}</td>
                      <td className={tdNumCls}>{d.completed_trips}</td>
                    </tr>
                  ))}
                  {data.driver_performance.length === 0 && <tr><td className={tdCls} colSpan={3}><Empty text="No trips in period." /></td></tr>}
                </tbody>
              </table>
            </Card>
          </div>
        </>
      )}
    </div>
  )
}
