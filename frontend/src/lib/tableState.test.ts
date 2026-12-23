import { act, renderHook } from '@testing-library/react'
import { beforeEach, describe, expect, it } from 'vitest'
import { nextSort, tableParams, useTableState } from './tableState'

describe('nextSort', () => {
  it('cycles ascending → descending → default order', () => {
    const asc = nextSort(null, 'amount')
    expect(asc).toEqual({ key: 'amount', dir: 'asc' })
    const desc = nextSort(asc, 'amount')
    expect(desc).toEqual({ key: 'amount', dir: 'desc' })
    expect(nextSort(desc, 'amount')).toBeNull()
  })

  it('starts a different column at ascending', () => {
    expect(nextSort({ key: 'amount', dir: 'desc' }, 'status')).toEqual({ key: 'status', dir: 'asc' })
  })
})

describe('tableParams', () => {
  it('sends sort only when a column is sorted', () => {
    expect(tableParams({ page: 2, perPage: 50, sort: null })).toEqual({ page: 2, per_page: 50, sort: undefined, dir: undefined })
    expect(tableParams({ page: 1, perPage: 25, sort: { key: 'amount', dir: 'desc' } })).toEqual({ page: 1, per_page: 25, sort: 'amount', dir: 'desc' })
  })
})

describe('useTableState', () => {
  beforeEach(() => window.localStorage.clear())

  it('goes back to page 1 when the sort or page size changes', () => {
    const { result } = renderHook(() => useTableState('invoices'))
    act(() => result.current.setPage(4))
    act(() => result.current.toggleSort('amount'))
    expect(result.current.page).toBe(1)

    act(() => result.current.setPage(3))
    act(() => result.current.setPerPage(100))
    expect(result.current.page).toBe(1)
    expect(result.current.perPage).toBe(100)
  })

  it('remembers page size and sort per table, but not the page', () => {
    const first = renderHook(() => useTableState('invoices'))
    act(() => first.result.current.setPerPage(50))
    act(() => first.result.current.toggleSort('amount'))
    act(() => first.result.current.setPage(3))

    const again = renderHook(() => useTableState('invoices')).result.current
    expect(again.perPage).toBe(50)
    expect(again.sort).toEqual({ key: 'amount', dir: 'asc' })
    expect(again.page).toBe(1)

    expect(renderHook(() => useTableState('trips')).result.current.perPage).toBe(25)
  })

  it('ignores a saved page size the API would reject', () => {
    window.localStorage.setItem('idms.table.invoices', JSON.stringify({ perPage: 5000 }))
    expect(renderHook(() => useTableState('invoices')).result.current.perPage).toBe(25)
  })
})
