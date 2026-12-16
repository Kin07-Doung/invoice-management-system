import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { Badge, Modal, money, Pagination } from './ui'

describe('ui helpers', () => {
  it('formats money in USD', () => {
    expect(money(1234.5)).toBe('$1,234.50')
    expect(money(null)).toBe('—')
  })

  it('labels delivery types on badges', () => {
    render(<Badge value="F" />)
    expect(screen.getByText('Frozen')).toBeTruthy()
  })

  it('calls onPage from pagination controls', () => {
    const onPage = vi.fn()
    render(<Pagination meta={{ current_page: 2, last_page: 4, total: 80 }} onPage={onPage} />)
    fireEvent.click(screen.getByText('Prev'))
    fireEvent.click(screen.getByText('Next'))
    expect(onPage).toHaveBeenCalledWith(1)
    expect(onPage).toHaveBeenCalledWith(3)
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
