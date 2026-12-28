import { useEffect, useState, type FormEvent } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList, fetchOne } from '../../lib/api'
import { btnPrimary, btnRow, btnRowDanger, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading, Modal, PageHeader, rowCls, strongCls, tdActCls, tdCls, tdNumCls, thActCls, thCls, thNumCls } from '../../components/ui'
import { toast } from '../../lib/toast'

const REQUIRED_FIELDS = ['invoice_no', 'invoice_date', 'customer_code', 'item_code', 'qty', 'amount']
const OPTIONAL_FIELDS = ['unit', 'payment_terms', 'address_code', 'line_amount', 'remarks']
const ALL_FIELDS = [...REQUIRED_FIELDS, ...OPTIONAL_FIELDS]
/** System fields in everyday words. */
const FIELD_LABELS: Record<string, string> = {
  invoice_no: 'Invoice number', invoice_date: 'Invoice date', customer_code: 'Customer code', item_code: 'Product code',
  qty: 'Quantity', amount: 'Amount', unit: 'Unit', payment_terms: 'Payment', address_code: 'Branch code',
  line_amount: 'Line amount', remarks: 'Note',
}
const LAYOUT_LABELS: Record<string, string> = { LINE: 'One row per product', HEADER: 'One row per invoice' }
const fieldLabel = (field: string): string => FIELD_LABELS[field] ?? field
const SESSION_TIMEOUTS = [
  [15, '15 minutes'], [30, '30 minutes'], [60, '1 hour'], [120, '2 hours'], [180, '3 hours'], [240, '4 hours'], [480, '8 hours'],
] as const
const LOGIN_ATTEMPTS = [3, 5, 10]
const LOCK_TIMES = [[5, '5 minutes'], [15, '15 minutes'], [30, '30 minutes'], [60, '1 hour'], [1440, '24 hours']] as const
/** Plain-language help under each setting. */
const HINTS: Record<string, string> = {
  'cutoff_time.F': 'Frozen invoices uploaded before this time go out the next delivery day; later ones a day after.',
  'cutoff_time.C': 'Same rule for Chill invoices.',
  'cutoff_time.N': 'Same rule for Dry invoices.',
  invoice_return_alert_time: 'If a driver has not brought the signed invoice back by this time, you get an alert.',
  default_max_stops: 'A truck is never given more customers than this in one trip.',
  failed_attempt_alert_threshold: 'You get an alert when the same delivery has failed this many times.',
  allow_normal_on_chill: 'Lets the planner put Dry goods on a Chill truck when there is space.',
  plan_auto_run: 'Trips are made automatically at each cut-off time, without clicking Run trip planning.',
  working_days: 'Days when deliveries go out. Holidays are set in Master Data.',
  depot_lat: 'Where trucks start from. Copy it from Google Maps (the first number).',
  depot_lng: 'The second number from Google Maps.',
  telegram_enabled: 'Also send alerts to the Telegram chat set for each person.',
}

const DAY_LABELS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']

