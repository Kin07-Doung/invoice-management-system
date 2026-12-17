import { act } from 'react'
import { createRoot, type Root } from 'react-dom/client'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { toast } from '../lib/toast'
import { Toaster } from './Toaster'

describe('Toaster', () => {
  let host: HTMLDivElement
  let root: Root
  beforeEach(() => {
    vi.stubGlobal('IS_REACT_ACT_ENVIRONMENT', true)
    vi.useFakeTimers()
    host = document.body.appendChild(document.createElement('div'))
    root = createRoot(host)
    act(() => root.render(<Toaster />))
  })
  afterEach(() => {
    act(() => { vi.runAllTimers() })
    act(() => root.unmount())
    host.remove()
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('shows a message and removes it by itself', () => {
    act(() => toast.success('User created.'))
    expect(host.querySelector('[role=status]')?.textContent).toBe('User created.')
    act(() => { vi.advanceTimersByTime(5_000) })
    expect(host.textContent).toBe('')
  })

  it('shows failures as alerts and does not repeat the same message', () => {
    act(() => { toast.error('Email is taken.'); toast.error('Email is taken.') })
    expect(host.querySelectorAll('[role=alert]')).toHaveLength(1)
  })

  it('can be closed', () => {
    act(() => toast.success('Saved.'))
    act(() => host.querySelector<HTMLButtonElement>('button')?.click())
    expect(host.textContent).toBe('')
  })
})
