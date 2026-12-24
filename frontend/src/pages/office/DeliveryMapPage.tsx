import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Icon } from '../../components/Icon'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { api } from '../../lib/api'
import type { DeliveryMap, MapStop, MapTrip } from '../../lib/types'
import { DateFilter } from '../../components/DateFilter'
import { Badge, btnSecondary, Card, Empty, ErrorBox, inputCls, Loading, PageHeader, subCls, todayLocal, TRUCK_TYPE_OPTIONS } from '../../components/ui'

/** The map reloads on its own this often while the page is open. */
const REFRESH_MS = 30_000
/** A truck position older than this is shown as "not updating". */
const STALE_MINUTES = 5

/** One colour per trip so trucks can be told apart on the map. */
const TRIP_COLORS = ['#2563eb', '#dc2626', '#16a34a', '#9333ea', '#ea580c', '#0891b2', '#c026d3', '#65a30d', '#b45309', '#4f46e5', '#0d9488', '#be123c']

const STOP_FILL: Record<string, string> = { DONE: '#16a34a', FAILED: '#dc2626', ARRIVED: '#f59e0b' }

function escapeHtml(value: string | null | undefined): string {
  return (value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] as string)
}

function minutesAgo(iso: string | null | undefined): number | null {
  if (!iso) return null
  return Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000))
}

function agoText(iso: string | null | undefined): string {
  const m = minutesAgo(iso)
  if (m === null) return 'no position yet'
  if (m < 1) return 'just now'
  if (m < 60) return `${m} min ago`
  return `${Math.floor(m / 60)} h ${m % 60} min ago`
}

function timeText(iso: string | null | undefined): string {
  return iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '—'
}

/** What the truck is doing right now, in plain words. */
function tripActivity(trip: MapTrip): string {
  if (trip.status === 'COMPLETED' || trip.status === 'CLOSED') return 'Finished'
  if (trip.status !== 'ON_ROAD') return 'Not started'
  const next = trip.stops.find((s) => s.id === trip.next_stop_id)
  if (!next) return 'Returning'
  if (next.status === 'ARRIVED') return `At stop ${next.sequence}: ${next.customer_name ?? ''}`
  return `Going to stop ${next.sequence}: ${next.customer_name ?? ''}`
}

function stopIcon(stop: MapStop, color: string, isNext: boolean): L.DivIcon {
  const fill = STOP_FILL[stop.status] ?? '#ffffff'
  const text = STOP_FILL[stop.status] ? '#ffffff' : color
  const size = isNext ? 30 : 24
  const ring = isNext ? `box-shadow:0 0 0 4px ${color}55;` : ''
  return L.divIcon({
    className: '',
    iconSize: [size, size],
    iconAnchor: [size / 2, size / 2],
    html: `<div style="width:${size}px;height:${size}px;border-radius:9999px;background:${fill};border:3px solid ${color};color:${text};font:700 11px/1 system-ui,sans-serif;display:flex;align-items:center;justify-content:center;${ring}">${stop.sequence}</div>`,
  })
}

function truckIcon(trip: MapTrip, color: string): L.DivIcon {
  const stale = (minutesAgo(trip.last_location?.at) ?? 0) > STALE_MINUTES
  return L.divIcon({
    className: '',
    iconSize: [0, 0],
    html: `<div style="position:absolute;transform:translate(-50%,-100%);white-space:nowrap;padding:3px 8px;border-radius:8px;background:${stale ? '#64748b' : color};color:#fff;font:700 12px/1.3 system-ui,sans-serif;box-shadow:0 2px 6px rgba(0,0,0,.35);border:2px solid #fff">🚚 ${escapeHtml(trip.truck?.plate_no ?? trip.trip_no)}</div>`,
  })
}

const depotIcon = L.divIcon({
  className: '',
  iconSize: [28, 28],
  iconAnchor: [14, 14],
  html: '<div style="width:28px;height:28px;border-radius:6px;background:#0f172a;color:#fff;font-size:15px;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,.35)">🏭</div>',
})

