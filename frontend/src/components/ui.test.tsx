import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { Badge, fmtDate, fmtDateTime, Modal, money, pageWindow, Pagination, SortHeader } from './ui'

describe('ui helpers', () => {
  it('formats money in USD', () => {
    expect(money(1234.5)).toBe('$1,234.50')
    expect(money(null)).toBe('—')
  })

  it('labels delivery types on badges', () => {
    render(<Badge value="F" />)
    expect(screen.getByText('Frozen')).toBeTruthy()
  })

  it('shows statuses in everyday words, not system codes', () => {
    render(<Badge value="ON_ROAD" />)
    expect(screen.getByText('On the road')).toBeTruthy()
    render(<Badge value="ASSIGNED" />)
    expect(screen.getByText('Assigned')).toBeTruthy()
  })

  it('writes every date the same way', () => {
    expect(fmtDate('2026-12-29')).toBe('29 Dec 2026')
    expect(fmtDate(null)).toBe('—')
    expect(fmtDateTime('2026-12-28T11:02:00')).toBe('28 Dec 2026, 11:02')
  })

  it('calls onPage from pagination controls', () => {
    const onPage = vi.fn()
    render(<Pagination meta={{ current_page: 2, last_page: 4, total: 80 }} onPage={onPage} />)
    fireEvent.click(screen.getByText('Prev'))
    fireEvent.click(screen.getByText('Next'))
    expect(onPage).toHaveBeenCalledWith(1)
    expect(onPage).toHaveBeenCalledWith(3)
  })

  it('shows the row range, jumps to first/last and changes rows per page', () => {
    const onPage = vi.fn()
    const onPerPage = vi.fn()
    render(<Pagination meta={{ current_page: 2, last_page: 14, total: 340, per_page: 25, from: 26, to: 50 }} onPage={onPage} perPage={25} onPerPage={onPerPage} />)
    expect(screen.getByText('26–50')).toBeTruthy()
    expect(screen.getByText('340')).toBeTruthy()
    fireEvent.click(screen.getByLabelText('Last page'))
    fireEvent.click(screen.getByLabelText('Page 3'))
    expect(onPage).toHaveBeenCalledWith(14)
    expect(onPage).toHaveBeenCalledWith(3)
    fireEvent.change(screen.getByLabelText('Rows per page'), { target: { value: '100' } })
    expect(onPerPage).toHaveBeenCalledWith(100)
  })
})

describe('pageWindow', () => {
  it('lists every page when there are few', () => {
    expect(pageWindow(2, 5)).toEqual([1, 2, 3, 4, 5])
  })

  it('collapses distant pages into gaps', () => {
    expect(pageWindow(1, 20)).toEqual([1, 2, 3, 4, 5, null, 20])
    expect(pageWindow(10, 20)).toEqual([1, null, 9, 10, 11, null, 20])
    expect(pageWindow(20, 20)).toEqual([1, null, 16, 17, 18, 19, 20])
  })
})

describe('SortHeader', () => {
  it('reports the sort state and asks to sort on click', () => {
    const onSort = vi.fn()
    const { rerender } = render(<table><thead><tr><SortHeader label="Amount" sortKey="amount" sort={null} onSort={onSort} /></tr></thead></table>)
    const header = screen.getByRole('columnheader')
    expect(header.getAttribute('aria-sort')).toBe('none')
    fireEvent.click(screen.getByRole('button', { name: /Amount/ }))
    expect(onSort).toHaveBeenCalledWith('amount')

    rerender(<table><thead><tr><SortHeader label="Amount" sortKey="amount" sort={{ key: 'amount', dir: 'desc' }} onSort={onSort} /></tr></thead></table>)
    expect(screen.getByRole('columnheader').getAttribute('aria-sort')).toBe('descending')
  })
})

describe('Modal', () => {
  // jsdom does not implement showModal/close.
  beforeAll(() => {
    HTMLDialogElement.prototype.showModal = function () { this.open = true }
    HTMLDialogElement.prototype.close = function () { this.open = false }
  })
  afterEach(cleanup)

  it('opens on mount, locks page scroll, and restores it on unmount', () => {
    const { unmount } = render(<Modal title="INV-1" onClose={() => {}}>Body</Modal>)
    expect(screen.getByRole('dialog', { name: 'INV-1' })).toBeTruthy()
    expect(document.body.style.overflow).toBe('hidden')
    unmount()
    expect(document.body.style.overflow).toBe('')
  })

  it('closes from the close button, Escape and the backdrop, but not from its content', () => {
    const onClose = vi.fn()
    render(<Modal title="INV-1" onClose={onClose}>Body</Modal>)
    fireEvent.mouseDown(screen.getByText('Body'))
    expect(onClose).not.toHaveBeenCalled()
    fireEvent.click(screen.getByLabelText('Close'))
    fireEvent(screen.getByRole('dialog'), new Event('cancel', { cancelable: true }))
    fireEvent.mouseDown(screen.getByRole('dialog'))
    expect(onClose).toHaveBeenCalledTimes(3)
  })

  it('keeps forms open on a backdrop click', () => {
    const onClose = vi.fn()
    render(<Modal title="Edit" closeOnBackdrop={false} onClose={onClose}>Form</Modal>)
    fireEvent.mouseDown(screen.getByRole('dialog'))
    expect(onClose).not.toHaveBeenCalled()
  })
})
