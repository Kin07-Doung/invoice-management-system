import { useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { useAuth } from '../../context/AuthContext'
import {
  Badge, btnDanger, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls,
  btnRow, btnRowDanger, Loading, Modal, PageHeader, Pagination, rowCls, rowSelectedCls, strongCls, subCls, tdActCls, tdCls, tdNumCls, thActCls, thCls, thNumCls,
} from '../../components/ui'

const BATCH_STATUSES = ['', 'PARSING', 'VALIDATED', 'CONFIRMED', 'CANCELLED', 'FAILED']
const ROW_STATUSES = ['', 'OK', 'ERROR', 'DUPLICATE', 'HOLD']

const FIELD_LABELS: Record<string, string> = {
  invoice_no: 'Invoice No', invoice_date: 'Invoice Date', customer_code: 'Customer Code', item_code: 'Item Code',
  qty: 'Qty', amount: 'Amount', unit: 'Unit', payment_terms: 'Payment Terms', address_code: 'Branch Code',
  line_amount: 'Line Amount', remarks: 'Remarks', lines: 'Lines (JSON)',
}

interface ColumnMatchInfo {
  header_row: number | null
  matched: Record<string, string>
  missing: string[]
  ignored: string[]
}

/** Shows which file columns were matched to which system fields, what is missing and what was ignored. */
function ColumnMatches({ matches }: { matches: ColumnMatchInfo }) {
  const matched = Object.entries(matches.matched ?? {})
  const missing = matches.missing ?? []
  const ignored = matches.ignored ?? []

  return (
    <details className="mt-3 rounded border border-slate-200 bg-slate-50 px-3 py-2 text-sm" open={missing.length > 0}>
      <summary className="cursor-pointer font-medium text-slate-700">
        Columns detected{matches.header_row ? ` (headers on row ${matches.header_row})` : ''}: {matched.length} matched
        {missing.length > 0 && <span className="text-red-700"> · {missing.length} missing</span>}
        {ignored.length > 0 && <span className="text-slate-500"> · {ignored.length} ignored</span>}
      </summary>
      <div className="mt-2 grid gap-3 md:grid-cols-3">
        <div>
          <p className="mb-1 text-xs font-semibold uppercase text-leaf-700">Matched</p>
          <ul className="space-y-0.5">
            {matched.map(([field, header]) => (
              <li key={field}><span className="font-medium">{FIELD_LABELS[field] ?? header}</span> ← <span className="text-slate-600">"{header}"</span></li>
            ))}
          </ul>
        </div>
        <div>
          <p className="mb-1 text-xs font-semibold uppercase text-red-700">Missing (required)</p>
          {missing.length === 0 ? <p className="text-slate-500">None</p> : (
            <ul className="space-y-0.5 text-red-800">{missing.map((field) => <li key={field}>{FIELD_LABELS[field] ?? field}</li>)}</ul>
          )}
        </div>
        <div>
          <p className="mb-1 text-xs font-semibold uppercase text-slate-500">Ignored (not used)</p>
          {ignored.length === 0 ? <p className="text-slate-500">None</p> : <p className="text-slate-600">{ignored.join(', ')}</p>}
        </div>
      </div>
    </details>
  )
}

export default function UploadsPage() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const fileRef = useRef<HTMLInputElement>(null)

  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [rowStatus, setRowStatus] = useState('')
  const [rowPage, setRowPage] = useState(1)
  const [mappingId, setMappingId] = useState('')

  const batchesQuery = useQuery({
    queryKey: ['upload-batches', page, status, search],
    queryFn: () => fetchList<any>('/api/v1/upload-batches', { page, status: status || undefined, search: search || undefined }),
  })

  const mappingsQuery = useQuery({
    queryKey: ['excel-mappings'],
    queryFn: () => fetchList<any>('/api/v1/excel-mappings', { per_page: 100 }),
    enabled: can('uploads.manage'),
  })

  const batchQuery = useQuery({
    queryKey: ['upload-batch', selectedId],
    queryFn: () => fetchOne<any>(`/api/v1/upload-batches/${selectedId}`),
    enabled: selectedId !== null,
    refetchInterval: (q) => (q.state.data?.status === 'PARSING' ? 3000 : false),
  })

  const rowsQuery = useQuery({
    queryKey: ['upload-rows', selectedId, rowStatus, rowPage],
    queryFn: () => fetchList<any>(`/api/v1/upload-batches/${selectedId}/rows`, {
      page: rowPage, status: rowStatus || undefined, per_page: 50,
    }),
    enabled: selectedId !== null,
  })

  const uploadMutation = useMutation({
    mutationFn: async (file: File) => {
      const form = new FormData()
      form.append('file', file)
      if (mappingId) form.append('excel_mapping_id', mappingId)
      const res = await api.post('/api/v1/upload-batches', form)
      return res.data.data
    },
    onSuccess: (batch) => {
      openBatch(batch.id)
      toast.success(`Uploaded "${batch.file_name}" — parsing started.`)
      void queryClient.invalidateQueries({ queryKey: ['upload-batches'] })
    },
  })

  const confirmMutation = useMutation({
    mutationFn: async (id: number) => {
      const res = await api.post(`/api/v1/upload-batches/${id}/confirm`)
      return res.data.data
    },
    onSuccess: (data) => {
      toast.success(`Import confirmed: ${data.invoices_created} invoice(s) created and queued for processing.`)
      void queryClient.invalidateQueries({ queryKey: ['upload-batches'] })
      void queryClient.invalidateQueries({ queryKey: ['upload-batch', selectedId] })
    },
  })

  const cancelMutation = useMutation({
    mutationFn: async (id: number) => (await api.post(`/api/v1/upload-batches/${id}/cancel`)).data.data,
    onSuccess: () => {
      toast.success('Batch cancelled.')
      void queryClient.invalidateQueries({ queryKey: ['upload-batches'] })
      void queryClient.invalidateQueries({ queryKey: ['upload-batch', selectedId] })
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => (await api.delete(`/api/v1/upload-batches/${id}`)).data.data,
    onSuccess: (_data, id) => {
      toast.success('Upload deleted.')
      if (selectedId === id) setSelectedId(null)
      void queryClient.invalidateQueries({ queryKey: ['upload-batches'] })
    },
  })

  const openBatch = (id: number) => {
    uploadMutation.reset()
    confirmMutation.reset()
    cancelMutation.reset()
    deleteMutation.reset()
    setRowStatus('')
    setRowPage(1)
    setSelectedId(id)
  }

  const deleteBatch = (b: { id: number, file_name: string }) => {
    if (window.confirm(`Delete "${b.file_name}"?\n\nThe upload, its rows and the stored Excel file will be removed permanently. This cannot be undone.`)) {
      deleteMutation.mutate(b.id)
    }
  }

  const onUpload = (e: FormEvent) => {
    e.preventDefault()
    const file = fileRef.current?.files?.[0]
    if (!file) return
    uploadMutation.mutate(file)
  }

  const batch = batchQuery.data
  const actionError = uploadMutation.error ?? confirmMutation.error ?? cancelMutation.error ?? deleteMutation.error
  // While the review pop-up is open it covers the page, so feedback is shown inside it instead.
  const notices = (
    <>
      <ErrorBox error={actionError} />
    </>
  )

  return (
    <div>
      <PageHeader title={t('nav.uploads')} subtitle="Upload the LINE-layout invoice Excel file, review validation, then confirm the import." />
      {selectedId === null && notices}

      <Card className="mb-6 p-4">
        <form onSubmit={onUpload} className="flex flex-wrap items-end gap-3">
          <div className="min-w-64 flex-1">
            <label className={labelCls} htmlFor="invoice-file">Invoice Excel file (.xlsx)</label>
            <input id="invoice-file" ref={fileRef} type="file" accept=".xlsx,.xls" className={inputCls} required />
          </div>
          <div>
            <label className={labelCls} htmlFor="mapping">Excel mapping</label>
            <select id="mapping" className={inputCls} style={{ width: 220 }} value={mappingId} onChange={(e) => setMappingId(e.target.value)}>
              <option value="">Default mapping</option>
              {(mappingsQuery.data?.items ?? []).map((m: any) => (
                <option key={m.id} value={m.id}>{m.name}{m.is_default ? ' (default)' : ''}</option>
              ))}
            </select>
          </div>
          <button type="submit" className={btnPrimary} disabled={uploadMutation.isPending}>
            {uploadMutation.isPending ? 'Uploading…' : 'Upload & validate'}
          </button>
        </form>
        <p className="mt-2 text-xs text-slate-500">Tip: a sample workbook is available at <code>docs/sample-invoice-upload.xlsx</code> in the project folder.</p>
      </Card>

      <Card className="mb-6">
        <div className="flex flex-wrap gap-2 border-b border-slate-100 p-3">
          <input className={inputCls} style={{ width: 220 }} placeholder="Search file name" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
          <select className={inputCls} style={{ width: 180 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
            {BATCH_STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All statuses' : s}</option>)}
          </select>
        </div>
        {batchesQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>File</th><th className={thCls}>Status</th><th className={thCls}>Rows</th><th className={thNumCls}>Invoices created</th><th className={thCls}>Uploaded by</th><th className={thActCls}><span className="sr-only">Actions</span></th></tr></thead>
              <tbody>
                {(batchesQuery.data?.items ?? []).map((b: any) => (
                  <tr key={b.id} className={`${rowCls} ${selectedId === b.id ? rowSelectedCls : ''}`}>
                    <td className={tdCls}><span className={strongCls}>{b.file_name}</span><div className={subCls}>{new Date(b.created_at).toLocaleString()}</div></td>
                    <td className={tdCls}><Badge value={b.status} /></td>
                    <td className={tdCls}><RowCounts batch={b} /></td>
                    <td className={tdNumCls}>{b.invoices_created}</td>
                    <td className={tdCls}>{b.uploader?.name ?? b.uploaded_by ?? '—'}</td>
                    <td className={tdActCls}>
                      <div className="inline-flex gap-1">
                        <button className={btnRow} onClick={() => openBatch(b.id)}>Review</button>
                        {b.status !== 'CONFIRMED' && (
                          <button className={btnRowDanger} disabled={deleteMutation.isPending} onClick={() => deleteBatch(b)}>Delete</button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
                {(batchesQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={6}><Empty text="No upload batches yet." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={batchesQuery.data?.meta} onPage={setPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={batch?.file_name ?? 'Upload'}
          subtitle={batch && <>Mapping: {batch.mapping?.name ?? 'default'} · {batch.total_rows} row(s)</>}
          actions={batch && <Badge value={batch.status} />}
          onClose={() => setSelectedId(null)}
        >
          {notices}
          {batchQuery.isLoading ? <Loading /> : batch ? (
            <>
              <div className="h-2 overflow-hidden rounded bg-slate-100">
                <div className="h-full bg-leaf-500 transition-all" style={{ width: `${batch.progress_pct ?? 0}%` }} />
              </div>
              <p className="mt-1 text-xs text-slate-500">{batch.progress_pct ?? 0}% · OK {batch.ok_rows} · Errors {batch.error_rows} · Duplicates {batch.duplicate_rows} · Holds {batch.hold_rows}</p>
              {batch.status === 'PARSING' && !batch.progress_pct && batchQuery.dataUpdatedAt - new Date(batch.created_at).getTime() > 30_000 && (
                <p className="mt-2 rounded bg-amber-50 px-3 py-2 text-sm text-amber-800">
                  This file is still waiting to be processed. The background queue worker is probably not running. Start it on the server with <code>php artisan queue:work database</code>, and this batch will continue automatically.
                </p>
              )}
              {batch.failure_message && <p className="mt-2 rounded bg-red-50 px-3 py-2 text-sm text-red-800">{batch.failure_message}</p>}
              {batch.column_matches && <ColumnMatches matches={batch.column_matches} />}
              <div className="mt-4 flex flex-wrap gap-2">
                <button
                  className={btnPrimary}
                  disabled={batch.status !== 'VALIDATED' || confirmMutation.isPending}
                  onClick={() => confirmMutation.mutate(batch.id)}
                  title={batch.status !== 'VALIDATED' ? 'Available once parsing/validation finishes' : 'Create invoices from OK rows'}
                >Confirm import</button>
                <a className={btnSecondary} href={`/api/v1/upload-batches/${batch.id}/errors.xlsx`} target="_blank" rel="noreferrer">Download error rows (.xlsx)</a>
                {batch.status !== 'CONFIRMED' && batch.status !== 'CANCELLED' && (
                  <button className={btnDanger} disabled={cancelMutation.isPending} onClick={() => { if (window.confirm('Cancel this batch?')) cancelMutation.mutate(batch.id) }}>Cancel batch</button>
                )}
                {batch.status !== 'CONFIRMED' && (
                  <button className={btnDanger} disabled={deleteMutation.isPending} onClick={() => deleteBatch(batch)}>Delete upload</button>
                )}
              </div>

              <div className="mt-6 flex flex-wrap items-center gap-2">
                <h3 className="mr-2 font-semibold">Rows</h3>
                <select className={inputCls} style={{ width: 180 }} value={rowStatus} onChange={(e) => { setRowStatus(e.target.value); setRowPage(1) }}>
                  {ROW_STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All row statuses' : s}</option>)}
                </select>
              </div>
              {rowsQuery.isLoading ? <Loading /> : (
                <div className="mt-2 overflow-x-auto">
                  <table className="w-full">
                    <thead><tr><th className={thNumCls}>Row</th><th className={thCls}>Invoice</th><th className={thCls}>Status</th><th className={thCls}>Errors / mapped data</th></tr></thead>
                    <tbody>
                      {(rowsQuery.data?.items ?? []).map((r: any) => (
                        <tr key={r.id} className={`${rowCls} align-top`}>
                          <td className={`${tdNumCls} text-slate-500`}>{r.row_number}</td>
                          <td className={`${tdCls} whitespace-nowrap`}><span className={strongCls}>{r.invoice_no ?? '—'}</span></td>
                          <td className={tdCls}><Badge value={r.status} /></td>
                          <td className={tdCls}>
                            {(r.error_messages ?? []).length > 0
                              ? <span className="text-red-700">{(r.error_messages ?? []).join('; ')}</span>
                              : <details><summary className="cursor-pointer text-slate-500">View mapped</summary><pre className="mt-1 max-w-xl overflow-x-auto rounded bg-slate-50 p-2 text-xs">{JSON.stringify(r.mapped ?? r.raw ?? {}, null, 2)}</pre></details>}
                          </td>
                        </tr>
                      ))}
                      {(rowsQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={4}><Empty text="No rows match." /></td></tr>}
                    </tbody>
                  </table>
                </div>
              )}
              <Pagination meta={rowsQuery.data?.meta} onPage={setRowPage} />
            </>
          ) : <Empty text="Upload not found." />}
        </Modal>
      )}
    </div>
  )
}

/** "120 rows · 118 OK · 2 errors": problem counts only appear when they are not zero. */
function RowCounts({ batch }: { batch: any }) {
  const parts: Array<[number, string, string]> = [
    [batch.ok_rows, 'OK', 'text-leaf-700'],
    [batch.error_rows, batch.error_rows === 1 ? 'error' : 'errors', 'font-medium text-red-700'],
    [batch.duplicate_rows, batch.duplicate_rows === 1 ? 'duplicate' : 'duplicates', 'text-amber-700'],
    [batch.hold_rows, 'on hold', 'text-orange-700'],
  ]
  return (
    <div className="whitespace-nowrap">
      <span className="tabular-nums text-slate-900">{batch.total_rows ?? 0}</span> <span className="text-slate-500">rows</span>
      <div className="mt-0.5 flex gap-2 text-xs leading-4 tabular-nums">
        {parts.filter(([n], i) => i === 0 || Number(n) > 0).map(([n, label, cls]) => <span key={label} className={cls}>{n ?? 0} {label}</span>)}
      </div>
    </div>
  )
}
