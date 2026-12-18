export interface PermissionItem {
  name: string
  group: string
  label: string
  /** Pages or buttons this permission opens, shown under its name. */
  opens: string
  /** Permissions this one cannot work without. */
  requires: string[]
}

export const sameSet = (a: string[], b: string[]): boolean => a.length === b.length && a.every((name) => b.includes(name))

/** Turn one permission on (with what it needs) or off (with everything that needs it). */
export function changePermission(items: PermissionItem[], owned: string[], name: string, on: boolean): string[] {
  if (on) return [...new Set([...owned, name, ...(items.find((item) => item.name === name)?.requires ?? [])])]
  const dependents = items.filter((item) => item.requires.includes(name)).map((item) => item.name)
  return owned.filter((item) => item !== name && !dependents.includes(item))
}

/** Split a history note ("Added: A, B\nRemoved: C") into the names added and removed. */
export function parseChange(note: string | null): { added: string[]; removed: string[] } {
  const list = (prefix: string): string[] => {
    const line = (note ?? '').split('\n').find((l) => l.startsWith(prefix))
    return line ? line.slice(prefix.length).split(', ').map((n) => n.trim()).filter(Boolean) : []
  }
  return { added: list('Added: '), removed: list('Removed: ') }
}
