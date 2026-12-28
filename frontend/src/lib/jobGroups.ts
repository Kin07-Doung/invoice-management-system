/** Grouping for the Delivery Board "all jobs" table. */

export type JobGrouping = 'trip' | 'customer' | 'none'

export interface BoardJob {
  id: number
  status: string
  delivery_type: string
  total_cartons: number
  total_kg: number
  attempt_no: number
  invoice?: { invoice_no?: string; customer?: { name?: string }; address?: { zone?: { name?: string } } }
  trip?: { id: number; trip_no: string; status?: string; truck?: { plate_no: string; truck_type?: string } | null; driver?: { id: number; name: string } | null } | null
}

export interface JobGroup {
  key: string
  title: string
  trip: BoardJob['trip'] | null
  jobs: BoardJob[]
  cartons: number
  kg: number
}

/** Jobs not on a trip come first: they are the ones the dispatcher still has to deal with. */
const UNASSIGNED_KEY = 'unassigned'

export function groupJobs(jobs: BoardJob[], by: JobGrouping): JobGroup[] {
  if (by === 'none') return [summarize('all', 'All jobs', null, jobs)]

  const groups = new Map<string, { title: string; trip: BoardJob['trip'] | null; jobs: BoardJob[] }>()
  for (const job of jobs) {
    let key: string
    let title: string
    let trip: BoardJob['trip'] | null = null
    if (by === 'trip') {
      key = job.trip ? `trip-${job.trip.id}` : UNASSIGNED_KEY
      title = job.trip?.trip_no ?? 'Not on a trip'
      trip = job.trip ?? null
    } else {
      title = job.invoice?.customer?.name ?? 'Unknown customer'
      key = `customer-${title}`
    }
    const group = groups.get(key) ?? { title, trip, jobs: [] }
    group.jobs.push(job)
    groups.set(key, group)
  }

  return [...groups.entries()]
    .map(([key, g]) => summarize(key, g.title, g.trip, g.jobs))
    .sort((a, b) => (a.key === UNASSIGNED_KEY ? -1 : b.key === UNASSIGNED_KEY ? 1 : a.title.localeCompare(b.title)))
}

function summarize(key: string, title: string, trip: BoardJob['trip'] | null, jobs: BoardJob[]): JobGroup {
  return {
    key,
    title,
    trip,
    jobs,
    cartons: jobs.reduce((sum, j) => sum + Number(j.total_cartons || 0), 0),
    kg: jobs.reduce((sum, j) => sum + Number(j.total_kg || 0), 0),
  }
}

/** Job count per status, for the filter chips. */
export function countByStatus(jobs: BoardJob[]): Record<string, number> {
  const counts: Record<string, number> = {}
  for (const job of jobs) counts[job.status] = (counts[job.status] ?? 0) + 1
  return counts
}

/** Status codes whose everyday wording is not just the code in lower case. */
const STATUS_WORDS: Record<string, string> = {
  ON_ROAD: 'On the road',
  ON_TRIP: 'On a trip',
  VALIDATED: 'Waiting for import',
  CONFIRMED: 'Imported',
  PARSING: 'Checking file',
  ERROR: 'Needs fixing',
  DUPLICATE: 'Already in system',
  HOLD: 'On hold',
  OK: 'Ready',
  DONE: 'Done',
  UPLOAD_ISSUES: 'Upload problems',
  STOP_FAILED: 'Delivery failed',
}

/** "OUT_FOR_DELIVERY" → "Out for delivery" */
export function statusLabel(status: string): string {
  if (STATUS_WORDS[status]) return STATUS_WORDS[status]
  const words = status.toLowerCase().replaceAll('_', ' ')
  return words.charAt(0).toUpperCase() + words.slice(1)
}