export default function SettingsPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [values, setValues] = useState<Record<string, any>>({})

  const settingsQuery = useQuery({
    queryKey: ['settings'],
    queryFn: () => fetchOne<any>('/api/v1/settings'),
  })

  useEffect(() => {
    if (settingsQuery.data) {
      setValues(settingsQuery.data.values ?? {})
    }
  }, [settingsQuery.data])

  const saveMutation = useMutation({
    mutationFn: async () => {
      const coerced: Record<string, any> = { ...values }
      for (const key of ['default_max_stops', 'failed_attempt_alert_threshold']) {
        coerced[key] = coerced[key] === '' || coerced[key] === null ? coerced[key] : Number(coerced[key])
      }
      for (const key of ['depot_lat', 'depot_lng']) {
        coerced[key] = coerced[key] === '' || coerced[key] === null ? coerced[key] : Number(coerced[key])
      }
      for (const key of ['allow_normal_on_chill', 'plan_auto_run', 'telegram_enabled']) {
        coerced[key] = Boolean(coerced[key])
      }
      coerced.working_days = (Array.isArray(coerced.working_days) ? coerced.working_days : []).map(Number).sort((a: number, b: number) => a - b)
      return (await api.put('/api/v1/settings', { values: coerced })).data.data
    },
    onSuccess: () => {
      toast.success('Settings saved.')
      void queryClient.invalidateQueries({ queryKey: ['settings'] })
    },
  })

  const set = (key: string, value: any) => setValues((prev) => ({ ...prev, [key]: value }))

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }

  return (
    <div>
      <PageHeader title={t('nav.settings')} subtitle="Delivery times and rules, warehouse location, alerts, login safety and how Excel files are read." />
      <ErrorBox error={saveMutation.error ?? settingsQuery.error} />

      {settingsQuery.isLoading ? <Loading /> : (
        <form onSubmit={onSubmit}>
          <Card className="mb-6 p-4">
            <h2 className="mb-4 font-semibold">Delivery rules</h2>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              <TimeField label="Cut-off — Frozen" description={HINTS['cutoff_time.F']} value={values['cutoff_time.F']} onChange={(v) => set('cutoff_time.F', v)} />
              <TimeField label="Cut-off — Chill" description={HINTS['cutoff_time.C']} value={values['cutoff_time.C']} onChange={(v) => set('cutoff_time.C', v)} />
              <TimeField label="Cut-off — Dry" description={HINTS['cutoff_time.N']} value={values['cutoff_time.N']} onChange={(v) => set('cutoff_time.N', v)} />
              <TimeField label="Unreturned invoice alert" description={HINTS.invoice_return_alert_time} value={values.invoice_return_alert_time} onChange={(v) => set('invoice_return_alert_time', v)} />
              <NumberField label="Default max stops per trip" description={HINTS.default_max_stops} value={values.default_max_stops} onChange={(v) => set('default_max_stops', v)} />
              <NumberField label="Failed-attempt alert threshold" description={HINTS.failed_attempt_alert_threshold} value={values.failed_attempt_alert_threshold} onChange={(v) => set('failed_attempt_alert_threshold', v)} />
              <CheckboxField label="Allow Dry goods on Chill trucks" description={HINTS.allow_normal_on_chill} value={values.allow_normal_on_chill} onChange={(v) => set('allow_normal_on_chill', v)} />
              <CheckboxField label="Auto-run planning at each cut-off" description={HINTS.plan_auto_run} value={values.plan_auto_run} onChange={(v) => set('plan_auto_run', v)} />
              <div>
                <span className={labelCls}>Working days</span>
                <div className="flex flex-wrap gap-2 pb-1 text-sm">
                  {DAY_LABELS.map((label, i) => {
                    const day = i + 1
                    const selected: number[] = Array.isArray(values.working_days) ? values.working_days : []
                    return (
                      <label key={day} className="flex items-center gap-1">
                        <input
                          type="checkbox"
                          checked={selected.includes(day)}
                          onChange={(e) => set('working_days', e.target.checked ? [...selected, day] : selected.filter((d: number) => d !== day))}
                        />
                        {label}
                      </label>
                    )
                  })}
                </div>
                <p className="text-xs text-slate-400">{HINTS.working_days}</p>
              </div>
            </div>
          </Card>

          <Card className="mb-6 p-4">
            <h2 className="mb-4 font-semibold">Warehouse &amp; Telegram</h2>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              <NumberField label="Warehouse location — latitude" description={HINTS.depot_lat} value={values.depot_lat} step="any" onChange={(v) => set('depot_lat', v)} />
              <NumberField label="Warehouse location — longitude" description={HINTS.depot_lng} value={values.depot_lng} step="any" onChange={(v) => set('depot_lng', v)} />
              <CheckboxField label="Send alerts to Telegram" description={HINTS.telegram_enabled} value={values.telegram_enabled} onChange={(v) => set('telegram_enabled', v)} />
              <div className="md:col-span-2">
                <label className={labelCls}>Telegram bot token</label>
                <input
                  className={inputCls}
                  type="password"
                  autoComplete="off"
                  value={values.telegram_bot_token ?? ''}
                  onChange={(e) => set('telegram_bot_token', e.target.value)}
                  placeholder="Leave as it is to keep the current token"
                />
                <p className="mt-1 text-xs text-slate-400">Given by Telegram when the alert bot was made. It is kept secret and hidden here.</p>
              </div>
            </div>
          </Card>

          <Card className="mb-6 p-4">
            <h2 className="mb-4 font-semibold">Login security</h2>
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div>
              <label className={labelCls} htmlFor="session-timeout">Log out automatically after no activity for</label>
              <select id="session-timeout" className={inputCls} value={values.session_timeout_minutes ?? ''} onChange={(e) => set('session_timeout_minutes', Number(e.target.value))}>
                {SESSION_TIMEOUTS.map(([minutes, label]) => <option key={minutes} value={minutes}>{label}</option>)}
              </select>
              <p className="mt-1 text-xs text-slate-400">Office users must log in again after this long without using the system. The driver app is not affected.</p>
            </div>
            <div>
              <label className={labelCls} htmlFor="login-attempts">Block login after wrong passwords</label>
              <select id="login-attempts" className={inputCls} value={values.login_max_attempts ?? ''} onChange={(e) => set('login_max_attempts', Number(e.target.value))}>
                {LOGIN_ATTEMPTS.map((count) => <option key={count} value={count}>{count} wrong passwords</option>)}
              </select>
              <p className="mt-1 text-xs text-slate-400">Office and driver logins. Admins get an alert when an account is blocked.</p>
            </div>
            <div>
              <label className={labelCls} htmlFor="login-lock">Keep login blocked for</label>
              <select id="login-lock" className={inputCls} value={values.login_lock_minutes ?? ''} onChange={(e) => set('login_lock_minutes', Number(e.target.value))}>
                {LOCK_TIMES.map(([minutes, label]) => <option key={minutes} value={minutes}>{label}</option>)}
              </select>
              <p className="mt-1 text-xs text-slate-400">To unblock a user sooner, set a new password in Users & Roles.</p>
            </div>
            </div>
          </Card>

          <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}>
            <Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save settings'}
          </button>
        </form>
      )}

      <ExcelMappingsSection />
    </div>
  )
}