function stopPopup(trip: MapTrip, stop: MapStop): string {
  const nav = stop.lat !== null && stop.lng !== null
    ? `<a href="https://www.google.com/maps/dir/?api=1&destination=${stop.lat},${stop.lng}" target="_blank" rel="noopener noreferrer">Open in Google Maps</a>`
    : ''
  return `<div style="min-width:200px"><b>Stop ${stop.sequence} · ${escapeHtml(stop.customer_name)}</b><br/>`
    + `<span style="color:#64748b">${escapeHtml(stop.branch_name)} ${escapeHtml(stop.address_text)}</span><br/>`
    + `Trip ${escapeHtml(trip.trip_no)} · <b>${escapeHtml(stop.status)}</b><br/>`
    + `Arrived ${timeText(stop.arrived_at)} · Completed ${timeText(stop.completed_at)}<br/>${nav}</div>`
}

function truckPopup(trip: MapTrip): string {
  return `<div style="min-width:200px"><b>${escapeHtml(trip.truck?.plate_no)} · ${escapeHtml(trip.truck?.truck_type_label)}</b><br/>`
    + `Driver: ${escapeHtml(trip.driver?.name ?? 'No driver')} ${trip.driver?.phone ? `(<a href="tel:${escapeHtml(trip.driver.phone)}">${escapeHtml(trip.driver.phone)}</a>)` : ''}<br/>`
    + `Trip ${escapeHtml(trip.trip_no)} · ${trip.stops_done}/${trip.stops_total} done${trip.stops_failed ? ` · ${trip.stops_failed} failed` : ''}<br/>`
    + `${escapeHtml(tripActivity(trip))}<br/><span style="color:#64748b">Position updated ${agoText(trip.last_location?.at)}</span></div>`
}

