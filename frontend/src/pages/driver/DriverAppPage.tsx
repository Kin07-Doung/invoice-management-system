import { useEffect, useState, type FormEvent } from 'react'
import { Icon } from '../../components/Icon'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, apiErrorMessage, ensureCsrf, fetchList, getDriverToken, setDriverToken } from '../../lib/api'
import { compressPhoto } from '../../lib/driverMedia'
import { useLiveLocation } from '../../lib/liveLocation'
import { enqueueAction, flushQueue, formDataToFields, isOfflineError, onQueueChange, pendingActions } from '../../lib/offlineQueue'
import { BrandLogo, BrandTile } from '../../components/Brand'
import SignaturePad from '../../components/SignaturePad'
import { Badge, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading, money, num } from '../../components/ui'

/** Stable fallback so the trip-selection effect does not re-run every render while loading. */
const NO_TRIPS: any[] = []

interface GeoPoint { lat: number; lng: number }

function getPosition(): Promise<GeoPoint | null> {
  return new Promise((resolve) => {
    if (!('geolocation' in navigator)) { resolve(null); return }
    navigator.geolocation.getCurrentPosition(
      (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
      () => resolve(null),
      { enableHighAccuracy: true, timeout: 8000 },
    )
  })
}

function newIdempotencyKey(): string {
  if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) return crypto.randomUUID()
  return `driver-${Date.now()}-${Math.random().toString(36).slice(2)}`
}

