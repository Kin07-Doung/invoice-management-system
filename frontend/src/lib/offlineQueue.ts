/**
 * Offline queue for the driver PWA (brief §9): when there is no signal, stop actions are
 * saved in IndexedDB and replayed later with the same Idempotency-Key, so a retry never
 * records the same delivery or cash twice on the server.
 */
import { isAxiosError } from 'axios'
import { api, apiErrorMessage } from './api'

type FieldValue = string | Blob
export interface QueuedAction {
  id?: number
  url: string
  idempotencyKey: string
  label: string
  stopId: number
  fields: Array<[name: string, value: FieldValue, filename?: string]>
  createdAt: number
}

const DB_NAME = 'idms-driver'
const STORE = 'pending-actions'
const CHANGE_EVENT = 'idms-offline-queue-changed'

function openDb(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB_NAME, 1)
    req.onupgradeneeded = () => req.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true })
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  })
}

async function withStore<T>(mode: IDBTransactionMode, run: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await openDb()
  return new Promise<T>((resolve, reject) => {
    const tx = db.transaction(STORE, mode)
    const req = run(tx.objectStore(STORE))
    tx.oncomplete = () => { db.close(); resolve(req.result) }
    tx.onerror = () => { db.close(); reject(tx.error) }
  })
}

function notify(): void {
  window.dispatchEvent(new Event(CHANGE_EVENT))
}

/** True when the request never reached the server (no signal, DNS, timeout). */
export function isOfflineError(err: unknown): boolean {
  return !navigator.onLine || (isAxiosError(err) && !err.response)
}

export function formDataToFields(form: FormData): QueuedAction['fields'] {
  const fields: QueuedAction['fields'] = []
  form.forEach((value, name) => {
    if (typeof value === 'string') fields.push([name, value])
    else fields.push([name, value, value.name])
  })
  return fields
}

export async function enqueueAction(action: Omit<QueuedAction, 'id' | 'createdAt'>): Promise<void> {
  await withStore('readwrite', (s) => s.add({ ...action, createdAt: Date.now() }))
  notify()
}

export async function pendingActions(): Promise<QueuedAction[]> {
  return withStore<QueuedAction[]>('readonly', (s) => s.getAll() as IDBRequest<QueuedAction[]>)
}

let flushing = false

/**
 * Send queued actions in order. Network failures stop the run (try again later);
 * a server rejection (4xx) drops that action and is reported back so the driver can redo it.
 */
export async function flushQueue(): Promise<{ synced: number; rejected: string[] }> {
  const outcome = { synced: 0, rejected: [] as string[] }
  if (flushing || !navigator.onLine) return outcome
  flushing = true
  try {
    for (const action of await pendingActions()) {
      const form = new FormData()
      for (const [name, value, filename] of action.fields) {
        if (typeof value === 'string') form.append(name, value)
        else form.append(name, value, filename)
      }
      try {
        await api.post(action.url, form, { headers: { 'Idempotency-Key': action.idempotencyKey } })
        outcome.synced++
      } catch (err) {
        if (isOfflineError(err) || (isAxiosError(err) && (err.response?.status ?? 0) >= 500)) break
        outcome.rejected.push(`${action.label}: ${apiErrorMessage(err)}`)
      }
      await withStore('readwrite', (s) => s.delete(action.id!))
      notify()
    }
  } finally {
    flushing = false
  }
  return outcome
}

/** Subscribe to queue changes; returns an unsubscribe function. */
export function onQueueChange(listener: () => void): () => void {
  window.addEventListener(CHANGE_EVENT, listener)
  return () => window.removeEventListener(CHANGE_EVENT, listener)
}
