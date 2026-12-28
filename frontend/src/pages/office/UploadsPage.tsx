import { useRef, useState, type FormEvent } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { AiFixHelper } from '../../components/AiFixHelper'
import { hasMixedRows, UploadRowList, UploadRowTiles, UploadStatusBanner } from '../../components/UploadRows'
import { batchStatusLabel, ROW_STATUS_INFO } from '../../lib/uploadRows'
import { useAuth } from '../../context/AuthContext'
import { Badge, btnPrimary, btnRow, btnRowDanger, btnSecondary, Card, Empty, ErrorBox, fmtDateTime, inputCls, labelCls, Loading, Modal, PageHeader, Pagination, rowCls, rowSelectedCls, strongCls, tdActCls, tdCls, tdNumCls, thActCls, thCls, thNumCls } from '../../components/ui'

const BATCH_STATUSES = ['', 'PARSING', 'VALIDATED', 'CONFIRMED', 'CANCELLED', 'FAILED']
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
    <details className={`rounded-xl border px-4 py-3 text-sm ${missing.length > 0 ? 'border-red-200 bg-red-50' : 'border-slate-200 bg-white'}`} open={missing.length > 0}>
      <summary className="cursor-pointer font-semibold text-slate-700">
        {missing.length > 0
          ? <span className="text-red-800">Your file is missing {missing.length} required column{missing.length === 1 ? '' : 's'}: {missing.map((f) => FIELD_LABELS[f] ?? f).join(', ')}</span>
          : <>How the Excel columns were read <span className="font-normal text-slate-500">({matched.length} columns used{ignored.length > 0 ? `, ${ignored.length} not needed` : ''})</span></>}
      </summary>
      <div className="mt-2 grid gap-3 md:grid-cols-3">
        <div>
          <p className="mb-1 text-sm font-bold text-leaf-700">Used</p>
          <ul className="space-y-0.5">
            {matched.map(([field, header]) => (
              <li key={field}><span className="font-medium">{FIELD_LABELS[field] ?? header}</span> <span className="text-slate-500">from column "{header}"</span></li>
            ))}
          </ul>
        </div>
        <div>
          <p className="mb-1 text-sm font-bold text-red-700">Missing (required)</p>
          {missing.length === 0 ? <p className="text-slate-500">None</p> : (
            <ul className="space-y-0.5 text-red-800">{missing.map((field) => <li key={field}>{FIELD_LABELS[field] ?? field}</li>)}</ul>
          )}
        </div>
        <div>
          <p className="mb-1 text-sm font-bold text-slate-500">Not needed</p>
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
      <PageHeader title={t('nav.uploads')} subtitle="Choose the invoice Excel file. The system checks every row first; then you click Import." />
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
            <Icon name="upload" className="h-4 w-4 shrink-0" />{uploadMutation.isPending ? 'Uploading…' : 'Upload & validate'}
          </button>
        </form>
        <p className="mt-2 text-xs text-slate-500">Not sure how the file should look? <a className="font-medium text-brand-700 hover:underline" href="/sample-invoice-upload.xlsx" download>Download a sample Excel file</a>.</p>
      </Card>

      <Card className="mb-6">
        <div className="flex flex-wrap gap-2 border-b border-slate-100 p-3">
          <input className={inputCls} style={{ width: 220 }} placeholder="Search file name" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
          <select className={inputCls} style={{ width: 180 }} value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
            {BATCH_STATUSES.map((s) => <option key={s} value={s}>{s === '' ? 'All statuses' : batchStatusLabel(s)}</option>)}
          </select>
        </div>
        {batchesQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>File</th><th className={thCls}>Uploaded</th><th className={thCls}>Status</th><th className={thNumCls}>Rows</th><th className={thNumCls}>Ready</th><th className={thNumCls}>Problems</th><th className={thNumCls}>Invoices</th><th className={thCls}>Uploaded by</th><th className={thActCls}><span className="sr-only">Actions</span></th></tr></thead>
              <tbody>
                {(batchesQuery.data?.items ?? []).map((b: any) => (
                  <tr key={b.id} className={`${rowCls} ${selectedId === b.id ? rowSelectedCls : ''}`}>
                    <td className={tdCls}><span className={strongCls}>{b.file_name}</span></td>
                    <td className={tdCls}>{fmtDateTime(b.created_at)}</td>
                    <td className={tdCls}><Badge value={b.status}>{batchStatusLabel(b.status)}</Badge></td>
                    <td className={tdNumCls}>{b.total_rows ?? 0}</td>
                    <td className={`${tdNumCls} text-leaf-700`}>{b.ok_rows ?? 0}</td>
                    <td className={`${tdNumCls} ${problemCount(b) > 0 ? 'font-semibold text-red-700' : 'text-slate-400'}`}>{problemCount(b)}</td>
                    <td className={tdNumCls}>{b.invoices_created}</td>
                    <td className={tdCls}>{b.uploader?.name ?? b.uploaded_by ?? '—'}</td>
                    <td className={tdActCls}>
                      <div className="inline-flex gap-1">
                        <button className={btnRow} onClick={() => openBatch(b.id)}><Icon name="eye" className="h-4 w-4 shrink-0" />Review</button>
                        {b.status !== 'CONFIRMED' && (
                          <button className={btnRowDanger} disabled={deleteMutation.isPending} onClick={() => deleteBatch(b)}><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
                {(batchesQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={9}><Empty text="No upload batches yet." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={batchesQuery.data?.meta} onPage={setPage} />
      </Card>

      {selectedId !== null && (
        <Modal
          title={batch?.file_name ?? 'Upload'}
          subtitle={batch && <>{batch.total_rows} row{batch.total_rows === 1 ? '' : 's'} · uploaded {fmtDateTime(batch.created_at)}{batch.uploader?.name ? ` by ${batch.uploader.name}` : ''}</>}
          onClose={() => setSelectedId(null)}
        >
          {notices}
          {batchQuery.isLoading ? <Loading /> : batch ? (
            <div className="space-y-5">
              {/* No "Import finished" box: the status column already says Imported. Kept only when rows still need fixing. */}
              {!(batch.status === 'CONFIRMED' && !(batch.error_rows > 0)) && (
              <UploadStatusBanner batch={batch}>
                {batch.error_rows > 0 && batch.status !== 'CANCELLED' && (
                  <a className={btnSecondary} href={`/api/v1/upload-batches/${batch.id}/errors.xlsx`} target="_blank" rel="noreferrer"><Icon name="download" className="h-4 w-4 shrink-0" />Download rows to fix</a>
                )}
                {batch.status === 'VALIDATED' && batch.ok_rows > 0 && (
                  <button className={btnPrimary} disabled={confirmMutation.isPending} onClick={() => confirmMutation.mutate(batch.id)}>
                    <Icon name="check" className="h-4 w-4 shrink-0" />{confirmMutation.isPending ? 'Importing…' : `Import ${batch.ok_rows} row${batch.ok_rows === 1 ? '' : 's'}`}
                  </button>
                )}
              </UploadStatusBanner>
              )}
              <AiFixHelper key={batch.id} batch={batch} />

              {batch.status === 'PARSING' && !batch.progress_pct && batchQuery.dataUpdatedAt - new Date(batch.created_at).getTime() > 30_000 && (
                <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[15px] text-amber-900">
                  <p className="font-semibold">Checking has not started yet.</p>
                  <p>Please ask your system administrator to start the background worker. This upload will continue by itself after that.</p>
                  <p className="mt-1 text-xs text-amber-700">For the administrator: <code>php artisan queue:work database</code></p>
                </div>
              )}
              {batch.failure_message && <p className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[15px] text-red-800">{batch.failure_message}</p>}
              {batch.column_matches?.missing?.length > 0 && <ColumnMatches matches={batch.column_matches} />}

              {batch.total_rows > 0 && (
                <section className="space-y-3">
                  <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 className="text-base font-bold text-slate-900">Rows in this file <span className="font-medium text-slate-500">({batch.total_rows})</span></h3>
                    {rowStatus && (
                      <p className="text-sm text-slate-600">
                        Showing only <strong>{ROW_STATUS_INFO[rowStatus]?.label ?? rowStatus}</strong> ·{' '}
                        <button type="button" className="font-semibold text-brand-700 hover:underline" onClick={() => { setRowStatus(''); setRowPage(1) }}>Show all rows</button>
                      </p>
                    )}
                  </div>
                  <UploadRowTiles batch={batch} value={rowStatus} onChange={(v) => { setRowStatus(v); setRowPage(1) }} />
                  {rowsQuery.isLoading ? <Loading /> : <UploadRowList rows={rowsQuery.data?.items ?? []} showStatus={hasMixedRows(batch) || rowStatus !== ''} />}
                  <Pagination meta={rowsQuery.data?.meta} onPage={setRowPage} />
                </section>
              )}

              {batch.column_matches && !(batch.column_matches.missing?.length > 0) && <ColumnMatches matches={batch.column_matches} />}

              {batch.status !== 'CONFIRMED' && (
                <div className="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 pt-4">
                  {batch.status !== 'CANCELLED' && (
                    <button className={btnRowDanger} disabled={cancelMutation.isPending} onClick={() => { if (window.confirm('Cancel this upload? Nothing from it will be imported.')) cancelMutation.mutate(batch.id) }}><Icon name="xCircle" className="h-4 w-4 shrink-0" />Cancel this upload</button>
                  )}
                  <button className={btnRowDanger} disabled={deleteMutation.isPending} onClick={() => deleteBatch(batch)}><Icon name="trash" className="h-4 w-4 shrink-0" />Delete upload</button>
                </div>
              )}
            </div>
          ) : <Empty text="Upload not found." />}
        </Modal>
      )}
    </div>
  )
}

/** Rows that will not be imported: need fixing, already in the system, or on hold. */
function problemCount(batch: any): number {
  return Number(batch.error_rows ?? 0) + Number(batch.duplicate_rows ?? 0) + Number(batch.hold_rows ?? 0)
}
