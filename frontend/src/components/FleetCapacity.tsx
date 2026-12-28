import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useFleetSummary } from '../lib/fleet'
import type { FleetTypeSummary } from '../lib/types'
import { Badge, Card, ErrorBox, Loading, LoadMeter, num, subCls, TableTitle, fmtDate } from './ui'

const TYPE_ACCENT: Record<string, string> = {
  NORMAL: 'border-t-slate-400',
  FREEZER: 'border-t-sky-400',
  CHILL: 'border-t-violet-400',
}

/**
 * Fleet capacity for one date, by driver/truck type (Dry / Frozen / Chill):
 * cars on a trip vs idle, free drivers, and how full the planned trips are.
 */
export function FleetCapacity({ date }: { date: string }) {
  const query = useFleetSummary(date)
  const [open, setOpen] = useState<string | null>(null)
  const fleet = query.data

  return (
    <Card className="mb-6">
      <TableTitle actions={fleet && fleet.untyped_drivers > 0
        ? <span className="text-xs text-amber-700">{fleet.untyped_drivers} active driver(s) have no type. Set it in Master Data → Drivers.</span>
        : undefined}
      >
        Fleet capacity for {fmtDate(date)}
      </TableTitle>
      <ErrorBox error={query.error} />
      {query.isLoading ? <Loading /> : fleet && (
        <div className="grid gap-4 p-4 md:grid-cols-3">
          {fleet.types.map((type) => (
            <FleetTypeCard key={type.truck_type} type={type} open={open === type.truck_type}
              onToggle={() => setOpen(open === type.truck_type ? null : type.truck_type)} />
          ))}
        </div>
      )}
    </Card>
  )
}

function FleetTypeCard({ type, open, onToggle }: { type: FleetTypeSummary; open: boolean; onToggle: () => void }) {
  return (
    <div className={`rounded-xl border border-t-4 border-slate-200 bg-white ${TYPE_ACCENT[type.truck_type] ?? ''}`}>
      <div className="flex items-baseline justify-between px-4 pt-3">
        <h3 className="font-bold text-slate-900">{type.label}</h3>
        <span className="text-sm tabular-nums text-slate-600">{type.trucks_active} car{type.trucks_active === 1 ? '' : 's'}</span>
      </div>
      <dl className="grid grid-cols-3 gap-2 px-4 py-3 text-center">
        <Stat label="On trip" value={type.trucks_on_trip} />
        <Stat label="Idle" value={type.trucks_idle} tone={type.trucks_idle > 0 ? 'text-leaf-700' : undefined} />
        <Stat label="Free drivers" value={`${type.drivers_free}/${type.drivers_total}`}
          tone={type.drivers_total < type.trucks_active ? 'text-amber-700' : undefined} />
      </dl>
      <div className="space-y-2 border-t border-slate-100 px-4 py-3 text-sm">
        <div className="flex items-center justify-between gap-3">
          <span className="text-slate-500">Cartons</span>
          <LoadMeter used={type.planned_cartons} capacity={type.capacity_cartons} label={`${num(type.planned_cartons, 0)} / ${num(type.capacity_cartons, 0)}`} />
        </div>
        <div className="flex items-center justify-between gap-3">
          <span className="text-slate-500">Kg</span>
          <LoadMeter used={type.planned_kg} capacity={type.capacity_kg} label={`${num(type.planned_kg, 0)} / ${num(type.capacity_kg, 0)}`} />
        </div>
        <p className={subCls}>{type.trips} trip(s) · {type.stops} stop(s)</p>
      </div>
      <button type="button" onClick={onToggle} aria-expanded={open}
        className="w-full border-t border-slate-100 px-4 py-2 text-left text-xs font-medium text-brand-700 hover:bg-slate-50">
        {open ? 'Hide cars' : 'Show cars'}
      </button>
      {open && (
        <ul className="divide-y divide-slate-100 border-t border-slate-100">
          {type.trucks.map((truck) => (
            <li key={truck.id} className="flex items-start justify-between gap-2 px-4 py-2 text-sm">
              <div className="min-w-0">
                <p className="font-medium text-slate-900">{truck.plate_no}</p>
                {truck.trips.length > 0 ? truck.trips.map((trip) => (
                  <p key={trip.id} className={subCls}>
                    <Link className="text-brand-700 hover:underline" to={`/app/trips?trip=${trip.id}`}>{trip.trip_no}</Link>
                    {' · '}{trip.driver?.name ?? 'No driver'} · {trip.stops_count} stop(s)
                  </p>
                )) : <p className={subCls}>{truck.default_driver?.name ?? 'No default driver'}</p>}
              </div>
              <Badge value={truck.status}>{truck.status === 'ON_TRIP' ? 'On trip' : truck.status === 'IDLE' ? 'Idle' : 'Inactive'}</Badge>
            </li>
          ))}
          {type.trucks.length === 0 && <li className="px-4 py-2 text-sm text-slate-500">No {type.label} cars yet.</li>}
        </ul>
      )}
    </div>
  )
}

function Stat({ label, value, tone }: { label: string; value: number | string; tone?: string }) {
  return (
    <div>
      <dt className="text-[11px] uppercase tracking-wide text-slate-500">{label}</dt>
      <dd className={`text-lg font-semibold tabular-nums ${tone ?? 'text-slate-900'}`}>{value}</dd>
    </div>
  )
}
