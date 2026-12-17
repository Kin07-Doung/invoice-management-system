import { describe, expect, it } from 'vitest'
import { arrangeColumns, type CustomColumn } from './customColumns'

const builtIn = [{ key: 'no', label: 'Invoice' }, { key: 'terms', label: 'Terms' }]
const po: CustomColumn = { id: 1, key: 'c1', label: 'PO number', type: 'TEXT', options: [] }

describe('arrangeColumns', () => {
  it('puts added columns after the built-in ones by default', () => {
    expect(arrangeColumns(builtIn, [po], { order: [], hidden: [], labels: {} }).map((c) => c.key)).toEqual(['no', 'terms', 'c1'])
  })

  it('applies the saved order, names and hidden columns, and keeps new columns last', () => {
    const columns = arrangeColumns(builtIn, [po, { ...po, id: 2, key: 'c2' }], { order: ['c1', 'deleted', 'terms', 'no'], hidden: ['no'], labels: { terms: 'Payment' } })
    expect(columns.map((c) => c.key)).toEqual(['c1', 'terms', 'no', 'c2'])
    expect(columns[1]).toMatchObject({ label: 'Payment', originalLabel: 'Terms', hidden: false })
    expect(columns[2].hidden).toBe(true)
  })
})
