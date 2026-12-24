/**
 * Drag the right edge of any table header to make that column wider or narrower (like Excel).
 * Works on every table under `root` through one set of listeners, so pages need no changes.
 * Widths are remembered per page and table; double-click an edge to go back to automatic widths.
 */

export const EDGE_PX = 6
export const MIN_WIDTH = 48
export const MAX_WIDTH = 900
const STORAGE_KEY = 'idms_column_widths'

/** Is the pointer on the grab zone, centred on the border at the right edge of a header cell? */
export function onResizeEdge(clientX: number, rect: { right: number; width: number }): boolean {
  return rect.width > EDGE_PX * 3 && Math.abs(clientX - rect.right) <= EDGE_PX
}

export const clampWidth = (width: number): number => Math.round(Math.min(MAX_WIDTH, Math.max(MIN_WIDTH, width)))

/** Stable name for a table: page path + its column names, so saved widths follow the right table. */
export function tableKey(path: string, headers: string[]): string {
  return `${path}|${headers.map((h) => h.trim()).join('|')}`
}

type SavedWidths = Record<string, number[]>

function readAll(): SavedWidths {
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}') as SavedWidths
  } catch {
    return {}
  }
}

function writeAll(all: SavedWidths) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(all))
  } catch {
    // Storage full or blocked: resizing still works, it is just not remembered.
  }
}

const headerCells = (table: HTMLTableElement): HTMLTableCellElement[] =>
  Array.from(table.tHead?.rows[table.tHead.rows.length - 1]?.cells ?? [])

const keyOf = (table: HTMLTableElement) => tableKey(window.location.pathname, headerCells(table).map((c) => c.textContent ?? ''))

/** Switch the table to fixed widths so a column can also get narrower than its content. */
function applyWidths(table: HTMLTableElement, widths: number[]) {
  const cells = headerCells(table)
  cells.forEach((cell, i) => {
    const w = widths[i]
    cell.style.width = `${w}px`
    cell.style.minWidth = `${w}px`
    cell.style.maxWidth = `${w}px`
  })
  table.style.tableLayout = 'fixed'
  table.style.width = `${widths.reduce((sum, w) => sum + w, 0)}px`
  table.style.minWidth = '100%'
  table.dataset.resized = 'true'
}

function clearWidths(table: HTMLTableElement) {
  for (const cell of headerCells(table)) {
    cell.style.width = ''
    cell.style.minWidth = ''
    cell.style.maxWidth = ''
  }
  table.style.tableLayout = ''
  table.style.width = ''
  table.style.minWidth = ''
  delete table.dataset.resized
}

/** Put back widths saved earlier for tables that just appeared on screen. */
function restoreSaved(root: ParentNode) {
  const all = readAll()
  for (const table of Array.from(root.querySelectorAll<HTMLTableElement>('table'))) {
    if (table.dataset.resized || !table.tHead) continue
    const saved = all[keyOf(table)]
    if (saved && saved.length === headerCells(table).length) applyWidths(table, saved)
  }
}

export function installColumnResize(root: HTMLElement | Document = document): () => void {
  let drag: { table: HTMLTableElement; index: number; startX: number; widths: number[] } | null = null

  /**
   * The header cell of the column whose right border is under the pointer. Works on the grid lines of the
   * header and of the body rows; the grab zone reaches into both neighbouring cells.
   */
  const edgeCell = (e: MouseEvent): HTMLTableCellElement | null => {
    const cell = (e.target as Element | null)?.closest?.('th, td') as HTMLTableCellElement | null
    const table = cell?.closest('table') as HTMLTableElement | null
    if (!cell || !table?.tHead) return null
    const row = cell.parentElement as HTMLTableRowElement
    if (row.classList.contains('no-grid')) return null
    const headers = headerCells(table)
    // Column number of each cell in this row, counting cells that span several columns.
    const cells = Array.from(row.cells)
    const start = (c: HTMLTableCellElement) => cells.slice(0, cells.indexOf(c)).reduce((n, x) => n + x.colSpan, 0)
    const pick = (c: HTMLTableCellElement | null) => {
      if (!c || !onResizeEdge(e.clientX, c.getBoundingClientRect())) return null
      return headers[start(c) + c.colSpan - 1] ?? null
    }
    return pick(cell) ?? pick(cell.previousElementSibling as HTMLTableCellElement | null)
  }

  /** Show the ↔ pointer on any grid line that can be dragged. */
  let hovered: HTMLElement | null = null
  const showCursor = (e: MouseEvent) => {
    const cell = (e.target as Element | null)?.closest?.('th, td') as HTMLElement | null
    if (hovered && hovered !== cell) hovered.style.cursor = ''
    hovered = cell
    if (cell) cell.style.cursor = edgeCell(e) ? 'col-resize' : ''
  }

  const onMove = (e: MouseEvent) => {
    if (drag) {
      const widths = [...drag.widths]
      widths[drag.index] = clampWidth(drag.widths[drag.index] + e.clientX - drag.startX)
      applyWidths(drag.table, widths)
      return
    }
    showCursor(e)
  }

  const onDown = (e: MouseEvent) => {
    if (e.button !== 0) return
    const cell = edgeCell(e)
    const table = cell?.closest('table') as HTMLTableElement | null
    if (!cell || !table) return
    e.preventDefault()
    e.stopPropagation()
    const cells = headerCells(table)
    drag = { table, index: cells.indexOf(cell), startX: e.clientX, widths: cells.map((c) => c.getBoundingClientRect().width) }
    document.body.classList.add('is-resizing-column')
  }

  const onUp = () => {
    if (!drag) return
    const { table } = drag
    const all = readAll()
    all[keyOf(table)] = headerCells(table).map((c) => clampWidth(c.getBoundingClientRect().width))
    writeAll(all)
    drag = null
    document.body.classList.remove('is-resizing-column')
  }

  // A click that ends a drag must not also sort the column underneath.
  const onClick = (e: MouseEvent) => { if (edgeCell(e)) { e.preventDefault(); e.stopPropagation() } }

  const onDouble = (e: MouseEvent) => {
    const cell = edgeCell(e)
    const table = cell?.closest('table') as HTMLTableElement | null
    if (!table) return
    e.preventDefault()
    const all = readAll()
    delete all[keyOf(table)]
    writeAll(all)
    clearWidths(table)
  }

  // Tables appear and re-render all the time; check for saved widths at most once per frame.
  let pending = 0
  const observer = new MutationObserver(() => {
    if (pending) return
    pending = requestAnimationFrame(() => { pending = 0; restoreSaved(root instanceof Document ? root.body : root) })
  })
  observer.observe(root instanceof Document ? root.body : root, { childList: true, subtree: true })
  restoreSaved(root instanceof Document ? root.body : root)

  root.addEventListener('mousemove', onMove as EventListener)
  root.addEventListener('mousedown', onDown as EventListener, true)
  root.addEventListener('click', onClick as EventListener, true)
  root.addEventListener('dblclick', onDouble as EventListener, true)
  window.addEventListener('mouseup', onUp)
  return () => {
    observer.disconnect()
    cancelAnimationFrame(pending)
    root.removeEventListener('mousemove', onMove as EventListener)
    root.removeEventListener('mousedown', onDown as EventListener, true)
    root.removeEventListener('click', onClick as EventListener, true)
    root.removeEventListener('dblclick', onDouble as EventListener, true)
    window.removeEventListener('mouseup', onUp)
  }
}
