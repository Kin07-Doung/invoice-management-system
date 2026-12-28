import { Fragment, useState } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { api, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { statusLabel } from '../../lib/jobGroups'
import { useAuth } from '../../context/AuthContext'
import { DateFilter } from '../../components/DateFilter'
import { Badge, btnDanger, btnPrimary, btnRow, btnRowPrimary, btnSecondary, Card, DELIVERY_TYPE_LABELS, Empty, ErrorBox, fmtDate, inputCls, labelCls, Loading, LoadMeter, Modal, money, num, PageHeader, Pagination, rowClickCls, rowSelectedCls, subCls, tdCls, tdNumCls, thCls, thNumCls, todayLocal } from '../../components/ui'

const TRIP_STATUSES = ['', 'PLANNED', 'APPROVED', 'LOADING', 'ON_ROAD', 'COMPLETED', 'CLOSED', 'CANCELLED']

const pct = (value: number | null | undefined) => (value === null || value === undefined ? '—' : `${num(value, 1)}%`)

/** Select options, always including the trip's own truck/driver (the list may be unavailable to this role). */
const withCurrent = (items: any[] | undefined, current: any): any[] =>
  !current || items?.some((item) => item.id === current.id) ? items ?? [] : [current, ...(items ?? [])]

const ACTION_DONE = {
  approve: 'Trip approved.', cancel: 'Trip cancelled.', picked: 'Trip marked as picked.', loaded: 'Trip marked as loaded.',
}

export default function TripsPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [params, setParams] = useSearchParams()

  const [page, setPage] = useState(1)
  const [date, setDate] = useState(todayLocal())
  const [status, setStatus] = useState('')
  const [type, setType] = useState('')
  // The open trip lives in the URL (?trip=ID) so links from Planning and the back button work.
  const selectedId = Number(params.get('trip')) || null
  const [truckId, setTruckId] = useState('')
  const [driverId, setDriverId] = useState('')
  const [notes, setNotes] = useState('')

  const listQuery = useQuery({
    queryKey: ['trips-office', page, date, status, type],
    queryFn: () => fetchList<any>('/api/v1/trips', {
      page, date: date || undefined, status: status || undefined, type: type || undefined,
    }),
  })

  const detailQuery = useQuery({
    queryKey: ['trip-detail', selectedId],
    queryFn: () => fetchOne<any>(`/api/v1/trips/${selectedId}`),
    enabled: selectedId !== null,
  })

  const trucksQuery = useQuery({ queryKey: ['trucks-lookup'], queryFn: () => fetchList<any>('/api/v1/trucks', { per_page: 100 }), enabled: can('master.view') })
  const driversQuery = useQuery({ queryKey: ['drivers-lookup'], queryFn: () => fetchList<any>('/api/v1/drivers', { per_page: 100 }), enabled: can('master.view') })
  const allTripsQuery = useQuery({ queryKey: ['trips-move-targets'], queryFn: () => fetchList<any>('/api/v1/trips', { per_page: 100 }) })

  const trip = detailQuery.data
  // Fill the edit fields once each time a different trip is opened.
  const [filledTripId, setFilledTripId] = useState<number | null>(null)
  if (trip && trip.id !== filledTripId) {
    setFilledTripId(trip.id)
    setTruckId(String(trip.truck_id ?? ''))
    setDriverId(String(trip.driver_id ?? ''))
    setNotes(trip.notes ?? '')
  }

  const invalidate = () => {
    void queryClient.invalidateQueries({ queryKey: ['trips-office'] })
    void queryClient.invalidateQueries({ queryKey: ['trip-detail', selectedId] })
    void queryClient.invalidateQueries({ queryKey: ['trips-move-targets'] })
    void queryClient.invalidateQueries({ queryKey: ['planning-trips'] })
  }

  const updateMutation = useMutation({
    mutationFn: () => api.patch(`/api/v1/trips/${selectedId}`, {
      truck_id: truckId ? Number(truckId) : null,
      driver_id: driverId ? Number(driverId) : null,
      notes: notes || null,
    }),
    onSuccess: () => { toast.success('Trip updated.'); invalidate() },
  })

  const actionMutation = useMutation({
    mutationFn: async (action: 'approve' | 'cancel' | 'picked' | 'loaded') =>
      (await api.post(`/api/v1/trips/${selectedId}/${action}`)).data.data,
    onSuccess: (_data, action) => { toast.success(ACTION_DONE[action]); invalidate() },
  })

  const moveStopMutation = useMutation({
    mutationFn: async ({ stopId, toTripId }: { stopId: number; toTripId: number }) =>
      (await api.post(`/api/v1/trips/${selectedId}/stops/${stopId}/move`, { to_trip_id: toTripId })).data.data,
    onSuccess: () => { toast.success('Stop moved.'); invalidate() },
  })

  const moveJobMutation = useMutation({
    mutationFn: async ({ stopId, jobId, toTripId }: { stopId: number; jobId: number; toTripId: number }) =>
      (await api.post(`/api/v1/trips/${selectedId}/stops/${stopId}/move-job`, { job_id: jobId, to_trip_id: toTripId })).data.data,
    onSuccess: () => { toast.success('Job moved.'); invalidate() },
  })

  const openTrip = (id: number) => {
    updateMutation.reset()
    actionMutation.reset()
    moveStopMutation.reset()
    moveJobMutation.reset()
    setParams({ trip: String(id) })
  }

  // Moves are only allowed into PLANNED trips of the same day (the API enforces this too).
  const moveTargets = (allTripsQuery.data?.items ?? []).filter((tr: any) => tr.id !== selectedId && tr.status === 'PLANNED' && tr.trip_date === trip?.trip_date)

  return (
    <div>
      <PageHeader
        title={t('nav.trips')}
        subtitle="Check each trip, change the truck or driver if needed, approve it for loading and print the papers for the warehouse."
        actions={(
          <>
            <DateFilter value={date} onChange={(d) => { setDate(d); setPage(1) }} label="Trip date" />
            <select className={inputCls} style={{ width: 150 }} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
              <option value="">All lanes</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Dry</option>
            </select>
            <select className={inputCls} style={{ width: 170 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
              {TRIP_STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All statuses' : statusLabel(s)}</option>)}
            </select>
          </>
        )}
      />

      <Card className="mb-6">
        {listQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Vehicle</th><th className={thCls}>Trip</th><th className={thCls}>Date</th><th className={thCls}>Type</th><th className={thCls}>Driver</th><th className={thNumCls}>Stops</th><th className={thNumCls}>Cartons vs capacity</th><th className={thNumCls}>Weight vs capacity</th><th className={thCls}>Status</th></tr></thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((tr: any) => (
                  <tr key={tr.id} onClick={() => openTrip(tr.id)} className={`${rowClickCls} ${selectedId === tr.id ? rowSelectedCls : ''}`}>
                    <td className={tdCls}><span className="inline-flex items-center gap-1.5 font-semibold text-slate-900"><Icon name="truck" className="h-4 w-4 shrink-0 text-slate-400" />{tr.truck?.plate_no ?? '—'}</span></td>
                    <td className={tdCls}>{tr.trip_no}</td>
                    <td className={`${tdCls} whitespace-nowrap`}>{fmtDate(tr.trip_date)}</td>
                    <td className={tdCls}><Badge value={tr.delivery_type} /></td>
                    <td className={tdCls}>{tr.driver?.name ?? '—'}</td>
                    <td className={tdNumCls}>{tr.stops_count ?? '—'}</td>
                    <td className={tdNumCls}><LoadMeter used={tr.planned_cartons} capacity={tr.capacity_cartons} label={`${num(tr.planned_cartons, 1)} / ${num(tr.capacity_cartons)} ctn`} /></td>
                    <td className={tdNumCls}><LoadMeter used={tr.planned_kg} capacity={tr.capacity_kg} label={`${num(tr.planned_kg, 2)} / ${num(tr.capacity_kg, 2)} kg`} /></td>
                    <td className={tdCls}><Badge value={tr.status} /></td>
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={9}><Empty text="No trips match. Run planning first." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={trip ? <>{trip.truck?.plate_no ? `🚚 ${trip.truck.plate_no} · ` : ''}{trip.trip_no} <Badge value={trip.delivery_type} /> <Badge value={trip.status} /></> : 'Trip'}
          subtitle={trip && (
            <>
              <p>{fmtDate(trip.trip_date)} · {trip.stops?.length ?? 0} stop(s) · {num(trip.planned_cartons, 1)} cartons · {num(trip.planned_kg, 2)} kg</p>
              <p className="text-xs text-slate-400">Truck capacity used: cartons {pct(trip.cartons_pct)} · kg {pct(trip.kg_pct)}</p>
            </>
          )}
          closeOnBackdrop={false}
          onClose={() => setParams({}, { replace: true })}
        >
          <ErrorBox error={updateMutation.error ?? actionMutation.error ?? moveStopMutation.error ?? moveJobMutation.error} />
          {detailQuery.isLoading ? <Loading /> : trip ? (
            <>
              <div className="grid gap-3 rounded-lg border border-slate-200 p-3 md:grid-cols-4">
                <div>
                  <label className={labelCls}>Truck</label>
                  <select className={inputCls} value={truckId} onChange={(e) => setTruckId(e.target.value)} disabled={!can('planning.manage')}>
                    <option value="">— none —</option>
                    {withCurrent(trucksQuery.data?.items, trip.truck).map((tr: any) => <option key={tr.id} value={tr.id}>{tr.plate_no} ({tr.truck_type})</option>)}
                  </select>
                </div>
                <div>
                  <label className={labelCls}>Driver</label>
                  <select className={inputCls} value={driverId} onChange={(e) => setDriverId(e.target.value)} disabled={!can('planning.manage')}>
                    <option value="">— none —</option>
                    {withCurrent(driversQuery.data?.items, trip.driver).map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}
                  </select>
                </div>
                <div className="md:col-span-2">
                  <label className={labelCls}>Notes</label>
                  <input className={inputCls} value={notes} onChange={(e) => setNotes(e.target.value)} disabled={!can('planning.manage')} />
                </div>
                <div className="flex flex-wrap items-end gap-2 md:col-span-4">
                  {can('planning.manage') && <button className={btnSecondary} disabled={updateMutation.isPending} onClick={() => updateMutation.mutate()}><Icon name="save" className="h-4 w-4 shrink-0" />Save assignment</button>}
                  {can('planning.manage') && trip.status === 'PLANNED' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('approve')}><Icon name="check" className="h-4 w-4 shrink-0" />Approve trip</button>}
                  {can('warehouse.manage') && trip.status === 'APPROVED' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('picked')}><Icon name="package" className="h-4 w-4 shrink-0" />Mark picked</button>}
                  {can('warehouse.manage') && trip.status === 'LOADING' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('loaded')}><Icon name="truck" className="h-4 w-4 shrink-0" />Mark loaded</button>}
                  {can('planning.manage') && ['PLANNED', 'APPROVED'].includes(trip.status) && (
                    <button className={btnDanger} disabled={actionMutation.isPending} onClick={() => { if (window.confirm('Cancel this trip? Its jobs return to the plannable pool.')) actionMutation.mutate('cancel') }}><Icon name="xCircle" className="h-4 w-4 shrink-0" />Cancel trip</button>
                  )}
                </div>
              </div>

              <div className="mt-6 flex items-baseline justify-between gap-2">
                <h3 className="text-base font-bold text-slate-900">Stops <span className="font-medium text-slate-500">({trip.stops?.length ?? 0})</span></h3>
                <span className="text-[13px] text-slate-500">In delivery order</span>
              </div>
              <div className="mt-3 space-y-4">
                {(trip.stops ?? []).map((stop: any) => (
                  <StopCard
                    key={stop.id}
                    stop={stop}
                    canMove={can('planning.manage')}
                    targets={moveTargets}
                    moving={moveJobMutation.isPending || moveStopMutation.isPending}
                    onMoveJob={(jobId, toTripId) => moveJobMutation.mutate({ stopId: stop.id, jobId, toTripId })}
                    onMoveStop={(toTripId) => moveStopMutation.mutate({ stopId: stop.id, toTripId })}
                  />
                ))}
                {(trip.stops ?? []).length === 0 && <Empty text="This trip has no stops." />}
              </div>
            </>
          ) : <Empty text="Trip not found." />}
        </Modal>
      )}
    </div>
  )
}

const tripOption = (tr: any) => [tr.trip_no, DELIVERY_TYPE_LABELS[tr.delivery_type] ?? tr.delivery_type, tr.truck?.plate_no].filter(Boolean).join(' · ')

/** One stop: customer header with totals, then its invoices as a table. */
function StopCard({ stop, canMove, targets, moving, onMoveJob, onMoveStop }: {
  stop: any; canMove: boolean; targets: any[]; moving: boolean
  onMoveJob: (jobId: number, toTripId: number) => void; onMoveStop: (toTripId: number) => void
}) {
  const jobs: any[] = stop.jobs ?? []
  const cartons = jobs.reduce((sum, j) => sum + Number(j.total_cartons || 0), 0)
  const kg = jobs.reduce((sum, j) => sum + Number(j.total_kg || 0), 0)
  const amount = jobs.reduce((sum, j) => sum + Number(j.invoice?.amount || 0), 0)
  const address = [stop.address?.zone?.name, stop.address?.address_text].filter(Boolean).join(' · ')
  const [movingJobId, setMovingJobId] = useState<number | null>(null)
  const columns = canMove ? 7 : 6

  return (
    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div className="flex flex-wrap items-start gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-600 text-sm font-bold text-white">{stop.stop_sequence}</span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <p className="text-base font-bold text-slate-900">{stop.customer?.name ?? 'Customer'}</p>
            <Badge value={stop.status}>{statusLabel(stop.status)}</Badge>
          </div>
          {address && <p className={subCls}>{address}</p>}
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <p className="text-[13px] text-slate-600">
            <strong className="text-slate-900">{jobs.length}</strong> invoice{jobs.length === 1 ? '' : 's'} · {num(cartons, 1)} ctn · {num(kg, 2)} kg · <strong className="text-slate-900">{money(amount)}</strong>
          </p>
          {canMove && <MovePicker label="Move whole stop" targets={targets} disabled={moving} onMove={onMoveStop} />}
        </div>
      </div>
      {jobs.length > 0 ? (
        <div className="overflow-x-auto">
          <table className="w-full min-w-170 table-fixed">
            <colgroup>
              <col />
              <col className="w-28" />
              <col className="w-36" />
              <col className="w-24" />
              <col className="w-28" />
              <col className="w-28" />
              {canMove && <col className="w-28" />}
            </colgroup>
            <thead>
              <tr>
                <th className={thCls}>Invoice</th>
                <th className={thCls}>Type</th>
                <th className={thCls}>Status</th>
                <th className={thNumCls}>Cartons</th>
                <th className={thNumCls}>Weight</th>
                <th className={thNumCls}>Amount</th>
                {canMove && <th className={thCls}><span className="sr-only">Move</span></th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {jobs.map((job: any) => (
                <Fragment key={job.id}>
                  <tr className={movingJobId === job.id ? 'bg-brand-50/60' : 'hover:bg-slate-50/70'}>
                    <td className={`${tdCls} truncate font-semibold text-slate-900`}>{job.invoice?.invoice_no ?? '—'}</td>
                    <td className={tdCls}><Badge value={job.delivery_type} /></td>
                    <td className={tdCls}><Badge value={job.status}>{statusLabel(job.status)}</Badge></td>
                    <td className={tdNumCls}>{num(job.total_cartons, 1)}</td>
                    <td className={tdNumCls}>{num(job.total_kg, 2)} kg</td>
                    <td className={`${tdNumCls} font-semibold text-slate-900`}>{money(job.invoice?.amount)}</td>
                    {canMove && (
                      <td className={`${tdCls} text-right`}>
                        <button
                          type="button" className={btnRow}
                          disabled={moving || targets.length === 0 || movingJobId === job.id}
                          title={targets.length === 0 ? 'No other trip to move to' : undefined}
                          onClick={() => setMovingJobId(job.id)}
                        ><Icon name="arrowRight" className="h-4 w-4 shrink-0" />Move</button>
                      </td>
                    )}
                  </tr>
                  {movingJobId === job.id && (
                    <tr className="bg-brand-50/60">
                      <td colSpan={columns} className="px-5 pb-3 pt-0">
                        <div className="flex flex-wrap items-center justify-end gap-2 text-sm text-slate-700">
                          <span>Move <strong className="text-slate-900">{job.invoice?.invoice_no}</strong> to</span>
                          <TripPicker
                            targets={targets} disabled={moving}
                            onMove={(toTripId) => { onMoveJob(job.id, toTripId); setMovingJobId(null) }}
                            onCancel={() => setMovingJobId(null)}
                          />
                        </div>
                      </td>
                    </tr>
                  )}
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      ) : <p className="px-4 py-3 text-sm text-slate-500">No invoices at this stop.</p>}
    </div>
  )
}

/** A small "Move" button; the trip picker only appears after it is clicked. */
function MovePicker({ label, targets, disabled, onMove }: { label: string; targets: any[]; disabled: boolean; onMove: (toTripId: number) => void }) {
  const [open, setOpen] = useState(false)
  if (!open) {
    return (
      <button type="button" className={btnRow} disabled={disabled || targets.length === 0} title={targets.length === 0 ? 'No other trip to move to' : undefined} onClick={() => setOpen(true)}>
        <Icon name="arrowRight" className="h-4 w-4 shrink-0" />{label}
      </button>
    )
  }
  return <TripPicker targets={targets} disabled={disabled} onMove={(toTripId) => { onMove(toTripId); setOpen(false) }} onCancel={() => setOpen(false)} />
}

/** Choose another trip, then confirm with Move. */
function TripPicker({ targets, disabled, onMove, onCancel }: { targets: any[]; disabled: boolean; onMove: (toTripId: number) => void; onCancel: () => void }) {
  const [toTripId, setToTripId] = useState('')
  return (
    <span className="inline-flex flex-wrap items-center justify-end gap-1.5">
      <select autoFocus className={`${inputCls} h-8 w-64! max-w-full py-1!`} value={toTripId} onChange={(e) => setToTripId(e.target.value)} aria-label="Move to which trip">
        <option value="">Choose a trip…</option>
        {targets.map((tr: any) => <option key={tr.id} value={tr.id}>{tripOption(tr)}</option>)}
      </select>
      <button type="button" className={btnRowPrimary} disabled={disabled || !toTripId} onClick={() => onMove(Number(toTripId))}><Icon name="arrowRight" className="h-4 w-4 shrink-0" />Move</button>
      <button type="button" className={btnRow} onClick={onCancel}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>
    </span>
  )
}
