import { useState } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { api, fetchList } from '../../lib/api'
import { toast } from '../../lib/toast'
import { useAuth } from '../../context/AuthContext'
import { FleetCapacity } from '../../components/FleetCapacity'
import { DateFilter } from '../../components/DateFilter'
import { Badge, btnPrimary, btnSecondary, Card, Empty, ErrorBox, fmtDate, inputCls, labelCls, Loading, num, PageHeader, rowCls, TableTitle, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

export default function PlanningPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [date, setDate] = useState(todayLocal())
  const [type, setType] = useState('')
  const [plannedTrips, setPlannedTrips] = useState<any[] | null>(null)

  const tripsQuery = useQuery({
    queryKey: ['planning-trips', date],
    queryFn: () => fetchList<any>('/api/v1/trips', { date, per_page: 100 }),
  })

  const unassignedQuery = useQuery({
    queryKey: ['planning-unassigned', date],
    queryFn: () => fetchList<any>('/api/v1/delivery-jobs', { date, status: 'UNASSIGNED', per_page: 100 }),
  })

  const planMutation = useMutation({
    mutationFn: async () => {
      const res = await api.post('/api/v1/trips/plan', { date, type: type || undefined })
      return res.data.data
    },
    onSuccess: (trips) => {
      setPlannedTrips(Array.isArray(trips) ? trips : [])
      toast.success(`Planning complete for ${fmtDate(date)}: ${(trips ?? []).length} trip(s) created/updated. Review them under Trips before approving.`)
      void queryClient.invalidateQueries({ queryKey: ['planning-trips', date] })
      void queryClient.invalidateQueries({ queryKey: ['planning-unassigned', date] })
      void queryClient.invalidateQueries({ queryKey: ['fleet-summary', date] })
    },
  })

  const trips = plannedTrips ?? tripsQuery.data?.items ?? []

  return (
    <div>
      <PageHeader
        title={t('nav.planning')}
        subtitle="Pick a date and click Run trip planning. The system puts the day's deliveries onto trucks for you."
        actions={<Link to="/app/trips" className={btnSecondary}><Icon name="truck" className="h-4 w-4 shrink-0" />Open trips</Link>}
      />
      <ErrorBox error={planMutation.error ?? tripsQuery.error} />

      <Card className="mb-6 p-4">
        <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); setPlannedTrips(null); planMutation.mutate() }}>
          <div>
            <label className={labelCls}>Delivery date</label>
            <DateFilter value={date} onChange={(d) => { setDate(d); setPlannedTrips(null) }} label="Delivery date" />
          </div>
          <div>
            <label className={labelCls} htmlFor="plan-type">Temperature lane</label>
            <select id="plan-type" className={inputCls} style={{ width: 200 }} value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">All (Frozen, Chill, Dry)</option><option value="F">Frozen only</option><option value="C">Chill only</option><option value="N">Dry only</option>
            </select>
          </div>
          <button type="submit" className={btnPrimary} disabled={!can('planning.manage') || planMutation.isPending}>
            <Icon name="route" className="h-4 w-4 shrink-0" />{planMutation.isPending ? 'Planning…' : 'Run trip planning'}
          </button>
          {!can('planning.manage') && <span className="text-xs text-slate-500">Requires the planning permission.</span>}
        </form>
        <details className="mt-3 text-xs text-slate-500">
          <summary className="cursor-pointer font-medium text-slate-600 hover:text-slate-900">How are trips made?</summary>
          <ul className="mt-1.5 list-disc space-y-0.5 pl-5">
            <li>Frozen goods go on freezer trucks, chill goods on chill trucks. Dry goods go on chill trucks only if allowed in Settings.</li>
            <li>Each truck gets a driver of the same type.</li>
            <li>Stops are ordered by zone, then by the customer's receiving time, then by distance.</li>
            <li>A truck never gets more stops or more load than it can carry.</li>
          </ul>
        </details>
      </Card>

      <FleetCapacity date={date} />

      <div className="grid gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2">
          <TableTitle>Trips for {fmtDate(date)}</TableTitle>
          {tripsQuery.isLoading && !plannedTrips ? <Loading /> : (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead><tr><th className={thCls}>Vehicle / trip</th><th className={thCls}>Type</th><th className={thCls}>Driver</th><th className={thNumCls}>Stops</th><th className={thNumCls}>Cartons</th><th className={thNumCls}>Weight</th><th className={thCls}>Status</th></tr></thead>
                <tbody>
                  {trips.map((trip: any) => (
                    <tr key={trip.id} className={rowCls}>
                      <td className={tdCls}>
                        <span className="flex items-center gap-1.5 font-semibold text-slate-900"><Icon name="truck" className="h-4 w-4 shrink-0 text-slate-400" />{trip.truck?.plate_no ?? '—'}</span>
                        <Link className="text-xs text-brand-700 hover:underline" to={`/app/trips?trip=${trip.id}`}>{trip.trip_no}</Link>
                      </td>
                      <td className={tdCls}><Badge value={trip.delivery_type} /></td>
                      <td className={tdCls}>{trip.driver?.name ?? <span className="text-amber-700">No driver</span>}</td>
                      <td className={tdNumCls}>{trip.stops_count ?? trip.stops?.length ?? '—'}</td>
                      <td className={tdNumCls}>{num(trip.planned_cartons, 1)} ctn</td>
                      <td className={tdNumCls}>{num(trip.planned_kg, 2)} kg</td>
                      <td className={tdCls}><Badge value={trip.status} /></td>
                    </tr>
                  ))}
                  {trips.length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No trips yet — run planning for this date." /></td></tr>}
                </tbody>
              </table>
            </div>
          )}
        </Card>

        <Card>
          <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Jobs not on a trip</h2>
          {unassignedQuery.isLoading ? <Loading /> : (
            <div className="max-h-96 space-y-2 overflow-y-auto p-3">
              {(unassignedQuery.data?.items ?? []).map((job: any) => (
                <div key={job.id} className="rounded-lg border border-orange-200 bg-orange-50 px-3 py-2 text-sm">
                  <p className="font-medium">{job.invoice?.customer?.name ?? 'Customer'} <Badge value={job.delivery_type} /></p>
                  <p className="text-xs text-slate-600">{job.invoice?.invoice_no} · {num(job.total_cartons, 1)} cartons · {num(job.total_kg, 2)} kg · No truck has space for this.</p>
                </div>
              ))}
              {(unassignedQuery.data?.items ?? []).length === 0 && <Empty text="Every scheduled job has a truck." />}
            </div>
          )}
        </Card>
      </div>
    </div>
  )
}