function TimeField({ label, description, value, onChange }: { label: string; description?: string; value: any; onChange: (v: string) => void }) {
  return (
    <div>
      <label className={labelCls}>{label}</label>
      <input type="time" className={inputCls} value={String(value ?? '').slice(0, 5)} onChange={(e) => onChange(e.target.value)} required />
      {description && <p className="mt-1 text-xs text-slate-400">{description}</p>}
    </div>
  )
}

function NumberField({ label, description, value, step, onChange }: { label: string; description?: string; value: any; step?: string; onChange: (v: string) => void }) {
  return (
    <div>
      <label className={labelCls}>{label}</label>
      <input type="number" step={step} className={inputCls} value={value ?? ''} onChange={(e) => onChange(e.target.value)} />
      {description && <p className="mt-1 text-xs text-slate-400">{description}</p>}
    </div>
  )
}

function CheckboxField({ label, description, value, onChange }: { label: string; description?: string; value: any; onChange: (v: boolean) => void }) {
  return (
    <div>
      <label className="flex items-center gap-2 pb-1 text-sm font-medium text-slate-700">
        <input type="checkbox" checked={Boolean(value)} onChange={(e) => onChange(e.target.checked)} />
        {label}
      </label>
      {description && <p className="text-xs text-slate-400">{description}</p>}
    </div>
  )
}