/** Image from an authenticated API path (the driver app uses a Bearer token, which <img> cannot send). */
function AuthImage({ path, alt, className }: { path: string; alt: string; className: string }) {
  const [src, setSrc] = useState<string | null>(null)
  useEffect(() => {
    let objectUrl: string | null = null
    let cancelled = false
    api.get(path, { responseType: 'blob' })
      .then((res) => {
        if (cancelled) return
        objectUrl = URL.createObjectURL(res.data)
        setSrc(objectUrl)
      })
      .catch(() => { /* offline or removed: show nothing */ })
    return () => {
      cancelled = true
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [path])
  return src ? <img src={src} alt={alt} className={className} /> : <span className={`${className} inline-block animate-pulse bg-slate-100`} />
}

function linesFor(job: any): Array<{ product_id: number; name: string; qty: number }> {
  // An invoice is split into one job per type (F/C/N); each truck only carries its own type's lines.
  return (job?.invoice?.lines ?? []).filter((l: any) => l.delivery_type === job.delivery_type).map((l: any) => ({
    product_id: Number(l.product_id ?? l.product?.id ?? 0),
    name: l.product?.name ?? l.product?.item_code ?? 'Product',
    qty: Number(l.qty ?? 0),
  }))
}

export default function DriverAppPage() {
  const queryClient = useQueryClient()
  const [token, setToken] = useState<string | null>(() => getDriverToken())
  const [driverUser, setDriverUser] = useState<any>(null)
  const [identifier, setIdentifier] = useState('')
  const [password, setPassword] = useState('')
  const [loginError, setLoginError] = useState('')
  const [loginBusy, setLoginBusy] = useState(false)
  const [selectedTripId, setSelectedTripId] = useState<number | null>(null)

  useEffect(() => {
    if (!token) return
    let cancelled = false
    api.get('/api/v1/me')
      .then((res) => { if (!cancelled) setDriverUser(res.data.data) })
      .catch(() => {
        if (!cancelled) { setDriverToken(null); setToken(null) }
      })
    return () => { cancelled = true }
  }, [token])

  const tripsQuery = useQuery({
    queryKey: ['driver-trips-today', token],
    queryFn: () => fetchList<any>('/api/v1/driver/trips/today'),
    enabled: Boolean(token),
  })

  // Offline queue: count waiting actions, and sync on load, when back online and every 30 s.
  const [pendingCount, setPendingCount] = useState(0)
  const [online, setOnline] = useState(() => navigator.onLine)
  const [syncMessage, setSyncMessage] = useState('')
  useEffect(() => {
    if (!token) return
    const refreshCount = () => { void pendingActions().then((items) => setPendingCount(items.length)).catch(() => {}) }
    const sync = async () => {
      const { synced, rejected } = await flushQueue()
      if (rejected.length > 0) setSyncMessage(`Not accepted by the server, please redo: ${rejected.join(' · ')}`)
      else if (synced > 0) setSyncMessage(`${synced} saved action(s) synced.`)
      if (synced > 0 || rejected.length > 0) void queryClient.invalidateQueries({ queryKey: ['driver-trips-today'] })
    }
    const goOnline = () => { setOnline(true); void sync() }
    const goOffline = () => setOnline(false)
    refreshCount()
    void sync()
    const unsubscribe = onQueueChange(refreshCount)
    window.addEventListener('online', goOnline)
    window.addEventListener('offline', goOffline)
    const timer = window.setInterval(() => { void sync() }, 30_000)
    return () => {
      unsubscribe()
      window.removeEventListener('online', goOnline)
      window.removeEventListener('offline', goOffline)
      window.clearInterval(timer)
    }
  }, [token, queryClient])

  const trips = tripsQuery.data?.items ?? NO_TRIPS
  useEffect(() => {
    if (selectedTripId === null && trips.length > 0) setSelectedTripId(trips[0].id)
    if (selectedTripId !== null && trips.length > 0 && !trips.some((tr: any) => tr.id === selectedTripId)) {
      setSelectedTripId(trips[0].id)
    }
  }, [trips, selectedTripId])

  const selectedTrip = trips.find((tr: any) => tr.id === selectedTripId) ?? null
  // Share the phone's position with the office map while one of today's trips is on the road.
  const onRoadTripId: number | null = trips.find((tr: any) => tr.status === 'ON_ROAD')?.id ?? null
  const locationState = useLiveLocation(token ? onRoadTripId : null)

  const onLogin = async (e: FormEvent) => {
    e.preventDefault()
    setLoginBusy(true)
    setLoginError('')
    try {
      await ensureCsrf()
      const res = await api.post('/api/v1/driver/login', { identifier: identifier.trim(), password })
      const { token: newToken, user } = res.data.data
      setDriverToken(newToken)
      setToken(newToken)
      setDriverUser(user)
      void queryClient.invalidateQueries({ queryKey: ['driver-trips-today'] })
    } catch (err) {
      setLoginError(apiErrorMessage(err))
    } finally {
      setLoginBusy(false)
    }
  }

  const onLogout = async () => {
    try { await api.post('/api/v1/logout') } catch { /* token may already be invalid */ }
    setDriverToken(null)
    setToken(null)
    setDriverUser(null)
    setSelectedTripId(null)
  }

  if (!token) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-linear-to-br from-brand-900 via-brand-800 to-brand-950 p-4">
        <Card className="relative w-full max-w-md overflow-hidden p-6 pt-8">
          <div className="absolute inset-x-0 top-0 h-1.5 bg-linear-to-r from-brand-600 via-brand-600 to-leaf-500" />
          <div className="flex flex-col items-center text-center">
            <BrandLogo className="h-20 w-auto" />
            <h1 className="mt-4 text-xl font-bold text-brand-800">CKB Driver</h1>
            <p className="mt-1 text-sm text-slate-500">Sign in with your driver phone/email and password.</p>
          </div>
          <form className="mt-6 space-y-4" onSubmit={onLogin}>
            <div>
              <label className={labelCls} htmlFor="driver-id">Phone or email</label>
              <input id="driver-id" className={inputCls} value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" required />
            </div>
            <div>
              <label className={labelCls} htmlFor="driver-pass">Password</label>
              <input id="driver-pass" type="password" className={inputCls} value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
            </div>
            {loginError && <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{loginError}</div>}
            <button type="submit" className={`${btnPrimary} w-full`} disabled={loginBusy}><Icon name="login" className="h-4 w-4 shrink-0" />{loginBusy ? 'Signing in…' : 'Sign in'}</button>
          </form>
          {import.meta.env.DEV && <p className="mt-4 text-xs text-slate-400">Local demo: driver1@ckb.local / password</p>}
        </Card>
      </div>
    )
  }

  return (
    <div className="mx-auto min-h-screen w-full max-w-3xl bg-slate-50 p-3 pb-10 sm:p-4">
      <header className="sticky top-0 z-10 -mx-3 mb-4 border-b-4 border-leaf-500 bg-brand-900 px-4 py-3 text-white shadow-md sm:-mx-4">
        <div className="flex items-center justify-between gap-3">
          <div className="flex min-w-0 items-center gap-3">
            <BrandTile size="sm" />
            <div className="min-w-0">
              <p className="text-lg font-bold leading-tight">CKB Driver</p>
              <p className="truncate text-xs text-brand-200">{driverUser?.name ?? 'Driver'} · Today&apos;s trips</p>
            </div>
          </div>
          <div className="flex shrink-0 gap-2">
            <button className="inline-flex items-center gap-1.5 rounded-md bg-white/10 px-3 py-2 text-sm hover:bg-white/20" onClick={() => void queryClient.invalidateQueries({ queryKey: ['driver-trips-today'] })}><Icon name="refresh" className="h-4 w-4 shrink-0" />Refresh</button>
            <button className="inline-flex items-center gap-1.5 rounded-md bg-white/10 px-3 py-2 text-sm hover:bg-white/20" onClick={onLogout}><Icon name="logout" className="h-4 w-4 shrink-0" />Log out</button>
          </div>
        </div>
      </header>

      {(!online || pendingCount > 0) && (
        <div className={`mb-3 rounded-lg px-3 py-2 text-sm ${online ? 'bg-amber-50 text-amber-800' : 'bg-slate-800 text-white'}`} role="status">
          {online ? 'Back online — syncing' : 'No signal — you can keep working; actions are saved on this phone'}
          {pendingCount > 0 && ` · ${pendingCount} action(s) waiting to sync`}
        </div>
      )}
      {syncMessage && (
        <div className="mb-3 flex items-start justify-between gap-2 rounded-lg bg-leaf-50 px-3 py-2 text-sm text-leaf-800">
          <span>{syncMessage}</span>
          <button className="inline-flex items-center gap-1 text-xs font-medium" onClick={() => setSyncMessage('')}><Icon name="close" className="h-3.5 w-3.5 shrink-0" />Dismiss</button>
        </div>
      )}
      <ErrorBox error={tripsQuery.error} />
      {tripsQuery.isLoading ? <Loading label="Loading today's trips…" /> : trips.length === 0 ? (
        <Card className="p-4"><Empty text="No trips assigned to you today. Approved trips will appear here." /></Card>
      ) : (
        <>
          {locationState === 'sharing' && (
            <p className="mb-3 rounded-lg bg-leaf-50 px-3 py-2 text-xs text-leaf-800 ring-1 ring-leaf-200">📍 Sharing your location with the office while the trip is on the road. Keep this app open.</p>
          )}
          {(locationState === 'denied' || locationState === 'unavailable') && (
            <p className="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-amber-200">
              {locationState === 'denied'
                ? '📍 Location is blocked. Allow location for this app in your phone/browser settings so the office can see your truck on the map.'
                : '📍 Cannot get your location. Turn on GPS so the office can see your truck on the map.'}
            </p>
          )}
          <div className="mb-4 flex gap-2 overflow-x-auto pb-1">
            {trips.map((trip: any) => (
              <button
                key={trip.id}
                onClick={() => setSelectedTripId(trip.id)}
                className={`min-w-44 rounded-xl border p-3 text-left shadow-sm ${selectedTripId === trip.id ? 'border-brand-500 bg-brand-50 ring-1 ring-brand-500' : 'border-slate-200 bg-white'}`}
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="font-semibold">{trip.trip_no}</span>
                  <Badge value={trip.delivery_type} />
                </span>
                <span className="mt-1 block text-xs text-slate-500">{trip.truck?.plate_no ?? ''} · {trip.stops?.length ?? trip.stops_count ?? 0} stop(s)</span>
                <span className="mt-1 block"><Badge value={trip.status} /></span>
              </button>
            ))}
          </div>

          {selectedTrip && (
            <TripRunner
              key={selectedTrip.id}
              trip={selectedTrip}
              onChanged={() => void queryClient.invalidateQueries({ queryKey: ['driver-trips-today', token] })}
            />
          )}
        </>
      )}
    </div>
  )
}

