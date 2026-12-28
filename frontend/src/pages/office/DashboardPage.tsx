import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api'
import { statusLabel } from '../../lib/jobGroups'
import { Icon } from '../../components/Icon'
import { DateFilter } from '../../components/DateFilter'
import { Badge, btnPrimary, btnSecondary, Card, CardHeader, Empty, ErrorBox, fmtDate, Loading, money, PageHeader, rowCls, StatCard, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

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
            <DateFilter value={date} onChange={setDate} />
            <Link to="/app/uploads" className={btnSecondary}><Icon name="upload" className="h-4 w-4" />Upload invoices</Link>
            <Link to="/app/planning" className={btnPrimary}><Icon name="route" className="h-4 w-4" />Plan trips</Link>
          </>
        )}
      />
      <ErrorBox error={summaryQuery.error} />
      {summaryQuery.isLoading ? <Loading /> : data && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard icon="package" tone="brand" label="Jobs scheduled" value={jobsToday} sub={`For ${fmtDate(data.date)}`} />
            <StatCard icon="alert" tone={data.unassigned_jobs > 0 ? 'amber' : 'slate'} label="Jobs not on a trip" value={data.unassigned_jobs} sub="Run trip planning, or no truck has space" />
            <StatCard icon="truck" tone="sky" label="Trips on road" value={data.trips_on_road} sub="Drivers currently out" />
            <StatCard icon="xCircle" tone={data.failed_stops_today > 0 ? 'red' : 'slate'} label="Failed stops today" value={data.failed_stops_today} sub="Moved to the next delivery day" />
            <StatCard icon="invoice" tone="violet" label="Unreturned invoices" value={data.unreturned_invoices} sub="Signed copies still with drivers" />
            <StatCard icon="bell" tone={data.open_alerts_for_me > 0 ? 'red' : 'slate'} label="Open alerts" value={data.open_alerts_for_me} sub="Waiting for you or your team" />
            <StatCard icon="money" tone="leaf" label="Cash to reconcile" value={money(data.cash_to_reconcile.amount)} sub={`${data.cash_to_reconcile.trips} finished trip(s) not yet checked`} />
            <StatCard icon="route" tone="brand" label="Trips today" value={Object.values(data.trips_by_status).reduce((a, b) => a + b, 0)} sub={Object.entries(data.trips_by_status).map(([s, c]) => `${statusLabel(s)}: ${c}`).join(' · ') || 'No trips yet'} />
          </div>

          <div className="mt-6 grid gap-6 xl:grid-cols-2">
            <Card>
              <CardHeader title="Jobs by type & status" subtitle={`Delivery jobs scheduled for ${fmtDate(data.date)}`} />
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead><tr><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thNumCls}>Count</th></tr></thead>
                  <tbody>
                    {Object.entries(data.jobs_by_type_status).flatMap(([type, byStatus]) =>
                      Object.entries(byStatus).map(([status, count]) => (
                        <tr key={`${type}-${status}`} className={rowCls}>
                          <td className={tdCls}><Badge value={type} /></td>
                          <td className={tdCls}><Badge value={status} /></td>
                          <td className={tdNumCls}>{count}</td>
                        </tr>
                      )))}
                    {Object.keys(data.jobs_by_type_status).length === 0 && (
                      <tr><td colSpan={3}><Empty text="No jobs scheduled for this date." /></td></tr>
                    )}
                  </tbody>
                </table>
              </div>
            </Card>
            <Card>
              <CardHeader title="Trip status" subtitle="Trips by stage for the selected date" actions={<Link to="/app/trips" className={btnSecondary}><Icon name="truck" className="h-4 w-4 shrink-0" />View trips</Link>} />
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead><tr><th className={thCls}>Status</th><th className={thNumCls}>Trips</th></tr></thead>
                  <tbody>
                    {Object.entries(data.trips_by_status).map(([status, count]) => (
                      <tr key={status} className={rowCls}>
                        <td className={tdCls}><Badge value={status} /></td>
                        <td className={tdNumCls}>{count}</td>
                      </tr>
                    ))}
                    {Object.keys(data.trips_by_status).length === 0 && (
                      <tr><td colSpan={2}><Empty text="No trips for this date yet. Run trip planning to create them." /></td></tr>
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
