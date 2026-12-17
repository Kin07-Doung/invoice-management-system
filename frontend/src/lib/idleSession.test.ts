import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { idleSeconds, markActivity, setSessionTimeout, watchIdle } from './idleSession'

describe('idle session', () => {
  let stop = () => {}
  beforeEach(() => {
    vi.useFakeTimers()
    localStorage.clear()
    setSessionTimeout(60)
    markActivity()
  })
  afterEach(() => {
    stop()
    vi.useRealTimers()
  })

  it('expires after the chosen time without activity', () => {
    const onExpired = vi.fn()
    stop = watchIdle(onExpired)
    vi.advanceTimersByTime(59 * 60_000)
    expect(onExpired).not.toHaveBeenCalled()
    vi.advanceTimersByTime(60_000)
    expect(onExpired).toHaveBeenCalled()
  })

  it('starts counting again after user activity', () => {
    const onExpired = vi.fn()
    stop = watchIdle(onExpired)
    vi.advanceTimersByTime(50 * 60_000)
    window.dispatchEvent(new Event('keydown'))
    expect(idleSeconds()).toBe(0)
    vi.advanceTimersByTime(50 * 60_000)
    expect(onExpired).not.toHaveBeenCalled()
  })

  it('does not let the first click after a long sleep revive the login', () => {
    const onExpired = vi.fn()
    stop = watchIdle(onExpired)
    vi.setSystemTime(Date.now() + 2 * 3_600_000)
    window.dispatchEvent(new Event('pointerdown'))
    expect(onExpired).toHaveBeenCalledOnce()
    expect(idleSeconds()).toBe(7200)
  })
})