export default function DeliveryMapPage() {
  const { t } = useTranslation()
  const [date, setDate] = useState(todayLocal())
  const [truckType, setTruckType] = useState('')
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const query = useQuery({
    queryKey: ['delivery-map', date, truckType],
    queryFn: async () => (await api.get('/api/v1/delivery-map', { params: { date, truck_type: truckType || undefined } })).data.data as DeliveryMap,
    refetchInterval: REFRESH_MS,
  })
  const data = query.data
  const trips = useMemo(() => data?.trips ?? [], [data])
  const colorOf = useCallback(
    (tripId: number) => TRIP_COLORS[Math.max(0, trips.findIndex((x) => x.id === tripId)) % TRIP_COLORS.length],
    [trips],
  )

  const onRoad = trips.filter((x) => x.status === 'ON_ROAD').length
  const finished = trips.filter((x) => x.status === 'COMPLETED' || x.status === 'CLOSED').length

  return (
    <div>
      <PageHeader
        title={t('nav.map')}
        subtitle="Where every truck is now, the stop it is going to next, and all delivery stops for the day."
        actions={(
          <>
            <DateFilter value={date} onChange={(d) => { setDate(d); setSelectedId(null) }} label="Delivery date" />
            <select className={inputCls} style={{ width: 150 }} value={truckType} onChange={(e) => { setTruckType(e.target.value); setSelectedId(null) }} aria-label="Truck type">
              <option value="">All types</option>
              {TRUCK_TYPE_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </select>
            <button type="button" className={btnSecondary} onClick={() => void query.refetch()} disabled={query.isFetching}>
              <Icon name="refresh" className="h-4 w-4 shrink-0" />{query.isFetching ? 'Refreshing…' : 'Refresh'}
            </button>
          </>
        )}
      />
      <ErrorBox error={query.error} />

      <div className="grid gap-4 lg:grid-cols-[320px_1fr]">
        <Card className="flex max-h-[calc(100dvh-11rem)] min-h-[480px] flex-col overflow-hidden">
          <div className="border-b border-slate-100 px-4 py-3">
            <p className="text-sm font-semibold text-slate-900">{trips.length} trip(s) · {onRoad} on the road · {finished} finished</p>
            <p className={subCls}>Updates every {REFRESH_MS / 1000} s. Click a trip to zoom to it.</p>
          </div>
          {query.isLoading ? <Loading /> : (
            <ul className="flex-1 divide-y divide-slate-100 overflow-y-auto">
              {selectedId !== null && (
                <li><button type="button" className="flex w-full items-center gap-1 px-4 py-2 text-left text-xs font-medium text-brand-700 hover:bg-slate-50" onClick={() => setSelectedId(null)}><Icon name="chevronLeft" className="h-3.5 w-3.5 shrink-0" />Show all trips</button></li>
              )}
              {trips.map((trip) => {
                const stale = trip.status === 'ON_ROAD' && (minutesAgo(trip.last_location?.at) ?? Infinity) > STALE_MINUTES
                return (
                  <li key={trip.id}>
                    <button type="button" onClick={() => setSelectedId(trip.id === selectedId ? null : trip.id)}
                      className={`w-full px-4 py-3 text-left hover:bg-slate-50 ${trip.id === selectedId ? 'bg-brand-50' : ''}`}>
                      <div className="flex items-center justify-between gap-2">
                        <span className="flex min-w-0 items-center gap-2">
                          <span className="h-3 w-3 shrink-0 rounded-full" style={{ background: colorOf(trip.id) }} />
                          <span className="truncate font-semibold text-slate-900">{trip.truck?.plate_no ?? 'No truck'}</span>
                          {trip.truck && <Badge value={trip.truck.truck_type}>{trip.truck.truck_type_label}</Badge>}
                        </span>
                        <Badge value={trip.status} />
                      </div>
                      <p className={subCls}>{trip.trip_no} · {trip.driver?.name ?? 'No driver'}</p>
                      <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <div className="h-full rounded-full bg-leaf-500" style={{ width: `${trip.stops_total ? ((trip.stops_done + trip.stops_failed) / trip.stops_total) * 100 : 0}%` }} />
                      </div>
                      <p className="mt-1 text-xs text-slate-600">{trip.stops_done}/{trip.stops_total} delivered{trip.stops_failed ? ` · ${trip.stops_failed} failed` : ''}</p>
                      <p className="mt-0.5 truncate text-xs text-slate-700">{tripActivity(trip)}</p>
                      {trip.status === 'ON_ROAD' && (
                        <p className={`mt-0.5 text-xs ${stale ? 'font-medium text-amber-700' : 'text-slate-500'}`}>
                          {stale ? '⚠ Not updating · ' : ''}Position {agoText(trip.last_location?.at)}
                        </p>
                      )}
                    </button>
                  </li>
                )
              })}
              {trips.length === 0 && <li><Empty text="No trips for this date." /></li>}
            </ul>
          )}
        </Card>

        <Card className="relative h-[calc(100dvh-11rem)] min-h-[480px] overflow-hidden">
          <TripMap data={data} selectedId={selectedId} colorOf={colorOf} fitKey={`${date}|${truckType}`} />
          <MapLegend />
        </Card>
      </div>
      <p className="mt-2 text-xs text-slate-500">
        Truck positions come from the driver app while a trip is on the road and the app is open on the driver&apos;s phone.
        A grey truck label means its position is more than {STALE_MINUTES} minutes old. Trip details: <Link className="text-brand-700 hover:underline" to="/app/trips">Trips</Link>.
      </p>
    </div>
  )
}

/** Leaflet map, drawn imperatively. Keeps the user's zoom across refreshes; re-fits when the date/filter or selection changes. */
function TripMap({ data, selectedId, colorOf, fitKey }: {
  data: DeliveryMap | undefined
  selectedId: number | null
  colorOf: (tripId: number) => string
  fitKey: string
}) {
  const containerRef = useRef<HTMLDivElement>(null)
  const mapRef = useRef<L.Map | null>(null)
  const layerRef = useRef<L.LayerGroup | null>(null)
  const fittedRef = useRef<string>('')

  useEffect(() => {
    if (!containerRef.current || mapRef.current) return
    const map = L.map(containerRef.current, { zoomControl: true }).setView([11.5564, 104.9282], 12)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map)
    layerRef.current = L.layerGroup().addTo(map)
    mapRef.current = map
    const resize = new ResizeObserver(() => map.invalidateSize())
    resize.observe(containerRef.current)
    return () => {
      resize.disconnect()
      map.remove()
      mapRef.current = null
      layerRef.current = null
    }
  }, [])

  useEffect(() => {
    const map = mapRef.current
    const layer = layerRef.current
    if (!map || !layer || !data) return
    layer.clearLayers()

    const bounds = L.latLngBounds([])
    const depot = L.latLng(data.depot.lat, data.depot.lng)
    L.marker(depot, { icon: depotIcon, zIndexOffset: 500 }).bindPopup('<b>Warehouse</b><br/>Route start').addTo(layer)
    let selectedTruck: L.Marker | null = null

    for (const trip of data.trips) {
      const color = colorOf(trip.id)
      const dimmed = selectedId !== null && selectedId !== trip.id
      const opacity = dimmed ? 0.25 : 1
      const located = trip.stops.filter((s) => s.lat !== null && s.lng !== null)
      const tripBounds = selectedId === null || selectedId === trip.id

      // Planned route: warehouse → stops in delivery order.
      const route = [depot, ...located.map((s) => L.latLng(s.lat as number, s.lng as number))]
      if (route.length > 1) L.polyline(route, { color, weight: 2, opacity: 0.5 * opacity, dashArray: '6 6' }).addTo(layer)

      // Where the truck actually drove (GPS trail).
      if (trip.trail.length > 1) L.polyline(trip.trail, { color, weight: 4, opacity: 0.85 * opacity }).addTo(layer)

      for (const stop of located) {
        const point = L.latLng(stop.lat as number, stop.lng as number)
        L.marker(point, { icon: stopIcon(stop, color, stop.id === trip.next_stop_id), opacity, zIndexOffset: stop.id === trip.next_stop_id ? 300 : 0 })
          .bindPopup(stopPopup(trip, stop)).addTo(layer)
        if (tripBounds) bounds.extend(point)
      }

      if (trip.last_location && trip.status !== 'PLANNED') {
        const here = L.latLng(trip.last_location.lat, trip.last_location.lng)
        const next = trip.stops.find((s) => s.id === trip.next_stop_id)
        if (next && next.status === 'PENDING' && next.lat !== null && next.lng !== null) {
          L.polyline([here, L.latLng(next.lat, next.lng)], { color, weight: 3, opacity: opacity, dashArray: '2 8' }).addTo(layer)
        }
        const marker = L.marker(here, { icon: truckIcon(trip, color), opacity, zIndexOffset: 1000 }).bindPopup(truckPopup(trip)).addTo(layer)
        if (trip.id === selectedId) selectedTruck = marker
        if (tripBounds) bounds.extend(here)
      }
    }

    const key = `${fitKey}|${selectedId ?? 'all'}`
    if (fittedRef.current !== key) {
      fittedRef.current = key
      if (bounds.isValid()) map.fitBounds(bounds.pad(0.15), { maxZoom: 15 })
      else map.setView(depot, 12)
      selectedTruck?.openPopup()
    }
  }, [data, selectedId, colorOf, fitKey])

  return <div ref={containerRef} className="absolute inset-0 z-0" />
}

function MapLegend() {
  const dot = (bg: string, border = bg) => <span className="inline-block h-3 w-3 rounded-full" style={{ background: bg, border: `2px solid ${border}` }} />
  return (
    <div className="absolute bottom-3 left-3 z-[400] rounded-lg bg-white/95 px-3 py-2 text-xs text-slate-700 shadow ring-1 ring-slate-200">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span className="flex items-center gap-1">{dot('#16a34a')} Delivered</span>
        <span className="flex items-center gap-1">{dot('#f59e0b')} At stop</span>
        <span className="flex items-center gap-1">{dot('#ffffff', '#2563eb')} Waiting</span>
        <span className="flex items-center gap-1">{dot('#dc2626')} Failed</span>
      </div>
      <p className="mt-1 text-slate-500">Solid line = driven · dashed = planned · dotted = to next stop</p>
    </div>
  )
}
