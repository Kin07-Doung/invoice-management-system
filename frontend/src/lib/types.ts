export interface ApiUser {
  id: number
  name: string
  email: string
  phone?: string | null
  active: boolean
  roles: string[]
  permissions?: string[]
  telegram_chat_id?: string | null
  /** Profile photo (API path), or null to show initials. */
  avatar_url?: string | null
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

export interface MapStop {
  id: number
  sequence: number
  status: 'PENDING' | 'ARRIVED' | 'DONE' | 'FAILED'
  customer_name: string | null
  branch_name: string | null
  address_text: string | null
  lat: number | null
  lng: number | null
  arrived_at: string | null
  completed_at: string | null
  gps_lat: number | null
  gps_lng: number | null
}

export interface MapTrip {
  id: number
  trip_no: string
  status: string
  delivery_type: string
  truck: { plate_no: string; truck_type: TruckType; truck_type_label: string } | null
  driver: { id: number; name: string; phone: string | null } | null
  started_at: string | null
  completed_at: string | null
  /** Last position sent by the driver app. */
  last_location: { lat: number; lng: number; at: string | null } | null
  stops_total: number
  stops_done: number
  stops_failed: number
  next_stop_id: number | null
  stops: MapStop[]
  /** GPS trail, oldest first: [lat, lng] pairs. */
  trail: [number, number][]
}

/** GET /api/v1/delivery-map */
export interface DeliveryMap {
  date: string
  depot: { lat: number; lng: number }
  trips: MapTrip[]
}
