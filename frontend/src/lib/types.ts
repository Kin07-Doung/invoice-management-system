export interface ApiUser {
  id: number
  name: string
  email: string
  phone?: string | null
  active: boolean
  roles: string[]
  permissions?: string[]
  telegram_chat_id?: string | null
}

export interface PageMeta {
  current_page: number
  last_page: number
  total: number
  per_page?: number
  /** 1-based index of the first and last row on this page (null when empty). */
  from?: number | null
  to?: number | null
}

/** Truck type, also used as the driver type. NORMAL is shown as "Dry". */
export type TruckType = 'NORMAL' | 'FREEZER' | 'CHILL'

export interface FleetTrip {
  id: number
  trip_no: string
  status: string
  delivery_type: string
  driver: { id: number; name: string } | null
  stops_count: number
  planned_cartons: number
  planned_kg: number
}

export interface FleetTruck {
  id: number
  plate_no: string
  active: boolean
  capacity_cartons: number
  capacity_kg: number
  default_driver: { id: number; name: string } | null
  status: 'ON_TRIP' | 'IDLE' | 'INACTIVE'
  trips: FleetTrip[]
}

export interface FleetTypeSummary {
  truck_type: TruckType
  label: string
  trucks_total: number
  trucks_active: number
  trucks_on_trip: number
  trucks_idle: number
  drivers_total: number
  drivers_on_trip: number
  drivers_free: number
  trips: number
  stops: number
  planned_cartons: number
  planned_kg: number
  capacity_cartons: number
  capacity_kg: number
  trucks: FleetTruck[]
}

/** GET /api/v1/fleet/summary */
export interface FleetSummary {
  date: string
  types: FleetTypeSummary[]
  untyped_drivers: number
}
