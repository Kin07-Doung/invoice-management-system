import { useCallback, useState } from 'react'

export type SortDir = 'asc' | 'desc'
export interface SortState { key: string; dir: SortDir }

export const PAGE_SIZES = [10, 25, 50, 100] as const
const DEFAULT_PAGE_SIZE = 25

/**
 * Header click cycle: unsorted → ascending → descending → back to the list's default order.
 * Clicking a different column starts that column at ascending.
 */
export function nextSort(current: SortState | null, key: string): SortState | null {
  if (!current || current.key !== key) return { key, dir: 'asc' }
  if (current.dir === 'asc') return { key, dir: 'desc' }
  return null
}

/** Query params the API's list endpoints read (`page`, `per_page`, `sort`, `dir`). */
export function tableParams(state: { page: number; perPage: number; sort: SortState | null }): Record<string, unknown> {
  return {
    page: state.page,
    per_page: state.perPage,
    sort: state.sort?.key,
    dir: state.sort?.dir,
  }
}

interface Saved { perPage?: number; sort?: SortState | null }

const storageKey = (tableKey: string) => `idms.table.${tableKey}`

function readSaved(tableKey: string): Saved {
  try {
    const raw = window.localStorage.getItem(storageKey(tableKey))
    return raw ? (JSON.parse(raw) as Saved) : {}
  } catch {
    return {}
  }
}

function writeSaved(tableKey: string, saved: Saved): void {
  try {
    window.localStorage.setItem(storageKey(tableKey), JSON.stringify(saved))
  } catch {
    // Private mode or full storage: the table still works, it just won't remember.
  }
}

/**
 * Page, rows-per-page and sort for one server-paginated table.
 * Rows-per-page and sort are remembered per table in this browser; the page always starts at 1.
 * Changing the sort or the page size goes back to page 1.
 */
export function useTableState(tableKey: string) {
  const [saved] = useState(() => readSaved(tableKey))
  const [page, setPage] = useState(1)
  const [perPage, setPerPageState] = useState<number>(
    PAGE_SIZES.includes(saved.perPage as (typeof PAGE_SIZES)[number]) ? (saved.perPage as number) : DEFAULT_PAGE_SIZE,
  )
  const [sort, setSortState] = useState<SortState | null>(saved.sort ?? null)

  const setPerPage = useCallback((value: number) => {
    setPerPageState(value)
    setPage(1)
    writeSaved(tableKey, { ...readSaved(tableKey), perPage: value })
  }, [tableKey])

  const toggleSort = useCallback((key: string) => {
    const next = nextSort(sort, key)
    setSortState(next)
    setPage(1)
    writeSaved(tableKey, { ...readSaved(tableKey), sort: next })
  }, [tableKey, sort])

  return { page, setPage, perPage, setPerPage, sort, toggleSort, params: tableParams({ page, perPage, sort }) }
}
