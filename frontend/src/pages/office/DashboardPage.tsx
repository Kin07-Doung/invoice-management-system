import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { Badge, btnSecondary, Card, ErrorBox, inputCls, Loading, money, PageHeader, StatCard, tdCls, thCls, todayLocal } from '../../components/ui'

interface DashboardData {
  date: string
  jobs_by_type_status: Record<string, Record<string, number>>
  trips_by_status: Record<string, number>
  failed_stops_today: number
  unassigned_jobs: number
  unreturned_invoices: number
  trips_on_road: number
  cash_to_reconcile: { trips: number; amount: number }
  open_alerts_for_me: number
}

export default function DashboardPage() {
  const { t } = useTranslation()
  const [date, setDate] = useState(todayLocal())

  const summaryQuery = useQuery({
    queryKey: ['dashboard-summary', date],
    queryFn: async () => {
      const res = await api.get('/api/v1/dashboard/summary', { params: { date } })
      return res.data.data as DashboardData
    },
  })
  const data = summaryQuery.data

  const jobsToday = data
    ? Object.values(data.jobs_by_type_status).reduce(
        (sum, byStatus) => sum + Object.values(byStatus).reduce((a, b) => a + b, 0), 0)
    : 0

  return (
    <div>
      <PageHeader
        title={t('nav.dashboard')}
        subtitle="Today's delivery operation at a glance."
        actions={(
          <>
            <input type="date" className={inputCls} style={{ width: 180 }} value={date} onChange={(e) => setDate(e.target.value)} />
            <Link to="/app/uploads" className={btnSecondary}>Upload invoices</Link>
            <Link to="/app/planning" className={btnSecondary}>Plan trips</Link>
          </>
        )}
      />
      <ErrorBox error={summaryQuery.error} />
      {summaryQuery.isLoading ? <Loading /> : data && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Jobs scheduled" value={jobsToday} sub={`For ${data.date}`} />
            <StatCard label="Unassigned jobs" value={data.unassigned_jobs} sub="Need capacity or planning" />
            <StatCard label="Trips on road" value={data.trips_on_road} sub="Drivers currently out" />
            <StatCard label="Failed stops today" value={data.failed_stops_today} sub="Auto-rescheduled to next working day" />
            <StatCard label="Unreturned invoices" value={data.unreturned_invoices} sub="Signed copies still with drivers" />
            <StatCard label="Open alerts" value={data.open_alerts_for_me} sub="Addressed to you / your role" />
            <StatCard label="Cash to reconcile" value={money(data.cash_to_reconcile.amount)} sub={`${data.cash_to_reconcile.trips} completed trip(s) without handover`} />
            <StatCard label="Trips today" value={Object.values(data.trips_by_status).reduce((a, b) => a + b, 0)} sub={Object.entries(data.trips_by_status).map(([s, c]) => `${s.replaceAll('_', ' ')}: ${c}`).join(' · ') || 'No trips yet'} />
          </div>

          <div className="mt-6 grid gap-6 xl:grid-cols-2">
            <Card>
              <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Jobs by type &amp; status</h2>
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead><tr><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thCls}>Count</th></tr></thead>
                  <tbody>
                    {Object.entries(data.jobs_by_type_status).flatMap(([type, byStatus]) =>
                      Object.entries(byStatus).map(([status, count]) => (
                        <tr key={`${type}-${status}`} className="border-t border-slate-100">
                          <td className={tdCls}><Badge value={type} /></td>
                          <td className={tdCls}><Badge value={status} /></td>
                          <td className={tdCls}>{count}</td>
                        </tr>
                      )))}
                    {Object.keys(data.jobs_by_type_status).length === 0 && (
                      <tr><td className={tdCls} colSpan={3}>No jobs scheduled for this date.</td></tr>
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
            <Card>
              <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Trip status</h2>
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead><tr><th className={thCls}>Status</th><th className={thCls}>Trips</th></tr></thead>
                  <tbody>
                    {Object.entries(data.trips_by_status).map(([status, count]) => (
                      <tr key={status} className="border-t border-slate-100">
                        <td className={tdCls}><Badge value={status} /></td>
                        <td className={tdCls}>{count}</td>
                      </tr>
                    ))}
                    {Object.keys(data.trips_by_status).length === 0 && (
                      <tr><td className={tdCls} colSpan={2}>No trips for this date yet. Run trip planning to create them.</td></tr>
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
          </div>
        </>
      )}
    </div>
  )
}
