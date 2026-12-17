/** Short pop-up messages ("User created.") that any code can raise; <Toaster /> draws them. */
export interface Toast {
  id: number
  kind: 'success' | 'error'
  text: string
}

let toasts: Toast[] = []
let nextId = 1
const listeners = new Set<() => void>()

function update(next: Toast[]): void {
  toasts = next
  for (const listener of listeners) listener()
}

function show(kind: Toast['kind'], text: string): void {
  const id = nextId++
  // The same message again replaces the old one, and at most four are kept on screen.
  update([...toasts.filter((item) => item.kind !== kind || item.text !== text), { id, kind, text }].slice(-4))
  window.setTimeout(() => dismissToast(id), kind === 'error' || text.length > 60 ? 9_000 : 5_000)
}

export const toast = {
  success: (text: string) => show('success', text),
  error: (text: string) => show('error', text),
}

export function dismissToast(id: number): void {
  if (toasts.some((item) => item.id === id)) update(toasts.filter((item) => item.id !== id))
}

export const getToasts = (): Toast[] => toasts

export function subscribeToasts(listener: () => void): () => void {
  listeners.add(listener)
  return () => { listeners.delete(listener) }
}
