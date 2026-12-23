import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { api, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { useAuth } from '../../context/AuthContext'
import {
  Badge, btnDanger, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls,
  LoadMeter, Loading, Modal, money, num, PageHeader, Pagination, rowClickCls, rowSelectedCls, strongCls, subCls, tdCls, tdNumCls, thCls, thNumCls, todayLocal,
} from '../../components/ui'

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
  useEffect(() => {
    if (trip) {
      setTruckId(String(trip.truck_id ?? ''))
      setDriverId(String(trip.driver_id ?? ''))
      setNotes(trip.notes ?? '')
    }
  }, [trip?.id]) // eslint-disable-line react-hooks/exhaustive-deps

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
        subtitle="Review planned trips, adjust truck/driver, approve for loading, and print warehouse documents."
        actions={(
          <>
            <input type="date" className={inputCls} style={{ width: 170 }} value={date} onChange={(e) => { setDate(e.target.value); setPage(1) }} />
            <select className={inputCls} style={{ width: 150 }} value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
              <option value="">All lanes</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Dry</option>
            </select>
            <select className={inputCls} style={{ width: 170 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
              {TRIP_STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All statuses' : s.replaceAll('_', ' ')}</option>)}
            </select>
          </>
        )}
      />

      <Card className="mb-6">
        {listQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Trip</th><th className={thCls}>Type</th><th className={thCls}>Truck</th><th className={thCls}>Driver</th><th className={thNumCls}>Stops</th><th className={thNumCls}>Load vs capacity</th><th className={thCls}>Status</th></tr></thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((tr: any) => (
                  <tr key={tr.id} onClick={() => openTrip(tr.id)} className={`${rowClickCls} ${selectedId === tr.id ? rowSelectedCls : ''}`}>
                    <td className={tdCls}><span className={strongCls}>{tr.trip_no}</span><div className={subCls}>{tr.trip_date}</div></td>
                    <td className={tdCls}><Badge value={tr.delivery_type} /></td>
                    <td className={tdCls}>{tr.truck?.plate_no ?? '—'}<div className={subCls}>{tr.truck?.truck_type}</div></td>
                    <td className={tdCls}>{tr.driver?.name ?? '—'}</td>
                    <td className={tdNumCls}>{tr.stops_count ?? '—'}</td>
                    <td className={tdNumCls}><LoadMeter used={tr.planned_cartons} capacity={tr.capacity_cartons} label={`${num(tr.planned_cartons)} / ${num(tr.capacity_cartons)} ctn`} /><div className={subCls}>{num(tr.planned_kg, 2)} / {num(tr.capacity_kg, 2)} kg</div></td>
                    <td className={tdCls}><Badge value={tr.status} /></td>
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No trips match. Run planning first." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={trip ? <>{trip.trip_no} <Badge value={trip.delivery_type} /> <Badge value={trip.status} /></> : 'Trip'}
          subtitle={trip && (
            <>
              <p>{trip.trip_date} · {trip.stops?.length ?? 0} stop(s) · {num(trip.planned_cartons)} cartons · {num(trip.planned_kg, 2)} kg</p>
              <p className="text-xs text-slate-400">Truck capacity used: cartons {pct(trip.cartons_pct)} · kg {pct(trip.kg_pct)}</p>
            </>
          )}
          actions={trip && (
            <>
              <a className={btnSecondary} href={`/api/v1/trips/${trip.id}/trip-sheet.pdf`} target="_blank" rel="noreferrer">Trip sheet</a>
              <a className={btnSecondary} href={`/api/v1/trips/${trip.id}/pick-list.pdf`} target="_blank" rel="noreferrer">Pick list</a>
              <a className={btnSecondary} href={`/api/v1/trips/${trip.id}/loading-list.pdf`} target="_blank" rel="noreferrer">Loading list</a>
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
                  {can('planning.manage') && <button className={btnSecondary} disabled={updateMutation.isPending} onClick={() => updateMutation.mutate()}>Save assignment</button>}
                  {can('planning.manage') && trip.status === 'PLANNED' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('approve')}>Approve trip</button>}
                  {can('warehouse.manage') && trip.status === 'APPROVED' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('picked')}>Mark picked</button>}
                  {can('warehouse.manage') && trip.status === 'LOADING' && <button className={btnPrimary} disabled={actionMutation.isPending} onClick={() => actionMutation.mutate('loaded')}>Mark loaded</button>}
                  {can('planning.manage') && ['PLANNED', 'APPROVED'].includes(trip.status) && (
                    <button className={btnDanger} disabled={actionMutation.isPending} onClick={() => { if (window.confirm('Cancel this trip? Its jobs return to the plannable pool.')) actionMutation.mutate('cancel') }}>Cancel trip</button>
                  )}
                </div>
              </div>

              <h3 className="mt-6 font-semibold">Stops</h3>
              <div className="mt-2 space-y-3">
                {(trip.stops ?? []).map((stop: any) => (
                  <div key={stop.id} className="rounded-lg border border-slate-200 p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <p className="text-sm"><strong>#{stop.stop_sequence} {stop.customer?.name ?? 'Customer'}</strong> <Badge value={stop.status} /></p>
                      <span className="text-xs text-slate-500">{stop.address?.zone?.name ?? ''} · {stop.address?.address_text ?? ''}</span>
                    </div>
                    <div className="mt-2 space-y-1">
                      {(stop.jobs ?? []).map((job: any) => (
                        <div key={job.id} className="flex flex-wrap items-center gap-2 rounded bg-slate-50 px-2 py-1 text-sm">
                          <Badge value={job.delivery_type} />
                          <span>{job.invoice?.invoice_no}</span><Badge value={job.status} />
                          <span className="text-slate-500">{num(job.total_cartons)} ctn · {num(job.total_kg, 2)} kg · {money(job.invoice?.amount)}</span>
                          {can('planning.manage') && (
                            <MoveJobControls
                              targets={moveTargets}
                              disabled={moveJobMutation.isPending}
                              onMove={(toTripId) => moveJobMutation.mutate({ stopId: stop.id, jobId: job.id, toTripId })}
                            />
                          )}
                        </div>
                      ))}
                    </div>
                    {can('planning.manage') && (
                      <div className="mt-2">
                        <MoveStopControls
                          targets={moveTargets}
                          disabled={moveStopMutation.isPending}
                          onMove={(toTripId) => moveStopMutation.mutate({ stopId: stop.id, toTripId })}
                        />
                      </div>
                    )}
                  </div>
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

function MoveStopControls({ targets, disabled, onMove }: { targets: any[]; disabled: boolean; onMove: (toTripId: number) => void }) {
  const [toTripId, setToTripId] = useState('')
  return (
    <span className="flex flex-wrap items-center gap-2 text-sm">
      <span className="text-slate-500">Move whole stop to:</span>
      <select className={inputCls} style={{ width: 220 }} value={toTripId} onChange={(e) => setToTripId(e.target.value)}>
        <option value="">Select trip…</option>
        {targets.map((tr: any) => <option key={tr.id} value={tr.id}>{tr.trip_no} · {tr.delivery_type} · {tr.truck?.plate_no ?? ''}</option>)}
      </select>
      <button className={btnSecondary} disabled={disabled || !toTripId} onClick={() => onMove(Number(toTripId))}>Move stop</button>
    </span>
  )
}

function MoveJobControls({ targets, disabled, onMove }: { targets: any[]; disabled: boolean; onMove: (toTripId: number) => void }) {
  const [toTripId, setToTripId] = useState('')
  return (
    <span className="ml-auto flex items-center gap-1">
      <select className={inputCls} style={{ width: 170 }} value={toTripId} onChange={(e) => setToTripId(e.target.value)}>
        <option value="">Move to trip…</option>
        {targets.map((tr: any) => <option key={tr.id} value={tr.id}>{tr.trip_no} ({tr.delivery_type})</option>)}
      </select>
      <button className={btnSecondary} disabled={disabled || !toTripId} onClick={() => onMove(Number(toTripId))}>Move</button>
    </span>
  )
}
