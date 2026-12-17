/**
 * Idle tracking for the office login. The last real user action is kept in localStorage so all open
 * tabs share it and it survives closing the browser. The server enforces the same limit.
 */
const LAST_ACTIVITY_KEY = 'idms_last_activity'
const EXPIRED_EVENT = 'idms:session-expired'

let timeoutMinutes: number | null = null

/** Minutes allowed without activity, as reported by the server (null until it is known). */
export function setSessionTimeout(minutes: number): void {
  if (Number.isFinite(minutes) && minutes > 0) timeoutMinutes = minutes
}

/** Seconds since the last user action in any tab; null when nothing has been recorded yet. */
export function idleSeconds(now = Date.now()): number | null {
  const last = Number(localStorage.getItem(LAST_ACTIVITY_KEY))
  return last > 0 ? Math.max(0, Math.floor((now - last) / 1000)) : null
}

export function markActivity(now = Date.now()): void {
  localStorage.setItem(LAST_ACTIVITY_KEY, String(now))
}

export function isIdleExpired(now = Date.now()): boolean {
  const idle = idleSeconds(now)
  return timeoutMinutes !== null && idle !== null && idle >= timeoutMinutes * 60
}

export function notifySessionExpired(): void {
  window.dispatchEvent(new Event(EXPIRED_EVENT))
}

export function onSessionExpired(listener: () => void): () => void {
  window.addEventListener(EXPIRED_EVENT, listener)
  return () => window.removeEventListener(EXPIRED_EVENT, listener)
}

const ACTIVITY_EVENTS = ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart'] as const

/** Watch for user activity and call onExpired once the time limit has passed. Returns a stop function. */
export function watchIdle(onExpired: () => void): () => void {
  let lastMarked = 0
  const check = () => { if (isIdleExpired()) onExpired() }
  const onActivity = () => {
    // Waking a sleeping computer fires activity first: check the old time before overwriting it.
    if (isIdleExpired()) { onExpired(); return }
    if (Date.now() - lastMarked < 5_000) return
    lastMarked = Date.now()
    markActivity(lastMarked)
  }
  if (idleSeconds() === null) markActivity()
  for (const name of ACTIVITY_EVENTS) window.addEventListener(name, onActivity, { passive: true, capture: true })
  document.addEventListener('visibilitychange', check)
  const timer = window.setInterval(check, 10_000)
  return () => {
    for (const name of ACTIVITY_EVENTS) window.removeEventListener(name, onActivity, { capture: true })
    document.removeEventListener('visibilitychange', check)
    window.clearInterval(timer)
  }
}