function TripRunner({ trip, onChanged }: { trip: any; onChanged: () => void }) {
  const [temp, setTemp] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const startTrip = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      await api.post(`/api/v1/driver/trips/${trip.id}/start`, {
        temp_at_loading: temp === '' ? null : Number(temp),
      })
      onChanged()
    } catch (err) {
      setError(apiErrorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const canStart = ['APPROVED', 'LOADING'].includes(trip.status)

  return (
    <div className="space-y-4">
      <Card className="p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="text-lg font-bold">{trip.trip_no}</h2>
            <p className="text-sm text-slate-500">{trip.truck?.plate_no ?? '—'} · {trip.truck?.truck_type ?? ''} · {num(trip.planned_cartons, 1)} cartons</p>
          </div>
          <Badge value={trip.status} />
        </div>
        {trip.temp_at_loading !== null && trip.temp_at_loading !== undefined && (
          <p className="mt-1 text-xs text-slate-500">Temperature at loading: {num(trip.temp_at_loading, 1)}°C</p>
        )}
        {canStart && (
          <form className="mt-3 flex flex-wrap items-end gap-2" onSubmit={startTrip}>
            <div>
              <label className={labelCls} htmlFor={`temp-${trip.id}`}>Temp at loading (°C)</label>
              <input id={`temp-${trip.id}`} className={inputCls} style={{ width: 150 }} type="number" step="any" min={-40} max={40} value={temp} onChange={(e) => setTemp(e.target.value)} placeholder="e.g. -18" />
            </div>
            <button type="submit" className={btnPrimary} disabled={busy}><Icon name="play" className="h-4 w-4 shrink-0" />{busy ? 'Starting…' : 'Start trip'}</button>
          </form>
        )}
        <ErrorBox error={error ? new Error(error) : null} />
      </Card>

      {(['COMPLETED', 'CLOSED'].includes(trip.status)) && <TripSummary trip={trip} />}

      {(trip.stops ?? []).map((stop: any) => (
        <StopCard key={`${stop.id}-${stop.status}`} stop={stop} tripStatus={trip.status} onChanged={onChanged} />
      ))}
      {(trip.stops ?? []).length === 0 && <Card className="p-4"><Empty text="This trip has no stops." /></Card>}
    </div>
  )
}

/** End-of-trip summary: stops done/failed, cash to hand over, signed invoices to return to the office. */
function TripSummary({ trip }: { trip: any }) {
  const stops: any[] = trip.stops ?? []
  const done = stops.filter((s) => s.status === 'DONE').length
  const failed = stops.filter((s) => s.status === 'FAILED').length
  const cashByMethod: Record<string, number> = {}
  for (const stop of stops) {
    for (const c of stop.cash_collections ?? []) cashByMethod[c.method] = (cashByMethod[c.method] ?? 0) + Number(c.amount)
  }
  const cashTotal = Object.values(cashByMethod).reduce((a, b) => a + b, 0)
  const invoicesToReturn = new Map<number, string>()
  for (const stop of stops) {
    for (const job of stop.jobs ?? []) {
      if (['DELIVERED', 'PARTIAL'].includes(job.status) && job.invoice) invoicesToReturn.set(job.invoice.id, job.invoice.invoice_no)
    }
  }

  return (
    <Card className="border-leaf-200 bg-leaf-50 p-4">
      <h3 className="font-bold text-leaf-800">Trip finished — summary</h3>
      <div className="mt-3 grid grid-cols-3 gap-2 text-center">
        <div className="rounded-lg bg-white p-2"><p className="text-2xl font-bold text-leaf-700">{done}</p><p className="text-xs text-slate-500">Stops done</p></div>
        <div className="rounded-lg bg-white p-2"><p className="text-2xl font-bold text-red-600">{failed}</p><p className="text-xs text-slate-500">Stops failed</p></div>
        <div className="rounded-lg bg-white p-2"><p className="text-2xl font-bold text-brand-700">{money(cashTotal)}</p><p className="text-xs text-slate-500">Cash collected</p></div>
      </div>
      {Object.keys(cashByMethod).length > 1 && (
        <p className="mt-2 text-xs text-slate-600">{Object.entries(cashByMethod).map(([m, v]) => `${m} ${money(v)}`).join(' · ')}</p>
      )}
      <p className="mt-3 text-sm font-medium text-slate-700">Signed invoices to return to the office ({invoicesToReturn.size})</p>
      <p className="text-sm text-slate-600">{[...invoicesToReturn.values()].join(', ') || '—'}</p>
      <p className="mt-2 text-xs text-slate-500">Hand the cash and signed invoice copies to accounting.</p>
    </Card>
  )
}

interface JobResultState { result: string; returned: Record<number, string>; reason: string }

function StopCard({ stop, tripStatus, onChanged }: { stop: any; tripStatus: string; onChanged: () => void }) {
  const jobs: any[] = stop.jobs ?? []
  const done = ['DONE', 'FAILED'].includes(stop.status)

  const [results, setResults] = useState<Record<number, JobResultState>>(() => {
    const initial: Record<number, JobResultState> = {}
    for (const job of jobs) initial[job.id] = { result: 'DELIVERED', returned: {}, reason: '' }
    return initial
  })
  const [cash, setCash] = useState<Record<number, { amount: string; method: string; reference: string }>>(() => {
    const initial: Record<number, { amount: string; method: string; reference: string }> = {}
    for (const job of jobs) {
      const inv = job.invoice
      if (inv && inv.payment_terms === 'COD' && !(inv.id in initial)) {
        initial[inv.id] = { amount: '', method: 'CASH', reference: '' }
      }
    }
    return initial
  })
  const [receiverName, setReceiverName] = useState('')
  const [failureReason, setFailureReason] = useState('')
  const [notes, setNotes] = useState('')
  const [photos, setPhotos] = useState<File[]>([])
  const [signature, setSignature] = useState<Blob | null>(null)
  const [queued, setQueued] = useState(false)
  const [gps, setGps] = useState<GeoPoint | null>(stop.gps_lat ? { lat: Number(stop.gps_lat), lng: Number(stop.gps_lng) } : null)
  const [busy, setBusy] = useState('')
  const [error, setError] = useState('')
  const [savedMessage, setSavedMessage] = useState('')
  const [idempotencyKey, setIdempotencyKey] = useState(newIdempotencyKey)

  const captureGps = async () => {
    const pos = await getPosition()
    if (pos) setGps(pos)
    else setError('Could not get GPS location. You can still complete the stop without GPS.')
    return pos
  }

  const arrive = async () => {
    setBusy('arrive')
    setError('')
    try {
      const pos = gps ?? (await getPosition())
      if (pos) setGps(pos)
      const form = new FormData()
      if (pos) {
        form.append('gps_lat', String(pos.lat))
        form.append('gps_lng', String(pos.lng))
      }
      try {
        await api.post(`/api/v1/driver/stops/${stop.id}/arrive`, form)
        setSavedMessage('Arrival recorded.')
        onChanged()
      } catch (err) {
        if (!isOfflineError(err)) throw err
        await enqueueAction({
          url: `/api/v1/driver/stops/${stop.id}/arrive`, idempotencyKey: newIdempotencyKey(),
          label: `Arrive stop #${stop.stop_sequence}`, stopId: stop.id, fields: formDataToFields(form),
        })
        setSavedMessage('No signal — arrival saved on this phone and will sync automatically.')
      }
    } catch (err) {
      setError(apiErrorMessage(err))
    } finally {
      setBusy('')
    }
  }

  const setResult = (jobId: number, patch: Partial<JobResultState>) =>
    setResults((prev) => ({ ...prev, [jobId]: { ...(prev[jobId] ?? { result: 'DELIVERED', returned: {}, reason: '' }), ...patch } }))

  const setCashField = (invoiceId: number, field: 'amount' | 'method' | 'reference', value: string) =>
    setCash((prev) => ({ ...prev, [invoiceId]: { ...(prev[invoiceId] ?? { amount: '', method: 'CASH', reference: '' }), [field]: value } }))

  const editable = !done && !queued && tripStatus === 'ON_ROAD'
  const customerPhone: string | null = stop.customer?.phone ?? null
  const anyFailed = Object.values(results).some((r) => r.result === 'FAILED')
  const anyPartial = Object.values(results).some((r) => r.result === 'PARTIAL')

  const complete = async (e: FormEvent) => {
    e.preventDefault()
    setBusy('complete')
    setError('')
    setSavedMessage('')
    const form = new FormData()
    try {
      const pos = gps ?? (await getPosition())
      if (pos) setGps(pos)

      const resultsPayload = jobs.map((job: any) => {
        const state = results[job.id] ?? { result: 'DELIVERED', returned: {}, reason: '' }
        const lines = linesFor(job)
        const accepted = lines.map((l) => ({
          product_id: l.product_id,
          qty: Math.max(0, l.qty - Number(state.returned[l.product_id] ?? 0)),
        }))
        const returned = lines
          .filter((l) => Number(state.returned[l.product_id] ?? 0) > 0)
          .map((l) => ({ product_id: l.product_id, qty: Number(state.returned[l.product_id]) }))
        return {
          job_id: job.id,
          result: state.result,
          return_reason: state.reason || undefined,
          accepted_qty: accepted,
          returned_qty: returned,
        }
      })
      form.append('results', JSON.stringify(resultsPayload))

      const cashPayload = Object.entries(cash)
        .filter(([, v]) => Number(v.amount) > 0)
        .map(([invoiceId, v]) => ({
          invoice_id: Number(invoiceId),
          amount: Number(v.amount),
          method: v.method,
          reference: v.reference || undefined,
        }))
      if (cashPayload.length > 0) form.append('invoice_cash', JSON.stringify(cashPayload))

      if (receiverName.trim()) form.append('receiver_name', receiverName.trim())
      if (anyFailed && failureReason.trim()) form.append('failure_reason', failureReason.trim())
      if (notes.trim()) form.append('notes', notes.trim())
      if (pos) {
        form.append('gps_lat', String(pos.lat))
        form.append('gps_lng', String(pos.lng))
      }
      for (const photo of photos) {
        const small = await compressPhoto(photo) // ≤ 300 KB before upload (slow mobile data)
        form.append('photos[]', small, small.name)
      }
      if (signature) form.append('signature', signature, 'signature.png')

      await api.post(`/api/v1/driver/stops/${stop.id}/complete`, form, {
        headers: { 'Idempotency-Key': idempotencyKey },
      })
      setIdempotencyKey(newIdempotencyKey())
      setSavedMessage('Stop completed. Thank you!')
      onChanged()
    } catch (err) {
      if (isOfflineError(err)) {
        // No signal: keep the whole stop (incl. photos/signature) on the phone; sync replays it
        // with the same Idempotency-Key, so a late duplicate can never double-record cash.
        try {
          await enqueueAction({
            url: `/api/v1/driver/stops/${stop.id}/complete`, idempotencyKey,
            label: `Complete stop #${stop.stop_sequence}`, stopId: stop.id, fields: formDataToFields(form),
          })
          setIdempotencyKey(newIdempotencyKey())
          setQueued(true)
          setSavedMessage('No signal — stop saved on this phone and will sync automatically.')
          return
        } catch { /* storage unavailable: fall through to the retry message */ }
      }
      setError(`${apiErrorMessage(err)} — your entries are kept; tap Complete again to retry safely.`)
    } finally {
      setBusy('')
    }
  }

  const mapsUrl = stop.address?.lat !== null && stop.address?.lat !== undefined && stop.address?.lng !== null && stop.address?.lng !== undefined
    ? `https://www.google.com/maps?q=${stop.address.lat},${stop.address.lng}`
    : null

  return (
    <Card className="p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h3 className="font-bold">Stop #{stop.stop_sequence} — {stop.customer?.name ?? 'Customer'}</h3>
          <p className="text-sm text-slate-500">{stop.address?.address_text ?? ''}</p>
          <p className="text-xs text-slate-400">
            {stop.address?.zone?.name ?? ''}
            {stop.address?.receiving_start ? ` · Receiving ${String(stop.address.receiving_start).slice(0, 5)}–${String(stop.address.receiving_end ?? '').slice(0, 5)}` : ''}
            {stop.arrived_at ? ` · Arrived ${new Date(stop.arrived_at).toLocaleTimeString()}` : ''}
          </p>
        </div>
        <Badge value={stop.status} />
      </div>

      <div className="mt-2 flex flex-wrap gap-2">
        {mapsUrl && <a className={btnSecondary} href={mapsUrl} target="_blank" rel="noreferrer"><Icon name="mapPin" className="h-4 w-4 shrink-0" />Open in Maps</a>}
        {customerPhone && <a className={btnSecondary} href={`tel:${customerPhone.replace(/[^\d+]/g, '')}`}><Icon name="call" className="h-4 w-4 shrink-0" />Call {customerPhone}</a>}
        {!done && stop.status === 'PENDING' && tripStatus === 'ON_ROAD' && (
          <button type="button" className={btnPrimary} disabled={busy !== ''} onClick={arrive}><Icon name="mapPin" className="h-4 w-4 shrink-0" />{busy === 'arrive' ? 'Recording…' : 'I arrived'}</button>
        )}
        {!done && (
          <button type="button" className={btnSecondary} disabled={busy !== ''} onClick={captureGps}><Icon name="locate" className="h-4 w-4 shrink-0" />Capture GPS</button>
        )}
      </div>
      {gps && <p className="mt-1 text-xs text-slate-400">GPS: {gps.lat.toFixed(6)}, {gps.lng.toFixed(6)}</p>}
      {savedMessage && <p className="mt-2 rounded bg-leaf-50 px-3 py-2 text-sm text-leaf-800">{savedMessage}</p>}
      {error && <p className="mt-2 rounded bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{error}</p>}

      <div className="mt-3 space-y-3">
        {jobs.map((job: any) => {
          const state = results[job.id] ?? { result: 'DELIVERED', returned: {} as Record<number, string>, reason: '' }
          const lines = linesFor(job)
          return (
            <div key={job.id} className="rounded-lg border border-slate-200 p-3">
              <div className="flex flex-wrap items-center gap-2">
                <Badge value={job.delivery_type} />
                <span className="font-medium">{job.invoice?.invoice_no}</span>
                <span className="text-sm text-slate-500">{money(job.invoice?.amount)} · {job.invoice?.payment_terms}</span>
                <Badge value={job.status} />
              </div>
              <div className="mt-1 space-y-0.5 text-sm text-slate-600">
                {lines.map((l) => (
                  <p key={l.product_id}>{l.name} × {num(l.qty, 2)}</p>
                ))}
                {lines.length === 0 && <p className="text-slate-400">{num(job.total_cartons, 1)} cartons · {num(job.total_kg, 2)} kg</p>}
              </div>

              {editable && (
                <>
                  <div className="mt-2 grid grid-cols-3 gap-1" role="group" aria-label={`Result for ${job.invoice?.invoice_no}`}>
                    {(['DELIVERED', 'PARTIAL', 'FAILED'] as const).map((r) => (
                      <button
                        key={r}
                        type="button"
                        onClick={() => setResult(job.id, { result: r })}
                        className={`rounded-md px-2 py-2 text-sm font-medium ${state.result === r
                          ? r === 'DELIVERED' ? 'bg-emerald-600 text-white' : r === 'PARTIAL' ? 'bg-amber-500 text-white' : 'bg-red-600 text-white'
                          : 'border border-slate-300 bg-white text-slate-700'}`}
                      >{r}</button>
                    ))}
                  </div>

                  {(state.result === 'PARTIAL' || state.result === 'FAILED') && (
                    <div className="mt-3 space-y-2 rounded bg-slate-50 p-2">
                      <p className="text-xs font-medium text-slate-600">Quantity returned to warehouse</p>
                      {lines.map((l) => (
                        <label key={l.product_id} className="flex items-center justify-between gap-2 text-sm">
                          <span>{l.name} (ordered {num(l.qty, 2)})</span>
                          <input
                            className={inputCls}
                            style={{ width: 110 }}
                            type="number"
                            min={0}
                            step="any"
                            value={state.returned[l.product_id] ?? ''}
                            onChange={(e) => setResult(job.id, { returned: { ...state.returned, [l.product_id]: e.target.value } })}
                            placeholder="0"
                          />
                        </label>
                      ))}
                      <div>
                        <label className={labelCls}>Return reason</label>
                        <select className={inputCls} value={state.reason} onChange={(e) => setResult(job.id, { reason: e.target.value })}>
                          <option value="">— Select reason —</option>
                          <option value="MELTED">Melted</option>
                          <option value="WARM">Warm / temperature</option>
                          <option value="DAMAGED">Damaged</option>
                          <option value="WRONG_ITEM">Wrong item</option>
                          <option value="REFUSED">Refused by customer</option>
                          <option value="OTHER">Other</option>
                        </select>
                      </div>
                    </div>
                  )}
                </>
              )}
            </div>
          )
        })}
      </div>

      {Object.keys(cash).length > 0 && editable && (
        <div className="mt-3 rounded-lg border border-slate-200 p-3">
          <h4 className="mb-2 text-sm font-semibold">Cash collected (COD)</h4>
          <div className="space-y-2">
            {Object.entries(cash).map(([invoiceId, v]) => {
              const inv = jobs.find((j: any) => j.invoice?.id === Number(invoiceId))?.invoice
              return (
                <div key={invoiceId} className="grid gap-2 sm:grid-cols-4">
                  <p className="text-sm"><span className="font-medium">{inv?.invoice_no}</span> <span className="text-slate-400">due {money(inv?.amount)}</span></p>
                  <input className={inputCls} inputMode="decimal" placeholder="Amount received" value={v.amount} onChange={(e) => setCashField(Number(invoiceId), 'amount', e.target.value)} />
                  <select className={inputCls} value={v.method} onChange={(e) => setCashField(Number(invoiceId), 'method', e.target.value)}>
                    <option value="CASH">Cash</option><option value="ABA">ABA</option><option value="BANK">Bank</option><option value="OTHER">Other</option>
                  </select>
                  <input className={inputCls} placeholder="Reference (optional)" value={v.reference} onChange={(e) => setCashField(Number(invoiceId), 'reference', e.target.value)} />
                </div>
              )
            })}
          </div>
        </div>
      )}

      {!done && tripStatus !== 'ON_ROAD' && (
        <p className="mt-3 text-sm text-slate-500">Start the trip above before recording this stop.</p>
      )}
      {editable && (
        <form className="mt-3 space-y-3" onSubmit={complete}>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className={labelCls}>Receiver name</label>
              <input className={inputCls} value={receiverName} onChange={(e) => setReceiverName(e.target.value)} placeholder="Who received the goods" />
            </div>
            {anyFailed && (
              <div>
                <label className={labelCls}>Failure reason</label>
                <input className={inputCls} list={`failure-reasons-${stop.id}`} value={failureReason} onChange={(e) => setFailureReason(e.target.value)} placeholder="Choose or type a reason" />
                <datalist id={`failure-reasons-${stop.id}`}>
                  {['Shop closed', 'Customer refused', 'No one to receive', 'Wrong address', 'Customer has no cash', 'Ordered by mistake', 'Truck problem / late'].map((r) => <option key={r} value={r} />)}
                </datalist>
              </div>
            )}
          </div>
          {(anyPartial || anyFailed) && (
            <p className="text-xs text-slate-500">Failed jobs are automatically rescheduled to the next working day and the dispatcher/salesperson are alerted.</p>
          )}
          <div>
            <label className={labelCls}>Notes</label>
            <input className={inputCls} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className={labelCls}>Delivery photos</label>
              <input
                className={inputCls}
                type="file"
                accept="image/*"
                capture="environment"
                multiple
                onChange={(e) => setPhotos(Array.from(e.target.files ?? []))}
              />
              {photos.length > 0 && <p className="mt-1 text-xs text-slate-400">{photos.length} photo(s) selected</p>}
            </div>
            <div>
              <label className={labelCls}>Receiver signature</label>
              <SignaturePad onChange={setSignature} disabled={busy !== ''} />
            </div>
          </div>
          <button type="submit" className={`${btnPrimary} w-full py-3`} disabled={busy !== ''}>
            <Icon name="check" className="h-4 w-4 shrink-0" />{busy === 'complete' ? 'Saving…' : 'Complete stop'}
          </button>
        </form>
      )}

      {done && (stop.signature_url || (stop.photo_urls ?? []).length > 0) && (
        <div className="mt-3 flex flex-wrap gap-2">
          {stop.signature_url && (
            <AuthImage path={stop.signature_url} alt="Receiver signature" className="h-24 w-40 rounded border border-slate-200 bg-white object-contain" />
          )}
          {(stop.photo_urls ?? []).map((url: string, i: number) => (
            <AuthImage key={url} path={url} alt={`Delivery proof ${i + 1}`} className="h-24 w-24 rounded border border-slate-200 object-cover" />
          ))}
        </div>
      )}
      {done && stop.receiver_name && <p className="mt-2 text-xs text-slate-500">Received by: {stop.receiver_name}</p>}
    </Card>
  )
}
