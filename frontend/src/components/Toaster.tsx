import { useEffect, useLayoutEffect, useRef, useSyncExternalStore } from 'react'
import { dismissToast, getToasts, subscribeToasts } from '../lib/toast'
import { Icon } from './Icon'

/** Draws the pop-up messages in the top-right corner, above everything including open Modals. */
export function Toaster() {
  const toasts = useSyncExternalStore(subscribeToasts, getToasts)
  const ref = useRef<HTMLDivElement>(null)

  // A <dialog> sits in the browser's top layer; showing the popover again puts it above that dialog.
  useLayoutEffect(() => {
    const el = ref.current
    if (!el?.showPopover) return
    if (el.matches(':popover-open')) el.hidePopover()
    if (toasts.length > 0) el.showPopover()
  }, [toasts])

  // While a Modal is open the rest of the page ignores clicks, so find the clicked message by position.
  // Without this the click would reach the Modal's backdrop and close it.
  useEffect(() => {
    const onMouseDown = (e: MouseEvent) => {
      for (const item of ref.current?.querySelectorAll<HTMLElement>('[data-toast]') ?? []) {
        const box = item.getBoundingClientRect()
        if (e.clientX >= box.left && e.clientX <= box.right && e.clientY >= box.top && e.clientY <= box.bottom) {
          e.stopPropagation()
          e.preventDefault()
          dismissToast(Number(item.dataset.toast))
          return
        }
      }
    }
    window.addEventListener('mousedown', onMouseDown, true)
    return () => window.removeEventListener('mousedown', onMouseDown, true)
  }, [])

  return (
    <div ref={ref} popover="manual" className="inset-auto right-4 top-4 m-0 w-96 max-w-[calc(100%-2rem)] overflow-visible border-0 bg-transparent p-0">
      <div className="space-y-2" aria-live="polite">
        {toasts.map((item) => {
          const ok = item.kind === 'success'
          return (
            <div
              key={item.id}
              data-toast={item.id}
              role={ok ? 'status' : 'alert'}
              className={`flex items-start gap-3 rounded-lg border border-l-4 bg-white px-4 py-3 text-sm text-slate-800 shadow-lg ${ok ? 'border-leaf-200 border-l-leaf-600' : 'border-red-200 border-l-red-600'}`}
            >
              <Icon name={ok ? 'check' : 'alert'} className={`mt-0.5 h-4 w-4 shrink-0 ${ok ? 'text-leaf-600' : 'text-red-600'}`} />
              <span className="min-w-0 flex-1 wrap-break-word">{item.text}</span>
              <button type="button" className="shrink-0 rounded p-0.5 text-slate-400 hover:text-slate-700" aria-label="Dismiss" onClick={() => dismissToast(item.id)}>
                <Icon name="close" className="h-4 w-4" />
              </button>
            </div>
          )
        })}
      </div>
    </div>
  )
}
