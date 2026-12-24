import { useEffect, useState } from 'react'
import { api } from './api'

/** How often the driver app sends its position while a trip is on the road. */
export const LOCATION_SEND_MS = 45_000

export type LiveLocationState = 'off' | 'sharing' | 'denied' | 'unavailable'

/**
 * While `tripId` is set (a trip on the road), watch the phone's GPS and send the latest position
 * to the office map: right away, then at most once every LOCATION_SEND_MS. Browsers pause GPS when
 * the app is in the background, so the office sees the last position and how old it is.
 * A failed send (offline) is skipped; the next one carries a fresh position anyway.
 */
export function useLiveLocation(tripId: number | null): LiveLocationState {
  const [state, setState] = useState<LiveLocationState>('off')

  useEffect(() => {
    if (tripId === null) return
    if (!('geolocation' in navigator)) {
      queueMicrotask(() => setState('unavailable'))
      return
    }

    let lastSentAt = 0
    let latest: GeolocationPosition | null = null

    const send = (pos: GeolocationPosition) => {
      lastSentAt = Date.now()
      api.post(`/api/v1/driver/trips/${tripId}/location`, {
        lat: pos.coords.latitude,
        lng: pos.coords.longitude,
        accuracy: Number.isFinite(pos.coords.accuracy) ? Math.round(pos.coords.accuracy) : null,
      }).catch(() => { /* offline or trip finished: try again with the next position */ })
    }

    const watchId = navigator.geolocation.watchPosition(
      (pos) => {
        latest = pos
        setState('sharing')
        if (Date.now() - lastSentAt >= LOCATION_SEND_MS) send(pos)
      },
      (err) => setState(err.code === err.PERMISSION_DENIED ? 'denied' : 'unavailable'),
      { enableHighAccuracy: true, maximumAge: 15_000, timeout: 30_000 },
    )

    // The phone may not report movement while parked; still send a heartbeat with the last fix.
    const timer = window.setInterval(() => {
      if (latest && Date.now() - lastSentAt >= LOCATION_SEND_MS) send(latest)
    }, LOCATION_SEND_MS)

    return () => {
      navigator.geolocation.clearWatch(watchId)
      window.clearInterval(timer)
      setState('off')
    }
  }, [tripId])

  return tripId === null ? 'off' : state
}
