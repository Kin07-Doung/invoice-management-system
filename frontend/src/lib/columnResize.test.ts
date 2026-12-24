import { afterEach, describe, expect, it } from 'vitest'
import { clampWidth, installColumnResize, onResizeEdge, tableKey } from './columnResize'

describe('column resize', () => {
  afterEach(() => { document.body.innerHTML = ''; localStorage.clear() })

  it('grabs only near the right edge of a header', () => {
    const rect = { right: 200, width: 100 }
    expect(onResizeEdge(197, rect)).toBe(true)
    expect(onResizeEdge(203, rect)).toBe(true) // just past the border, inside the next column
    expect(onResizeEdge(150, rect)).toBe(false)
  })

  it('keeps widths within limits', () => {
    expect(clampWidth(10)).toBe(48)
    expect(clampWidth(5000)).toBe(900)
    expect(clampWidth(120.4)).toBe(120)
  })

  it('names a table by page and column names', () => {
    expect(tableKey('/app/invoices', [' Invoice ', 'Date'])).toBe('/app/invoices|Invoice|Date')
  })

  it('puts back saved widths when a table appears', () => {
    localStorage.setItem('idms_column_widths', JSON.stringify({ [tableKey(window.location.pathname, ['A', 'B'])]: [150, 90] }))
    document.body.innerHTML = '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody></tbody></table>'
    const stop = installColumnResize(document)
    const [a, b] = Array.from(document.querySelectorAll('th'))
    expect(a.style.width).toBe('150px')
    expect(b.style.width).toBe('90px')
    expect(document.querySelector('table')!.style.tableLayout).toBe('fixed')
    stop()
  })
})
