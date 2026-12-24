import { describe, expect, it } from 'vitest'
import { countByStatus, groupJobs, statusLabel, type BoardJob } from './jobGroups'

const job = (id: number, over: Partial<BoardJob> = {}): BoardJob => ({
  id, status: 'ASSIGNED', delivery_type: 'F', total_cartons: 1, total_kg: 10, attempt_no: 1,
  invoice: { invoice_no: `INV-${id}`, customer: { name: 'Seoul Garden' } }, trip: null, ...over,
})
const tripA = { id: 1, trip_no: 'TRP-B', truck: { plate_no: '2A-1001' }, driver: { id: 1, name: 'Sok Dara' } }
const tripB = { id: 2, trip_no: 'TRP-A', truck: null, driver: null }

describe('groupJobs', () => {
  it('groups by trip with totals, jobs not on a trip first', () => {
    const groups = groupJobs([job(1, { trip: tripA }), job(2, { trip: tripA, total_cartons: 2 }), job(3), job(4, { trip: tripB })], 'trip')
    expect(groups.map((g) => g.title)).toEqual(['Not on a trip', 'TRP-A', 'TRP-B'])
    const b = groups[2]
    expect(b.jobs.map((j) => j.id)).toEqual([1, 2])
    expect(b.cartons).toBe(3)
    expect(b.kg).toBe(20)
    expect(b.trip?.truck?.plate_no).toBe('2A-1001')
  })

  it('groups by customer, or puts everything in one group', () => {
    const jobs = [job(1), job(2, { invoice: { customer: { name: 'BKK Mart' } } }), job(3)]
    expect(groupJobs(jobs, 'customer').map((g) => [g.title, g.jobs.length])).toEqual([['BKK Mart', 1], ['Seoul Garden', 2]])
    expect(groupJobs(jobs, 'none')).toHaveLength(1)
  })
})

describe('status helpers', () => {
  it('counts jobs per status and makes readable labels', () => {
    expect(countByStatus([job(1), job(2, { status: 'UNASSIGNED' }), job(3)])).toEqual({ ASSIGNED: 2, UNASSIGNED: 1 })
    expect(statusLabel('OUT_FOR_DELIVERY')).toBe('Out for delivery')
  })
})
