/** Sidebar sections the user has open, remembered across reloads. */
const STORAGE_KEY = 'idms_nav_open_groups'

/** A section becomes a dropdown only when it has more than one page to show. */
export function isDropdownGroup(itemCount: number): boolean {
  return itemCount > 1
}

/** Open sections saved last time; null when nothing is saved yet (first visit). */
export function loadOpenGroups(): Set<string> | null {
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY)
    if (raw === null) return null
    const parsed: unknown = JSON.parse(raw)
    return Array.isArray(parsed) ? new Set(parsed.filter((v): v is string => typeof v === 'string')) : null
  } catch {
    return null
  }
}

export function saveOpenGroups(open: Set<string>): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify([...open]))
  } catch {
    // Storage full or blocked: the menu still works, it just is not remembered.
  }
}

/** Open or close one section and return the new set (the input is not changed). */
export function toggleGroup(open: Set<string>, key: string): Set<string> {
  const next = new Set(open)
  if (next.has(key)) next.delete(key)
  else next.add(key)
  return next
}

/** Make sure the section of the current page is open (returns the same set when it already is). */
export function withGroupOpen(open: Set<string>, key: string | undefined): Set<string> {
  if (!key || open.has(key)) return open
  return new Set(open).add(key)
}

/** Desktop sidebar shown as icons only, remembered across reloads. */
const COLLAPSED_KEY = 'idms_sidebar_collapsed'

export function loadSidebarCollapsed(): boolean {
  try {
    return window.localStorage.getItem(COLLAPSED_KEY) === '1'
  } catch {
    return false
  }
}

export function saveSidebarCollapsed(collapsed: boolean): void {
  try {
    window.localStorage.setItem(COLLAPSED_KEY, collapsed ? '1' : '0')
  } catch {
    // Storage blocked: the sidebar still toggles, it just is not remembered.
  }
}
