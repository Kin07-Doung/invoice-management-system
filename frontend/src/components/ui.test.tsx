import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { Badge, money, Pagination } from './ui'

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
