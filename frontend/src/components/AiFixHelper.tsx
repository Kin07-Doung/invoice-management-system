import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api } from '../lib/api'
import { toast } from '../lib/toast'
import { Icon } from './Icon'
import { btnPrimary, btnRow, btnRowPrimary } from './ui'

export interface FixSuggestion {
  kind: 'customer' | 'item'
  from: string
  to: string
  to_name: string
  rows: number
  confidence: 'high' | 'medium' | 'low'
  reason: string
}

const CONFIDENCE: Record<FixSuggestion['confidence'], { label: string; cls: string }> = {
  high: { label: 'Very likely', cls: 'bg-leaf-50 text-leaf-700 ring-leaf-200' },
  medium: { label: 'Likely', cls: 'bg-amber-50 text-amber-800 ring-amber-200' },
  low: { label: 'Not sure — please check', cls: 'bg-red-50 text-red-700 ring-red-200' },
}

/**
 * AI help in the upload review: for rows whose customer or product is not found, the AI suggests the
 * existing customer/product it most likely means. Nothing changes until a person clicks Accept.
 */
export function AiFixHelper({ batch }: { batch: any }) {
  const queryClient = useQueryClient()
  const [suggestions, setSuggestions] = useState<FixSuggestion[] | null>(null)
  const [skipped, setSkipped] = useState<string[]>([])

  const askMutation = useMutation({
    mutationFn: async () => (await api.post(`/api/v1/upload-batches/${batch.id}/fix-suggestions`)).data.data as FixSuggestion[],
    onSuccess: (data) => { setSuggestions(data); setSkipped([]) },
  })

  const acceptMutation = useMutation({
    mutationFn: async (s: FixSuggestion) => (await api.post(`/api/v1/upload-batches/${batch.id}/fixes`, { kind: s.kind, from: s.from, to: s.to })).data.data,
    onSuccess: (_data, s) => {
      toast.success(`Changed to ${s.to_name}. Checking the file again…`)
      setSuggestions((prev) => prev?.filter((x) => key(x) !== key(s)) ?? null)
      void queryClient.invalidateQueries({ queryKey: ['upload-batch', batch.id] })
      void queryClient.invalidateQueries({ queryKey: ['upload-rows', batch.id] })
      void queryClient.invalidateQueries({ queryKey: ['upload-batches'] })
    },
  })

  if (!batch.ai_enabled || batch.status !== 'VALIDATED' || batch.error_rows === 0) return null

  const visible = (suggestions ?? []).filter((s) => !skipped.includes(key(s)))

  return (
    <section className="rounded-xl border border-violet-200 bg-violet-50/60 px-4 py-3">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-start gap-2.5">
          <Icon name="sparkles" className="mt-0.5 h-5 w-5 shrink-0 text-violet-600" />
          <div>
            <p className="font-semibold text-slate-900">AI helper</p>
            <p className="text-sm text-slate-600">
              {suggestions === null
                ? 'Let the AI find the right customer or product for rows that are not found.'
                : visible.length > 0
                  ? 'Check each suggestion. Nothing changes until you click Accept.'
                  : 'No more safe suggestions. Fix the other rows in the file, or add the missing customer or product first.'}
            </p>
          </div>
        </div>
        {suggestions === null && (
          <button className={btnPrimary} disabled={askMutation.isPending} onClick={() => askMutation.mutate()}>
            <Icon name="sparkles" className="h-4 w-4 shrink-0" />{askMutation.isPending ? 'Looking…' : 'Suggest fixes'}
          </button>
        )}
      </div>

      {visible.length > 0 && (
        <ul className="mt-3 space-y-2">
          {visible.map((s) => (
            <li key={key(s)} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2.5">
              <div className="min-w-0 space-y-0.5">
                <p className="text-sm text-slate-700">
                  {s.kind === 'customer' ? 'Customer' : 'Product'} <strong className="text-slate-900">“{s.from}”</strong> is not found
                  <span className="text-slate-500"> · {s.rows} row{s.rows === 1 ? '' : 's'}</span>
                </p>
                <p className="flex flex-wrap items-center gap-2 text-sm">
                  <Icon name="arrowRight" className="h-4 w-4 shrink-0 text-slate-400" />
                  <strong className="text-slate-900">{s.to_name}</strong>
                  <span className="text-slate-500">({s.to})</span>
                  <span className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${CONFIDENCE[s.confidence].cls}`}>{CONFIDENCE[s.confidence].label}</span>
                </p>
                {s.reason && <p className="text-xs text-slate-500">{s.reason}</p>}
              </div>
              <div className="flex shrink-0 gap-2">
                <button className={btnRowPrimary} disabled={acceptMutation.isPending} onClick={() => acceptMutation.mutate(s)}>
                  <Icon name="check" className="h-4 w-4 shrink-0" />Accept
                </button>
                <button className={btnRow} disabled={acceptMutation.isPending} onClick={() => setSkipped((prev) => [...prev, key(s)])}>
                  <Icon name="close" className="h-4 w-4 shrink-0" />Skip
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}

function key(s: FixSuggestion): string {
  return `${s.kind}|${s.from}`
}
