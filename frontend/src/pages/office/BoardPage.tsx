import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { api, fetchList } from '../../lib/api'
import { useFleetSummary } from '../../lib/fleet'
import { Badge, Card, Empty, ErrorBox, inputCls, Loading, num, PageHeader, rowCls, strongCls, subCls, TableTitle, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

const LANES = [
  { type: 'F', truckType: 'FREEZER', title: 'Frozen', accent: 'border-t-sky-400', head: 'bg-sky-50' },
  { type: 'C', truckType: 'CHILL', title: 'Chill', accent: 'border-t-violet-400', head: 'bg-violet-50' },
  { type: 'N', truckType: 'NORMAL', title: 'Dry', accent: 'border-t-slate-400', head: 'bg-slate-50' },
] as const

/** A lane shows about five job cards, then its list scrolls on its own (the page does not grow). */
const LANE_LIST_HEIGHT = 'max-h-[min(640px,calc(100dvh-14rem))]'

export default function BoardPage() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const [date, setDate] = useState(params.get('date') || todayLocal())
  const [type, setType] = useState('')
  const [zoneId, setZoneId] = useState('')

  const zonesQuery = useQuery({ queryKey: ['zones-board'], queryFn: () => fetchList<any>('/api/v1/zones', { per_page: 100 }) })
  const boardQuery = useQuery({
    queryKey: ['delivery-board', date, type, zoneId],
    queryFn: async () => {
      const res = await api.get('/api/v1/delivery-board', { params: { date, type: type || undefined, zone_id: zoneId || undefined } })
      return res.data.data
    },
  })
  const board = boardQuery.data
  const fleetQuery = useFleetSummary(date)
  const filteredQuery = boardQuery

  return (
    <div>
      <PageHeader
        title={t('nav.board')}
        subtitle="Scheduled jobs for the day, grouped by temperature lane and status."
        actions={(
          <>
            <input type="date" className={inputCls} style={{ width: 170 }} value={date} onChange={(e) => setDate(e.target.value)} />
            <select className={inputCls} style={{ width: 150 }} value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">All lanes</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Dry</option>
            </select>
            <select className={inputCls} style={{ width: 180 }} value={zoneId} onChange={(e) => setZoneId(e.target.value)}>
              <option value="">All zones</option>
              {(zonesQuery.data?.items ?? []).map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
            </select>
          </>
        )}
      />
      <ErrorBox error={filteredQuery.error} />
      {filteredQuery.isLoading ? <Loading /> : board ? (
        <div className="grid gap-4 xl:grid-cols-3">
          {LANES.filter((lane) => !type || type === lane.type).map((lane) => {
            const byStatus = board.lanes?.[lane.type] ?? {}
            const entries = Object.entries<any>(byStatus).filter(([, jobs]) => jobs.length > 0)
            const total = entries.reduce((sum, [, jobs]) => sum + jobs.length, 0)
            const fleet = fleetQuery.data?.types.find((f) => f.truck_type === lane.truckType)
            return (
              <Card key={lane.type} className={`flex flex-col overflow-hidden border-t-4 ${lane.accent}`}>
                <div className="flex items-center justify-between border-b border-slate-200/70 bg-white px-4 py-3">
                  <div>
                    <h2 className="font-bold text-slate-900">{lane.title} <span className="text-slate-500">({lane.type})</span></h2>
                    {fleet && <p className={subCls}>{fleet.trucks_active} cars · {fleet.trucks_on_trip} on trip · {fleet.trucks_idle} idle · {fleet.drivers_free} free driver{fleet.drivers_free === 1 ? '' : 's'}</p>}
                  </div>
                  <span className="rounded-full bg-white px-2.5 py-0.5 text-xs font-medium tabular-nums text-slate-700 ring-1 ring-inset ring-slate-200">{total} job{total === 1 ? '' : 's'}</span>
                </div>
                {entries.length === 0 ? <div className={`flex-1 ${lane.head}`}><Empty text="No jobs in this lane." /></div> : (
                  <div className={`${LANE_LIST_HEIGHT} flex-1 overflow-y-auto overscroll-contain px-3 pb-3 [scrollbar-width:thin] ${lane.head}`}>
                    {entries.map(([status, jobs]) => (
                      <section key={status}>
                        <p className={`sticky top-0 z-10 flex items-center gap-2 py-2.5 ${lane.head}`}><Badge value={status} /><span className="text-xs tabular-nums text-slate-500">{jobs.length}</span></p>
                        <div className="space-y-2">
                          {jobs.map((job: any) => (
                            <div key={job.id} className="rounded-lg bg-white px-3 py-2.5 shadow-xs ring-1 ring-slate-200">
                              <div className="flex items-start justify-between gap-2">
                                <p className="min-w-0 truncate text-sm font-semibold text-slate-900" title={job.invoice?.customer?.name}>{job.invoice?.customer?.name ?? 'Customer'}</p>
                                <span className="shrink-0 text-xs tabular-nums text-slate-500">{job.invoice?.address?.zone?.name ?? ''}</span>
                              </div>
                              <p className="text-xs tabular-nums text-slate-500">{job.invoice?.invoice_no}</p>
                              <p className="mt-1 truncate text-xs text-slate-500" title={job.invoice?.address?.address_text}>{job.invoice?.address?.address_text ?? ''}</p>
                              <p className="mt-1 text-xs tabular-nums text-slate-600">{num(job.total_cartons)} ctn · {num(job.total_kg, 2)} kg · Attempt {job.attempt_no}</p>
                              {job.trip && <p className="mt-1 text-xs text-slate-500">Trip {job.trip.trip_no} · {job.trip.status?.replaceAll('_', ' ')}</p>}
                            </div>
                          ))}
                        </div>
                      </section>
                    ))}
                  </div>
                )}
              </Card>
            )
          })}
        </div>
      ) : null}

      <Card className="mt-6">
        <TableTitle>All jobs for {date}</TableTitle>
        <JobsTable date={date} type={type} zoneId={zoneId} />
      </Card>
    </div>
  )
}

function JobsTable({ date, type, zoneId }: { date: string; type: string; zoneId: string }) {
  const query = useQuery({
    queryKey: ['board-jobs', date, type, zoneId],
    queryFn: () => fetchList<any>('/api/v1/delivery-jobs', { date, type: type || undefined, zone_id: zoneId || undefined, per_page: 100 }),
  })
  if (query.isLoading) return <Loading />
  return (
    <div className="overflow-x-auto">
      <table className="w-full">
        <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Zone</th><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thNumCls}>Load</th><th className={thCls}>Trip</th></tr></thead>
        <tbody>
          {(query.data?.items ?? []).map((job: any) => (
            <tr key={job.id} className={rowCls}>
              <td className={tdCls}><span className={strongCls}>{job.invoice?.invoice_no ?? '—'}</span></td>
              <td className={tdCls}>{job.invoice?.customer?.name ?? '—'}</td>
              <td className={tdCls}>{job.invoice?.address?.zone?.name ?? '—'}</td>
              <td className={tdCls}><Badge value={job.delivery_type} /></td>
              <td className={tdCls}><Badge value={job.status} /></td>
              <td className={tdNumCls}>{num(job.total_cartons)} ctn<div className={subCls}>{num(job.total_kg, 2)} kg</div></td>
              <td className={`${tdCls} whitespace-nowrap`}>{job.trip?.trip_no ?? <span className="text-slate-400">Unassigned</span>}</td>
            </tr>
          ))}
          {(query.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No jobs scheduled for this date." /></td></tr>}
        </tbody>
      </table>
    </div>
  )
}
