import { beforeEach, describe, expect, it } from 'vitest'
import { isDropdownGroup, loadOpenGroups, loadSidebarCollapsed, saveOpenGroups, saveSidebarCollapsed, toggleGroup, withGroupOpen } from './navGroups'

describe('sidebar dropdown sections', () => {
  beforeEach(() => window.localStorage.clear())

  it('only turns sections with more than one page into dropdowns', () => {
    expect(isDropdownGroup(1)).toBe(false)
    expect(isDropdownGroup(2)).toBe(true)
  })

  it('keeps only the clicked section open, and closes it on a second click', () => {
    const start = new Set(['nav.group.orders'])
    const opened = toggleGroup(start, 'nav.group.delivery')
    expect([...opened]).toEqual(['nav.group.delivery'])
    expect(start.has('nav.group.orders')).toBe(true) // input not changed
    expect(toggleGroup(opened, 'nav.group.delivery').size).toBe(0)
  })

  it('opens only the section of the current page', () => {
    const open = new Set<string>()
    expect([...withGroupOpen(new Set(['nav.group.orders']), 'nav.group.finance')]).toEqual(['nav.group.finance'])
    const already = new Set(['nav.group.finance'])
    expect(withGroupOpen(already, 'nav.group.finance')).toBe(already)
    expect(withGroupOpen(open, undefined)).toBe(open)
    expect(withGroupOpen(new Set(['nav.group.orders', 'nav.group.finance']), undefined).size).toBe(1)
  })

  it('remembers open sections across reloads', () => {
    expect(loadOpenGroups()).toBeNull()
    saveOpenGroups(new Set(['nav.group.delivery']))
    expect([...(loadOpenGroups() ?? [])]).toEqual(['nav.group.delivery'])
    window.localStorage.setItem('idms_nav_open_groups', 'not json')
    expect(loadOpenGroups()).toBeNull()
  })
})

describe('collapsed sidebar', () => {
  beforeEach(() => window.localStorage.clear())

  it('starts expanded and remembers the choice', () => {
    expect(loadSidebarCollapsed()).toBe(false)
    saveSidebarCollapsed(true)
    expect(loadSidebarCollapsed()).toBe(true)
    saveSidebarCollapsed(false)
    expect(loadSidebarCollapsed()).toBe(false)
  })
})
