import { fixRange, shiftDay } from '../lib/dates'
import { Icon } from './Icon'
import { todayLocal } from './ui'

const arrowCls = 'flex h-9 w-8 items-center justify-center text-slate-500 hover:bg-slate-50 hover:text-slate-800 disabled:opacity-40'

/** One-day date filter: ‹ previous day · date · next day › and a Today button. Always shows a date. */
export function DateFilter({ value, onChange, label = 'Date', allowEmpty = false }: {
  value: string; onChange: (date: string) => void; label?: string; allowEmpty?: boolean
}) {
  const today = todayLocal()
  const day = value || today
  return (
    <div className="flex items-center gap-2">
      <div className="flex h-9 items-center overflow-hidden rounded-lg border border-slate-300 bg-white shadow-xs focus-within:border-brand-500 focus-within:ring-4 focus-within:ring-brand-500/15">
        <button type="button" className={`${arrowCls} border-r border-slate-200`} onClick={() => onChange(shiftDay(day, -1))} aria-label="Previous day">
          <Icon name="chevronLeft" className="h-4 w-4" />
        </button>
        <span className="flex items-center gap-1.5 px-2">
          <Icon name="calendar" className="h-4 w-4 text-slate-400" />
          <input
            type="date" aria-label={label} value={value} required={!allowEmpty}
            onChange={(e) => onChange(e.target.value || (allowEmpty ? '' : today))}
            className={`w-[7.5rem] border-0 bg-transparent p-0 text-sm focus:outline-none ${value ? 'text-slate-800' : 'text-slate-400'}`}
          />
        </span>
        <button type="button" className={`${arrowCls} border-l border-slate-200`} onClick={() => onChange(shiftDay(day, 1))} aria-label="Next day">
          <Icon name="chevronRight" className="h-4 w-4" />
        </button>
      </div>
      {value !== today && (
        <button type="button" className="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 shadow-xs hover:bg-slate-50" onClick={() => onChange(today)}>
          <Icon name="calendar" className="h-4 w-4 shrink-0" />Today
        </button>
      )}
    </div>
  )
}

const PRESETS: Array<{ label: string; range: (today: string) => [string, string] }> = [
  { label: 'Today', range: (t) => [t, t] },
  { label: 'Last 7 days', range: (t) => [shiftDay(t, -6), t] },
  { label: 'This month', range: (t) => [`${t.slice(0, 8)}01`, t] },
]

/**
 * From–to date filter for pages that list a period. Starts on today, is never empty and covers
 * at most 31 days, so a page never loads months of data at once.
 */
export function DateRangeFilter({ from, to, onChange, presets = false }: {
  from: string; to: string; onChange: (from: string, to: string) => void; presets?: boolean
}) {
  const today = todayLocal()
  const set = (f: string, t: string, changed: 'from' | 'to') => { const r = fixRange(f, t, changed, today); onChange(r.from, r.to) }
  const inputCls = 'w-[7.25rem] border-0 bg-transparent p-0 text-sm text-slate-800 focus:outline-none'
  return (
    <div className="flex flex-wrap items-center gap-2">
      <div className="flex h-9 shrink-0 items-center rounded-lg border border-slate-300 bg-white px-2 shadow-xs focus-within:border-brand-500 focus-within:ring-4 focus-within:ring-brand-500/15">
        <Icon name="calendar" className="mr-1.5 h-4 w-4 text-slate-400" />
        <input type="date" required className={inputCls} value={from} max={today} onChange={(e) => set(e.target.value, to, 'from')} aria-label="From date" />
        <span className="px-1 text-sm text-slate-400">–</span>
        <input type="date" required className={inputCls} value={to} onChange={(e) => set(from, e.target.value, 'to')} aria-label="To date" />
      </div>
      {presets ? PRESETS.map((p) => {
        const [f, t] = p.range(today)
        const active = from === f && to === t
        return (
          <button key={p.label} type="button" onClick={() => onChange(f, t)} aria-pressed={active}
            className={`h-9 shrink-0 whitespace-nowrap rounded-lg px-3 text-sm font-medium ring-1 ring-inset ${active ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-700 ring-slate-300 hover:bg-slate-50'}`}>
            {p.label}
          </button>
        )
      }) : (from !== today || to !== today) && (
        <button type="button" className="inline-flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 shadow-xs hover:bg-slate-50" onClick={() => onChange(today, today)}>
          <Icon name="calendar" className="h-4 w-4 shrink-0" />Today
        </button>
      )}
    </div>
  )
}
