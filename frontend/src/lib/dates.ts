/** Date helpers for filters. Dates are plain "YYYY-MM-DD" strings in the user's local time. */

const parse = (iso: string): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso)
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}

const toIso = (d: Date): string =>
  `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

/** "2026-12-24" → "2026-12-25" for days = 1. */
export function shiftDay(iso: string, days: number): string {
  const d = parse(iso)
  if (!d) return iso
  d.setDate(d.getDate() + days)
  return toIso(d)
}

/** "2026-12-24" → "Thu, 24 Dec 2026". */
export function friendlyDay(iso: string): string {
  const d = parse(iso)
  return d ? d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : iso
}

/** Words for a from–to filter: one day, a range, one open end, or all dates. */
export function rangeLabel(from: string, to: string): string {
  if (from && to) return from === to ? friendlyDay(from) : `${friendlyDay(from)} – ${friendlyDay(to)}`
  if (from) return `from ${friendlyDay(from)}`
  if (to) return `up to ${friendlyDay(to)}`
  return 'all dates'
}

/** Whole days from one date to another (same day = 0). */
export function daysBetween(from: string, to: string): number {
  const a = parse(from)
  const b = parse(to)
  return a && b ? Math.round((b.getTime() - a.getTime()) / 86_400_000) : 0
}

/**
 * Keeps a from–to filter valid and small so pages stay fast: never empty (empty → today),
 * "to" never before "from", and at most `maxDays` days. `changed` says which end the user just set.
 */
export function fixRange(from: string, to: string, changed: 'from' | 'to', today: string, maxDays = 31): { from: string; to: string } {
  let f = from || today
  let t = to || today
  if (changed === 'from') {
    if (t < f) t = f
    if (daysBetween(f, t) >= maxDays) t = shiftDay(f, maxDays - 1)
  } else {
    if (f > t) f = t
    if (daysBetween(f, t) >= maxDays) f = shiftDay(t, -(maxDays - 1))
  }
  return { from: f, to: t }
}
