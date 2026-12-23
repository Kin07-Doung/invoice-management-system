import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { api, fetchList } from '../../lib/api'
import { toast } from '../../lib/toast'
import { useAuth } from '../../context/AuthContext'
import { FleetCapacity } from '../../components/FleetCapacity'
import {
  Badge, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading,
  num, PageHeader, rowCls, subCls, TableTitle, tdCls, tdNumCls, thCls, thNumCls, todayLocal,
} from '../../components/ui'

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
      toast.success(`Planning complete for ${date}: ${(trips ?? []).length} trip(s) created/updated. Review them under Trips before approving.`)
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
        subtitle="Run the planner for a date: scheduled jobs are grouped by zone and loaded onto compatible trucks."
        actions={<Link to="/app/trips" className={btnSecondary}>Open trips</Link>}
      />
      <ErrorBox error={planMutation.error ?? tripsQuery.error} />

      <Card className="mb-6 p-4">
        <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); setPlannedTrips(null); planMutation.mutate() }}>
          <div>
            <label className={labelCls} htmlFor="plan-date">Delivery date</label>
            <input id="plan-date" type="date" className={inputCls} style={{ width: 180 }} value={date} onChange={(e) => { setDate(e.target.value); setPlannedTrips(null) }} required />
          </div>
          <div>
            <label className={labelCls} htmlFor="plan-type">Temperature lane</label>
            <select id="plan-type" className={inputCls} style={{ width: 170 }} value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">All (F + C + N)</option><option value="F">Frozen only</option><option value="C">Chill only</option><option value="N">Dry only</option>
            </select>
          </div>
          <button type="submit" className={btnPrimary} disabled={!can('planning.manage') || planMutation.isPending}>
            {planMutation.isPending ? 'Planning…' : 'Run trip planning'}
          </button>
          {!can('planning.manage') && <span className="text-xs text-slate-500">Requires the planning permission.</span>}
        </form>
        <p className="mt-2 text-xs text-slate-500">Rules: Freezer trucks carry Frozen only; Chill trucks carry Chill (Dry only when the setting allows); each trip gets a driver of the same type (Dry / Frozen / Chill); stops follow zone route order, receiving windows, then nearest-neighbour; max stops and truck capacity are enforced.</p>
      </Card>

      <FleetCapacity date={date} />

      <div className="grid gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2">
          <TableTitle>Trips for {date}</TableTitle>
          {tripsQuery.isLoading && !plannedTrips ? <Loading /> : (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead><tr><th className={thCls}>Trip</th><th className={thCls}>Type</th><th className={thCls}>Truck / Driver</th><th className={thNumCls}>Stops</th><th className={thNumCls}>Load</th><th className={thCls}>Status</th></tr></thead>
                <tbody>
                  {trips.map((trip: any) => (
                    <tr key={trip.id} className={rowCls}>
                      <td className={tdCls}><Link className="font-medium text-brand-700 hover:underline" to={`/app/trips?trip=${trip.id}`}>{trip.trip_no}</Link><div className={subCls}>{trip.trip_date}</div></td>
                      <td className={tdCls}><Badge value={trip.delivery_type} /></td>
                      <td className={tdCls}>{trip.truck?.plate_no ?? '—'}<div className={subCls}>{trip.driver?.name ?? 'No driver'}</div></td>
                      <td className={tdNumCls}>{trip.stops_count ?? trip.stops?.length ?? '—'}</td>
                      <td className={tdNumCls}>{num(trip.planned_cartons)} ctn<div className={subCls}>{num(trip.planned_kg, 2)} kg</div></td>
                      <td className={tdCls}><Badge value={trip.status} /></td>
                    </tr>
                  ))}
                  {trips.length === 0 && <tr><td className={tdCls} colSpan={6}><Empty text="No trips yet — run planning for this date." /></td></tr>}
                </tbody>
              </table>
            </div>
          )}
        </Card>

        <Card>
          <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">Unassigned jobs</h2>
          {unassignedQuery.isLoading ? <Loading /> : (
            <div className="max-h-96 space-y-2 overflow-y-auto p-3">
              {(unassignedQuery.data?.items ?? []).map((job: any) => (
                <div key={job.id} className="rounded-lg border border-orange-200 bg-orange-50 px-3 py-2 text-sm">
                  <p className="font-medium">{job.invoice?.customer?.name ?? 'Customer'} <Badge value={job.delivery_type} /></p>
                  <p className="text-xs text-slate-600">{job.invoice?.invoice_no} · {num(job.total_cartons)} cartons · {num(job.total_kg, 2)} kg — no compatible truck capacity.</p>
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