function ExcelMappingsSection() {
  const queryClient = useQueryClient()
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [form, setForm] = useState<Record<string, any>>({
    name: '', layout: 'LINE', sheet_name: '', header_row: 1, date_format: '', is_default: false,
    mapping: Object.fromEntries(ALL_FIELDS.map((f) => [f, ''])),
  })

  const listQuery = useQuery({
    queryKey: ['settings-excel-mappings'],
    queryFn: () => fetchList<any>('/api/v1/excel-mappings', { per_page: 100 }),
  })

  const reset = () => {
    setEditingId(null)
    setForm({
      name: '', layout: 'LINE', sheet_name: '', header_row: 1, date_format: '', is_default: false,
      mapping: Object.fromEntries(ALL_FIELDS.map((f) => [f, ''])),
    })
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const mapping: Record<string, string> = {}
      for (const [field, header] of Object.entries(form.mapping ?? {})) {
        if (String(header ?? '').trim() !== '') mapping[field] = String(header).trim()
      }
      const payload = {
        name: form.name,
        layout: form.layout,
        sheet_name: form.sheet_name || null,
        header_row: form.header_row === '' ? null : Number(form.header_row),
        mapping,
        date_format: form.date_format || null,
        is_default: Boolean(form.is_default),
      }
      const res = editingId === null
        ? await api.post('/api/v1/excel-mappings', payload)
        : await api.put(`/api/v1/excel-mappings/${editingId}`, payload)
      return res.data.data
    },
    onSuccess: () => {
      toast.success(editingId === null ? 'Excel mapping created.' : 'Excel mapping saved.')
      reset()
      setShowForm(false)
      void queryClient.invalidateQueries({ queryKey: ['settings-excel-mappings'] })
      void queryClient.invalidateQueries({ queryKey: ['excel-mappings'] })
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => (await api.delete(`/api/v1/excel-mappings/${id}`)).data,
    onSuccess: () => {
      toast.success('Excel mapping deleted.')
      void queryClient.invalidateQueries({ queryKey: ['settings-excel-mappings'] })
    },
  })

  const openForm = () => {
    saveMutation.reset()
    setShowForm(true)
  }

  const closeForm = () => {
    setShowForm(false)
    reset()
  }

  const startEdit = (m: any) => {
    setEditingId(m.id)
    setForm({
      name: m.name ?? '', layout: m.layout ?? 'LINE', sheet_name: m.sheet_name ?? '',
      header_row: m.header_row ?? 1, date_format: m.date_format ?? '', is_default: Boolean(m.is_default),
      mapping: Object.fromEntries(ALL_FIELDS.map((f) => [f, m.mapping?.[f] ?? ''])),
    })
    openForm()
  }

  const set = (name: string, value: any) => setForm((prev) => ({ ...prev, [name]: value }))
  const setMapping = (field: string, value: string) =>
    setForm((prev) => ({ ...prev, mapping: { ...(prev.mapping ?? {}), [field]: value } }))

  return (
    <Card className="mt-8 p-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-semibold">Excel column mappings</h2>
        <button className={btnPrimary} onClick={() => { reset(); openForm() }}><Icon name="plus" className="h-4 w-4 shrink-0" />New mapping</button>
      </div>
      <ErrorBox error={deleteMutation.error} />

      {showForm && (
        <Modal title={editingId === null ? 'Create Excel mapping' : 'Edit Excel mapping'} closeOnBackdrop={false} onClose={closeForm}>
          <ErrorBox error={saveMutation.error} />
          <form className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" onSubmit={(e) => { e.preventDefault(); saveMutation.mutate() }}>
            <div><label className={labelCls}>Mapping name *</label><input className={inputCls} required value={form.name} onChange={(e) => set('name', e.target.value)} /></div>
            <div><label className={labelCls}>How the file is laid out *</label>
              <select className={inputCls} value={form.layout} onChange={(e) => set('layout', e.target.value)}>
                <option value="LINE">One row per product (invoice number repeats)</option>
                <option value="HEADER">One row per invoice</option>
              </select>
            </div>
            <div><label className={labelCls}>Sheet name</label><input className={inputCls} value={form.sheet_name ?? ''} onChange={(e) => set('sheet_name', e.target.value)} /></div>
            <div><label className={labelCls}>Column titles are on row</label><input className={inputCls} type="number" min={1} max={20} value={form.header_row} onChange={(e) => set('header_row', e.target.value)} /></div>
            <div><label className={labelCls}>Date format</label><input className={inputCls} value={form.date_format ?? ''} onChange={(e) => set('date_format', e.target.value)} placeholder="e.g. Y-m-d" /></div>
            <label className="flex items-center gap-2 pb-2 text-sm">
              <input type="checkbox" checked={Boolean(form.is_default)} onChange={(e) => set('is_default', e.target.checked)} /> Default mapping
            </label>
            <div className="sm:col-span-2 xl:col-span-3">
              <p className="mb-2 text-sm font-medium text-slate-700">Column title in your Excel file for each piece of information</p>
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {REQUIRED_FIELDS.map((f) => (
                  <div key={f}><label className={labelCls}>{fieldLabel(f)} *</label><input className={inputCls} required={editingId === null} value={form.mapping?.[f] ?? ''} onChange={(e) => setMapping(f, e.target.value)} /></div>
                ))}
                {OPTIONAL_FIELDS.map((f) => (
                  <div key={f}><label className={labelCls}>{fieldLabel(f)} (optional)</label><input className={inputCls} value={form.mapping?.[f] ?? ''} onChange={(e) => setMapping(f, e.target.value)} /></div>
                ))}
              </div>
            </div>
            <div className="flex items-end gap-2">
              <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save mapping'}</button>
              <button type="button" className={btnSecondary} onClick={closeForm}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>
            </div>
          </form>
        </Modal>
      )}

      {listQuery.isLoading ? <Loading /> : (
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr><th className={thCls}>Name</th><th className={thCls}>Layout</th><th className={thNumCls}>Titles on row</th><th className={thCls}>Default</th><th className={thCls}>Information read</th><th className={thActCls}><span className="sr-only">Actions</span></th></tr></thead>
            <tbody>
              {(listQuery.data?.items ?? []).map((m: any) => (
                <tr key={m.id} className={rowCls}>
                  <td className={tdCls}><span className={strongCls}>{m.name}</span></td>
                  <td className={tdCls}>{LAYOUT_LABELS[m.layout] ?? m.layout}</td>
                  <td className={tdNumCls}>{m.header_row}</td>
                  <td className={tdCls}>{m.is_default ? <span className="rounded-md bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 ring-1 ring-inset ring-brand-200">Default</span> : <span className="text-slate-400">—</span>}</td>
                  <td className={`${tdCls} max-w-sm whitespace-normal! text-slate-500`}><span className="line-clamp-2" title={Object.keys(m.mapping ?? {}).map(fieldLabel).join(', ')}>{Object.keys(m.mapping ?? {}).map(fieldLabel).join(', ')}</span></td>
                  <td className={tdActCls}>
                    <span className="inline-flex gap-1">
                      <button className={btnRow} onClick={() => startEdit(m)}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
                      <button className={btnRowDanger} disabled={deleteMutation.isPending} onClick={() => { if (window.confirm('Delete this mapping?')) deleteMutation.mutate(m.id) }}><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                    </span>
                  </td>
                </tr>
              ))}
              {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={6}><Empty text="No Excel mappings yet." /></td></tr>}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  )
}
