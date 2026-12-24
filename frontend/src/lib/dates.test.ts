import { describe, expect, it } from 'vitest'
import { fixRange, friendlyDay, rangeLabel, shiftDay } from './dates'

describe('dates', () => {
  it('moves a day forward and back, across month ends', () => {
    expect(shiftDay('2026-12-31', 1)).toBe('2027-01-01')
    expect(shiftDay('2026-03-01', -1)).toBe('2026-02-28')
  })

  it('writes dates in plain words', () => {
    expect(friendlyDay('2026-12-24')).toBe('Thu, 24 Dec 2026')
    expect(rangeLabel('2026-12-24', '2026-12-24')).toBe('Thu, 24 Dec 2026')
    expect(rangeLabel('2026-12-20', '2026-12-24')).toBe('Sun, 20 Dec 2026 – Thu, 24 Dec 2026')
    expect(rangeLabel('', '')).toBe('all dates')
  })
})

describe('fixRange', () => {
  const today = '2026-12-24'
  it('never leaves a date empty', () => {
    expect(fixRange('', '', 'from', today)).toEqual({ from: today, to: today })
  })
  it('moves the other end so "to" is never before "from"', () => {
    expect(fixRange('2026-12-26', '2026-12-24', 'from', today)).toEqual({ from: '2026-12-26', to: '2026-12-26' })
    expect(fixRange('2026-12-24', '2026-12-20', 'to', today)).toEqual({ from: '2026-12-20', to: '2026-12-20' })
  })
  it('keeps the range to 31 days at most', () => {
    expect(fixRange('2026-10-01', '2026-12-24', 'from', today)).toEqual({ from: '2026-10-01', to: '2026-10-31' })
    expect(fixRange('2026-10-01', '2026-12-24', 'to', today)).toEqual({ from: '2026-11-24', to: '2026-12-24' })
  })
})
