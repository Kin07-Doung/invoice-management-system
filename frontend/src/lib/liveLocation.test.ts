import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from './api'
import { LOCATION_SEND_MS, useLiveLocation } from './liveLocation'

type Success = (pos: GeolocationPosition) => void
type Failure = (err: GeolocationPositionError) => void

function position(lat: number, lng: number): GeolocationPosition {
  return { coords: { latitude: lat, longitude: lng, accuracy: 10 }, timestamp: Date.now() } as GeolocationPosition
}

describe('useLiveLocation', () => {
  let onPosition: Success
  let onError: Failure
  const clearWatch = vi.fn()

  beforeEach(() => {
    vi.useFakeTimers()
    clearWatch.mockReset()
    Object.defineProperty(navigator, 'geolocation', {
      configurable: true,
      value: {
        watchPosition: (ok: Success, fail: Failure) => { onPosition = ok; onError = fail; return 7 },
        clearWatch,
      },
    })
    vi.spyOn(api, 'post').mockResolvedValue({ data: { data: { recorded: true } } })
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
  })

  it('sends the first position at once, then at most once per interval', () => {
    const { result } = renderHook(() => useLiveLocation(5))

    act(() => onPosition(position(11.55, 104.91)))
    expect(result.current).toBe('sharing')
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post).toHaveBeenCalledWith('/api/v1/driver/trips/5/location', { lat: 11.55, lng: 104.91, accuracy: 10 })

    act(() => onPosition(position(11.56, 104.92)))
    expect(api.post).toHaveBeenCalledTimes(1)

    act(() => { vi.advanceTimersByTime(LOCATION_SEND_MS) })
    expect(api.post).toHaveBeenCalledTimes(2)
    expect(api.post).toHaveBeenLastCalledWith('/api/v1/driver/trips/5/location', { lat: 11.56, lng: 104.92, accuracy: 10 })
  })

  it('does nothing without a trip on the road and stops watching when the trip ends', () => {
    const { result, rerender } = renderHook(({ id }) => useLiveLocation(id), { initialProps: { id: null as number | null } })
    expect(result.current).toBe('off')
    expect(api.post).not.toHaveBeenCalled()

    rerender({ id: 3 })
    rerender({ id: null })
    expect(clearWatch).toHaveBeenCalledWith(7)
    expect(result.current).toBe('off')
  })

  it('reports blocked location permission', () => {
    const { result } = renderHook(() => useLiveLocation(5))
    act(() => onError({ code: 1, PERMISSION_DENIED: 1, POSITION_UNAVAILABLE: 2, TIMEOUT: 3, message: '' } as GeolocationPositionError))
    expect(result.current).toBe('denied')
  })
})
