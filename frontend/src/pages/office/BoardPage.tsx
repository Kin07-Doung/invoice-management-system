import { useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router-dom'
import { api, fetchList } from '../../lib/api'
import { useFleetSummary } from '../../lib/fleet'
import { countByStatus, groupJobs, statusLabel, type BoardJob, type JobGrouping } from '../../lib/jobGroups'
import { Icon } from '../../components/Icon'
import { DateFilter } from '../../components/DateFilter'
import { Badge, Card, Empty, ErrorBox, fmtDate, inputCls, Loading, num, PageHeader, Pagination, rowCls, stickyHeadCls, subCls, tableScrollCls, TableTitle, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

const LANES = [
  { type: 'F', truckType: 'FREEZER', title: 'Frozen', accent: 'border-t-sky-400', head: 'bg-sky-50' },
  { type: 'C', truckType: 'CHILL', title: 'Chill', accent: 'border-t-violet-400', head: 'bg-violet-50' },
  { type: 'N', truckType: 'NORMAL', title: 'Dry', accent: 'border-t-slate-400', head: 'bg-slate-50' },
] as const

/** A lane shows about five job cards, then its list scrolls on its own (the page does not grow). */
/** Compact rows for the jobs table (less vertical padding than the default table cell). */
const jobCell = `${tdCls} py-1.5!`
const jobNumCell = `${tdNumCls} py-1.5!`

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
        subtitle="Every delivery for the day, split into Frozen, Chill and Dry."
        actions={(
          <>
            <DateFilter value={date} onChange={setDate} label="Delivery date" />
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
                  <div className={`${LANE_LIST_HEIGHT} flex-1 overflow-y-auto overscroll-contain px-3 pb-3 scrollbar-thin ${lane.head}`}>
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
                              <p className="mt-1 text-xs tabular-nums text-slate-600">{num(job.total_cartons, 1)} ctn · {num(job.total_kg, 2)} kg · Attempt {job.attempt_no}</p>
                              {job.trip && <p className="mt-1 text-xs text-slate-500">Trip {job.trip.trip_no} · {job.trip.status ? statusLabel(job.trip.status) : ''}</p>}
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
        <JobsTable date={date} type={type} zoneId={zoneId} />
      </Card>
    </div>
  )
}

const GROUPINGS: { value: JobGrouping; label: string }[] = [
  { value: 'trip', label: 'Trip' },
  { value: 'customer', label: 'Customer' },
  { value: 'none', label: 'None' },
]

/** Every job of the day, grouped by trip (default) or customer, with search and status filter. */
function JobsTable({ date, type, zoneId }: { date: string; type: string; zoneId: string }) {
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [grouping, setGrouping] = useState<JobGrouping>('trip')
  const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set())

  const query = useQuery({
    queryKey: ['board-jobs', date, type, zoneId, search, page],
    queryFn: () => fetchList<BoardJob>('/api/v1/delivery-jobs', {
      date, type: type || undefined, zone_id: zoneId || undefined, search: search || undefined, page, per_page: 100,
    }),
    placeholderData: keepPreviousData,
  })

  const allJobs = query.data?.items ?? []
  const counts = countByStatus(allJobs)
  const jobs = status ? allJobs.filter((j) => j.status === status) : allJobs
  const groups = groupJobs(jobs, grouping)
  const showGroupRows = grouping !== 'none'
  const showTripColumn = grouping !== 'trip'
  const showCustomerColumn = grouping !== 'customer'
  const columnCount = 6 + (showTripColumn ? 1 : 0) + (showCustomerColumn ? 2 : 0)

  const toggle = (key: string) => setCollapsed((prev) => {
    const next = new Set(prev)
    if (next.has(key)) next.delete(key)
    else next.add(key)
    return next
  })

  const chip = (value: string, label: string, count: number) => (
    <button key={value || 'all'} type="button" onClick={() => setStatus(value)} aria-pressed={status === value}
      className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium ring-1 ring-inset transition-colors ${status === value
        ? 'bg-brand-600 text-white ring-brand-600'
        : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50'}`}>
      {label}<span className={`tabular-nums ${status === value ? 'text-white/80' : 'text-slate-400'}`}>{count}</span>
    </button>
  )

  return (
    <>
      <TableTitle actions={(
        <div className="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs font-medium" role="group" aria-label="Group jobs by">
          <span className="px-2 py-1 text-slate-500">Group by</span>
          {GROUPINGS.map((g) => (
            <button key={g.value} type="button" onClick={() => setGrouping(g.value)} aria-pressed={grouping === g.value}
              className={`rounded-md px-2.5 py-1 transition ${grouping === g.value ? 'bg-white text-brand-700 shadow-xs ring-1 ring-slate-200' : 'text-slate-500 hover:text-slate-800'}`}>
              {g.label}
            </button>
          ))}
        </div>
      )}>
        All jobs for {fmtDate(date)}
      </TableTitle>

      <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3">
        <input className={inputCls} style={{ width: 260 }} placeholder="Search invoice or customer" value={search}
          onChange={(e) => { setSearch(e.target.value); setPage(1) }} aria-label="Search jobs" />
        <div className="flex flex-wrap gap-1.5">
          {chip('', 'All', allJobs.length)}
          {Object.entries(counts).map(([value, count]) => chip(value, statusLabel(value), count))}
        </div>
      </div>

      {query.isLoading ? <Loading /> : (
        <div className={`${tableScrollCls} transition-opacity ${query.isPlaceholderData ? 'opacity-60' : ''}`} aria-busy={query.isFetching}>
          <table className="w-full text-sm">
            <thead className={stickyHeadCls}>
              <tr>
                {/* Short columns fit their content (w-px); the customer name (or, without it, the invoice) takes the spare width. */}
                <th className={`${thCls} ${showCustomerColumn ? 'w-px' : ''}`}>Invoice</th>
                {showCustomerColumn && <th className={thCls}>Customer</th>}
                {showCustomerColumn && <th className={`${thCls} w-px`}>Zone</th>}
                <th className={`${thCls} w-px`}>Type</th>
                <th className={`${thCls} w-px`}>Status</th>
                <th className={`${thNumCls} w-px`}>Attempt</th>
                <th className={`${thNumCls} w-px`}>Cartons</th>
                <th className={`${thNumCls} w-px`}>Weight</th>
                {showTripColumn && <th className={`${thCls} w-px`}>Trip</th>}
              </tr>
            </thead>
            {groups.map((group) => {
              const isCollapsed = collapsed.has(group.key)
              const unassigned = grouping === 'trip' && group.trip === null
              return (
                <tbody key={group.key}>
                  {showGroupRows && (
                    <tr className={`border-t border-slate-200 ${unassigned ? 'bg-orange-50' : 'bg-slate-50/80'}`}>
                      <td colSpan={columnCount} className="px-4 py-0 first:pl-5">
                        <button type="button" onClick={() => toggle(group.key)} aria-expanded={!isCollapsed}
                          className="flex w-full flex-wrap items-center gap-x-3 gap-y-1 py-2.5 text-left">
                          <Icon name="chevronDown" className={`h-4 w-4 shrink-0 text-slate-400 transition-transform ${isCollapsed ? '-rotate-90' : ''}`} />
                          {group.trip?.truck && <span className="font-semibold text-slate-900">🚚 {group.trip.truck.plate_no}</span>}
                          <span className={unassigned ? 'font-semibold text-orange-800' : group.trip?.truck ? 'text-slate-600' : 'font-semibold text-slate-900'}>{group.title}</span>
                          {group.trip && <span className="text-slate-600">{group.trip.driver?.name ?? 'No driver'}</span>}
                          {group.trip?.status && <Badge value={group.trip.status}>{statusLabel(group.trip.status)}</Badge>}
                          <span className="ml-auto text-xs tabular-nums text-slate-500">
                            {group.jobs.length} job{group.jobs.length === 1 ? '' : 's'} · {num(group.cartons, 1)} ctn · {num(group.kg, 1)} kg
                          </span>
                        </button>
                      </td>
                    </tr>
                  )}
                  {!isCollapsed && group.jobs.map((job) => (
                    <tr key={job.id} className={`${rowCls} hover:bg-slate-50/60`}>
                      <td className={`${jobCell} ${showGroupRows ? 'pl-11!' : ''}`}>
                        <span className="font-medium tabular-nums text-slate-900">{job.invoice?.invoice_no ?? '—'}</span>
                      </td>
                      {showCustomerColumn && <td className={`${jobCell} min-w-40 max-w-0 truncate`} title={job.invoice?.customer?.name}>{job.invoice?.customer?.name ?? '—'}</td>}
                      {showCustomerColumn && <td className={`${jobCell} text-center`}>{job.invoice?.address?.zone?.name ?? '—'}</td>}
                      <td className={`${jobCell} text-center`}><Badge value={job.delivery_type} /></td>
                      <td className={`${jobCell} text-center`}><Badge value={job.status}>{statusLabel(job.status)}</Badge></td>
                      <td className={`${jobNumCell} text-center! ${job.attempt_no > 1 ? 'font-semibold text-amber-700' : 'text-slate-400'}`}>{job.attempt_no ?? 1}</td>
                      <td className={jobNumCell}>{num(job.total_cartons, 1)} ctn</td>
                      <td className={jobNumCell}>{num(job.total_kg, 1)} kg</td>
                      {showTripColumn && (
                        <td className={`${jobCell} text-center`}>
                          {job.trip
                            ? <Link className="text-brand-700 hover:underline" to={`/app/trips?trip=${job.trip.id}`}>{job.trip.trip_no}</Link>
                            : <span className="text-orange-700">Not on a trip</span>}
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              )
            })}
            {jobs.length === 0 && (
              <tbody><tr><td className={tdCls} colSpan={columnCount}><Empty text={allJobs.length ? 'No jobs with this status.' : 'No jobs scheduled for this date.'} /></td></tr></tbody>
            )}
          </table>
        </div>
      )}
      {(query.data?.meta?.last_page ?? 1) > 1 && <Pagination meta={query.data?.meta} onPage={setPage} />}
    </>
  )
}
