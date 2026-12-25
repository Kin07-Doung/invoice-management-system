import { useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList, fetchOne } from '../../lib/api'
import { toast } from '../../lib/toast'
import { CustomFieldInput, ManageColumnsButton } from '../../components/CustomColumns'
import { arrangeColumns, formatCustomValue, useCustomColumns, type CustomColumnTable } from '../../lib/customColumns'
import { useAuth } from '../../context/AuthContext'
import { Icon } from '../../components/Icon'
import {
  Badge, btnDanger, btnPrimary, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, TRUCK_TYPE_LABELS, TRUCK_TYPE_OPTIONS,
  btnRow, btnRowDanger, Loading, Modal, money, num, PageHeader, Pagination, rowClickCls, rowCls, strongCls, Tabs, tdActCls, tdCls, tdNumCls, thActCls, thCls, thNumCls,
} from '../../components/ui'

/** Stable fallback so memos keyed on list data do not recompute every render while loading. */
const NO_ITEMS: any[] = []

type FieldType = 'text' | 'number' | 'select' | 'checkbox' | 'time' | 'date' | 'textarea' | 'days' | 'password'

interface FieldSpec {
  name: string
  label: string
  type?: FieldType
  required?: boolean
  placeholder?: string
  step?: string
  options?: Array<{ value: string; label: string }>
}

interface ColumnSpec {
  key: string
  label: string
  /** Amounts and quantities: right-aligned so the digits line up. */
  numeric?: boolean
  render?: (row: any) => ReactNode
}

interface EntityConfig {
  key: string
  label: string
  endpoint: string
  managePermission: string
  columns: ColumnSpec[]
  fields: FieldSpec[]
  /** Set when an admin can add columns to this list. */
  customTable?: CustomColumnTable
  onRowClick?: (row: any) => void
}

const yesNo = (v: any) => (v ? <Badge value="DONE">Active</Badge> : <Badge value="CANCELLED">Inactive</Badge>)
const dash = (v: any) => (v === null || v === undefined || v === '' ? '—' : String(v))

export default function MasterDataPage() {
  const { t } = useTranslation()
  // ?tab=trucks opens a tab directly (e.g. from the Users page vehicle field).
  const [tab, setTab] = useState(() => new URLSearchParams(window.location.search).get('tab') ?? 'products')
  const [selectedCustomerId, setSelectedCustomerId] = useState<number | null>(null)
  const { can } = useAuth()

  const zonesQuery = useQuery({ queryKey: ['md-zones'], queryFn: () => fetchList<any>('/api/v1/zones', { per_page: 100 }) })
  const driversQuery = useQuery({ queryKey: ['md-drivers'], queryFn: () => fetchList<any>('/api/v1/drivers', { per_page: 100 }) })
  const usersQuery = useQuery({
    queryKey: ['md-users'],
    queryFn: () => fetchList<any>('/api/v1/users', { per_page: 100 }),
    enabled: can('users.manage'),
  })

  const zones = zonesQuery.data?.items ?? []
  const drivers = driversQuery.data?.items ?? NO_ITEMS
  const users = usersQuery.data?.items ?? NO_ITEMS

  const configs: EntityConfig[] = useMemo(() => [
    {
      key: 'products', label: 'Products', endpoint: '/api/v1/products', managePermission: 'master.manage', customTable: 'products',
      columns: [
        { key: 'item_code', label: 'Item code' },
        { key: 'name', label: 'Name' },
        { key: 'delivery_type', label: 'Type', render: (r) => <Badge value={r.delivery_type} /> },
        { key: 'unit', label: 'Unit', render: (r) => dash(r.unit) },
        { key: 'carton_qty', label: 'Cartons / unit', numeric: true, render: (r) => num(r.carton_qty) },
        { key: 'weight_kg', label: 'Kg / unit', numeric: true, render: (r) => num(r.weight_kg, 2) },
        { key: 'active', label: 'Active', render: (r) => yesNo(r.active) },
      ],
      fields: [
        { name: 'item_code', label: 'Item code', required: true },
        { name: 'name', label: 'Name', required: true },
        { name: 'delivery_type', label: 'Delivery type', type: 'select', options: [{ value: 'F', label: 'Frozen (F)' }, { value: 'C', label: 'Chill (C)' }, { value: 'N', label: 'Dry (N)' }] },
        { name: 'unit', label: 'Unit' },
        { name: 'carton_qty', label: 'Cartons per unit', type: 'number', step: 'any' },
        { name: 'weight_kg', label: 'Weight (kg)', type: 'number', step: 'any' },
        { name: 'volume_carton_equiv', label: 'Volume carton equiv.', type: 'number', step: 'any' },
        { name: 'active', label: 'Active', type: 'checkbox' },
      ],
    },
    {
      key: 'customers', label: 'Customers', endpoint: '/api/v1/customers', managePermission: 'customers.manage', customTable: 'customers',
      onRowClick: (row) => setSelectedCustomerId(row.id),
      columns: [
        { key: 'customer_code', label: 'Code' },
        { key: 'name', label: 'Name' },
        { key: 'phone', label: 'Phone', render: (r) => dash(r.phone) },
        { key: 'payment_terms', label: 'Terms', render: (r) => dash(r.payment_terms) },
        { key: 'credit_limit', label: 'Credit limit', numeric: true, render: (r) => money(r.credit_limit) },
        { key: 'delivery_days', label: 'Delivery days', render: (r) => (r.delivery_days ?? []).join(', ') || '—' },
        { key: 'default_address', label: 'Default zone', render: (r) => r.default_address?.zone?.name ?? '—' },
        { key: 'active', label: 'Active', render: (r) => yesNo(r.active) },
      ],
      fields: [
        { name: 'customer_code', label: 'Customer code', required: true },
        { name: 'name', label: 'Name', required: true },
        { name: 'phone', label: 'Phone' },
        { name: 'telegram_chat_id', label: 'Telegram chat ID' },
        { name: 'payment_terms', label: 'Payment terms', type: 'select', options: [{ value: 'COD', label: 'COD' }, { value: 'CREDIT', label: 'Credit' }] },
        { name: 'credit_days', label: 'Credit days', type: 'number' },
        { name: 'credit_limit', label: 'Credit limit (USD)', type: 'number', step: 'any' },
        { name: 'default_receiving_start', label: 'Default receiving from', type: 'time' },
        { name: 'default_receiving_end', label: 'Default receiving to', type: 'time' },
        { name: 'delivery_days', label: 'Delivery days (Mon–Sun)', type: 'days' },
        { name: 'salesperson_id', label: 'Salesperson', type: 'select', options: users.map((u: any) => ({ value: String(u.id), label: `${u.name} (${u.email})` })) },
        { name: 'active', label: 'Active', type: 'checkbox' },
      ],
    },
    {
      key: 'zones', label: 'Zones', endpoint: '/api/v1/zones', managePermission: 'master.manage',
      columns: [
        { key: 'name', label: 'Zone' },
        { key: 'route_order', label: 'Route order', numeric: true },
        { key: 'notes', label: 'Notes', render: (r) => dash(r.notes) },
        { key: 'active', label: 'Active', render: (r) => yesNo(r.active) },
      ],
      fields: [
        { name: 'name', label: 'Zone name', required: true },
        { name: 'route_order', label: 'Route order', type: 'number' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
        { name: 'active', label: 'Active', type: 'checkbox' },
      ],
    },
    {
      key: 'trucks', label: 'Trucks', endpoint: '/api/v1/trucks', managePermission: 'master.manage',
      columns: [
        { key: 'plate_no', label: 'Plate' },
        { key: 'truck_type', label: 'Truck type', render: (r) => <Badge value={r.truck_type} /> },
        { key: 'capacity_cartons', label: 'Capacity (cartons)', numeric: true, render: (r) => num(r.capacity_cartons) },
        { key: 'capacity_kg', label: 'Capacity (kg)', numeric: true, render: (r) => num(r.capacity_kg, 2) },
        { key: 'max_stops', label: 'Max stops', numeric: true, render: (r) => dash(r.max_stops) },
        { key: 'default_driver', label: 'Default driver', render: (r) => r.default_driver?.name ?? '—' },
        { key: 'active', label: 'Active', render: (r) => yesNo(r.active) },
      ],
      fields: [
        { name: 'plate_no', label: 'Plate no.', required: true },
        { name: 'truck_type', label: 'Truck type', type: 'select', required: true, options: TRUCK_TYPE_OPTIONS },
        { name: 'capacity_cartons', label: 'Capacity (cartons)', type: 'number', step: 'any' },
        { name: 'capacity_kg', label: 'Capacity (kg)', type: 'number', step: 'any' },
        { name: 'max_stops', label: 'Max stops (blank = default)', type: 'number' },
        { name: 'default_driver_id', label: 'Default driver (same type as the truck)', type: 'select', options: drivers.map((d: any) => ({ value: String(d.id), label: d.driver_type ? `${d.name} (${TRUCK_TYPE_LABELS[d.driver_type]})` : d.name })) },
        { name: 'active', label: 'Active', type: 'checkbox' },
      ],
    },
    {
      key: 'drivers', label: 'Drivers', endpoint: '/api/v1/drivers', managePermission: 'master.manage',
      columns: [
        { key: 'name', label: 'Name' },
        { key: 'driver_type', label: 'Driver type', render: (r) => (r.driver_type ? <Badge value={r.driver_type} /> : 'Any') },
        { key: 'phone', label: 'Phone', render: (r) => dash(r.phone) },
        { key: 'telegram_chat_id', label: 'Telegram', render: (r) => dash(r.telegram_chat_id) },
        { key: 'user', label: 'Login', render: (r) => r.user?.email ?? (r.user_id ? `User #${r.user_id}` : 'No login') },
        { key: 'active', label: 'Active', render: (r) => yesNo(r.active) },
      ],
      fields: [
        { name: 'name', label: 'Driver name', required: true },
        { name: 'driver_type', label: 'Driver type (Dry / Frozen / Chill)', type: 'select', options: TRUCK_TYPE_OPTIONS },
        { name: 'phone', label: 'Phone (driver login)' },
        { name: 'telegram_chat_id', label: 'Telegram chat ID' },
        { name: 'user_id', label: 'Link existing user', type: 'select', options: users.map((u: any) => ({ value: String(u.id), label: `${u.name} (${u.email})` })) },
        { name: 'email', label: 'New login email (optional)', placeholder: 'driver@ckb.local' },
        { name: 'password', label: 'New login password (optional)', type: 'password' },
        { name: 'active', label: 'Active', type: 'checkbox' },
      ],
    },
    {
      key: 'holidays', label: 'Holidays', endpoint: '/api/v1/holidays', managePermission: 'master.manage',
      columns: [
        { key: 'date', label: 'Date' },
        { key: 'name', label: 'Holiday name' },
      ],
      fields: [
        { name: 'date', label: 'Date', type: 'date', required: true },
        { name: 'name', label: 'Name', required: true },
      ],
    },
  ], [drivers, users])

  const activeConfig = configs.find((c) => c.key === tab) ?? configs[0]

  return (
    <div>
      <PageHeader title={t('nav.master')} subtitle="Products, customers & branches, zones, trucks, drivers and holidays." />
      <Tabs tabs={configs.map((c) => ({ key: c.key, label: c.label }))} value={tab} onChange={setTab} />
      {tab === 'products' && can('master.manage') && <ProductImport />}
      <EntitySection key={activeConfig.key} config={activeConfig} />
      {tab === 'customers' && selectedCustomerId !== null && (
        <CustomerAddresses customerId={selectedCustomerId} zones={zones} canManage={can('customers.manage')} onClose={() => setSelectedCustomerId(null)} />
      )}
    </div>
  )
}

function defaultForm(fields: FieldSpec[]): Record<string, any> {
  const initial: Record<string, any> = {}
  for (const f of fields) {
    if (f.type === 'checkbox') initial[f.name] = true
    else if (f.type === 'days') initial[f.name] = [1, 2, 3, 4, 5, 6]
    else initial[f.name] = ''
  }
  return initial
}

function buildPayload(fields: FieldSpec[], form: Record<string, any>, editingId: number | null): Record<string, any> {
  const payload: Record<string, any> = {}
  for (const f of fields) {
    const value = form[f.name]
    if (f.type === 'checkbox') payload[f.name] = Boolean(value)
    else if (f.type === 'days') payload[f.name] = (Array.isArray(value) ? value : []).map(Number).sort((a: number, b: number) => a - b)
    else if (f.type === 'number') payload[f.name] = value === '' || value === null || value === undefined ? null : Number(value)
    else if (f.name.endsWith('_id')) payload[f.name] = value === '' || value === null || value === undefined ? null : Number(value)
    else if (f.required) payload[f.name] = value ?? ''
    else payload[f.name] = value === '' || value === undefined ? null : value
  }
  if (editingId !== null) {
    if (payload.password === null || payload.password === '') delete payload.password
    if (payload.email === null || payload.email === '') delete payload.email
  } else {
    if (!payload.password) delete payload.password
    if (!payload.email) delete payload.email
  }
  return payload
}

function EntitySection({ config }: { config: EntityConfig }) {
  const queryClient = useQueryClient()
  const { can } = useAuth()
  const canManage = can(config.managePermission)
  const { columns: customColumns, layout, error: customError } = useCustomColumns(config.customTable)
  const shownColumns = arrangeColumns(config.columns, customColumns, layout).filter((c) => !c.hidden)
  const renderCell = (key: string, row: any) => {
    const render = config.columns.find((c) => c.key === key)?.render
    return render ? render(row) : dash(row[key])
  }
  const isNumeric = (c: { key: string; custom?: { type: string } }) =>
    c.custom ? c.custom.type === 'NUMBER' : Boolean(config.columns.find((spec) => spec.key === c.key)?.numeric)
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [form, setForm] = useState<Record<string, any>>(() => defaultForm(config.fields))

  const listQuery = useQuery({
    queryKey: ['master', config.key, page, search],
    queryFn: () => fetchList<any>(config.endpoint, { page, search: search || undefined, per_page: 25 }),
  })

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = buildPayload(config.fields, form, editingId)
      if (config.customTable) payload.custom_fields = form.custom_fields ?? {}
      const res = editingId === null
        ? await api.post(config.endpoint, payload)
        : await api.put(`${config.endpoint}/${editingId}`, payload)
      return res.data.data
    },
    onSuccess: () => {
      toast.success(`${config.label.slice(0, -1)} ${editingId === null ? 'created' : 'updated'}.`)
      setShowForm(false)
      setEditingId(null)
      setForm(defaultForm(config.fields))
      void queryClient.invalidateQueries({ queryKey: ['master', config.key] })
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => (await api.delete(`${config.endpoint}/${id}`)).data,
    onSuccess: () => {
      toast.success(`${config.label.slice(0, -1)} deleted.`)
      void queryClient.invalidateQueries({ queryKey: ['master', config.key] })
    },
  })

  const openForm = (id: number | null, values: Record<string, any>) => {
    saveMutation.reset()
    setEditingId(id)
    setForm(values)
    setShowForm(true)
  }

  const closeForm = () => {
    setShowForm(false)
    setEditingId(null)
  }

  const startEdit = (row: any) => {
    const next = defaultForm(config.fields)
    for (const f of config.fields) {
      if (f.name === 'password' || f.name === 'email') next[f.name] = ''
      else if (row[f.name] !== undefined) next[f.name] = row[f.name]
    }
    next.custom_fields = { ...row.custom_fields }
    openForm(row.id, next)
  }

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }

  const setField = (name: string, value: any) => setForm((prev) => ({ ...prev, [name]: value }))

  return (
    <>
      <ErrorBox error={deleteMutation.error ?? listQuery.error ?? customError} />

      {canManage && (
        <div className="mb-4 flex flex-wrap gap-2">
          <button className={btnPrimary} onClick={() => openForm(null, defaultForm(config.fields))}><Icon name="plus" className="h-4 w-4 shrink-0" />{`New ${config.label.replace(/s$/, '').toLowerCase()}`}</button>
          {config.customTable && <ManageColumnsButton table={config.customTable} label={config.label} builtIn={config.columns} />}
        </div>
      )}

      {showForm && canManage && (
        <Modal title={`${editingId === null ? 'Create' : 'Edit'} ${config.label.toLowerCase().replace(/s$/, '')}`} closeOnBackdrop={false} onClose={closeForm}>
          <ErrorBox error={saveMutation.error} />
          <form onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {config.fields.map((f) => (
              <FieldInput key={f.name} field={layout.labels[f.name] ? { ...f, label: layout.labels[f.name] } : f} value={form[f.name]} onChange={(v) => setField(f.name, v)} />
            ))}
            {customColumns.map((c) => (
              <CustomFieldInput key={c.key} column={c} value={form.custom_fields?.[c.key]} onChange={(v) => setField('custom_fields', { ...form.custom_fields, [c.key]: v })} />
            ))}
            <div className="flex items-end gap-2">
              <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save'}</button>
              <button type="button" className={btnSecondary} onClick={closeForm}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>
            </div>
          </form>
        </Modal>
      )}

      <Card>
        <div className="border-b border-slate-100 p-3">
          <input className={inputCls} style={{ width: 260 }} placeholder={`Search ${config.label.toLowerCase()}…`} value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
          {config.key === 'customers' && <span className="ml-2 text-xs text-slate-500">Click a customer row to manage branches/addresses.</span>}
        </div>
        {listQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {shownColumns.map((c) => <th key={c.key} className={isNumeric(c) ? thNumCls : thCls}>{c.label}</th>)}
                  {canManage && <th className={thActCls}><span className="sr-only">Actions</span></th>}
                </tr>
              </thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((row: any) => (
                  <tr
                    key={row.id}
                    onClick={() => config.onRowClick?.(row)}
                    className={config.onRowClick ? rowClickCls : rowCls}
                  >
                    {shownColumns.map((c, i) => {
                      const value = c.custom ? formatCustomValue(c.custom, row.custom_fields) : renderCell(c.key, row)
                      return <td key={c.key} className={isNumeric(c) ? tdNumCls : tdCls}>{i === 0 ? <span className={strongCls}>{value}</span> : value}</td>
                    })}
                    {canManage && (
                      <td className={tdActCls}>
                        <span className="inline-flex gap-1" onClick={(e) => e.stopPropagation()}>
                          <button className={btnRow} onClick={() => startEdit(row)}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
                          <button
                            className={btnRowDanger}
                            disabled={deleteMutation.isPending}
                            onClick={() => { if (window.confirm('Delete this record?')) deleteMutation.mutate(row.id) }}
                          ><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                        </span>
                      </td>
                    )}
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && (
                  <tr><td className={tdCls} colSpan={shownColumns.length + (canManage ? 1 : 0)}><Empty text={`No ${config.label.toLowerCase()} found.`} /></td></tr>
                )}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} />
      </Card>
    </>
  )
}

function FieldInput({ field, value, onChange }: { field: FieldSpec; value: any; onChange: (v: any) => void }) {
  const type = field.type ?? 'text'
  if (type === 'days') {
    const selected: number[] = Array.isArray(value) ? value : []
    const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
    return (
      <div>
        <span className={labelCls}>{field.label}</span>
        <div className="flex flex-wrap gap-2 text-sm">
          {days.map((label, i) => {
            const day = i + 1
            return (
              <label key={day} className="flex items-center gap-1">
                <input
                  type="checkbox"
                  checked={selected.includes(day)}
                  onChange={(e) => onChange(e.target.checked ? [...selected, day] : selected.filter((d) => d !== day))}
                />
                {label}
              </label>
            )
          })}
        </div>
      </div>
    )
  }
  if (type === 'checkbox') {
    return (
      <label className="flex items-center gap-2 self-end pb-2 text-sm">
        <input type="checkbox" checked={Boolean(value)} onChange={(e) => onChange(e.target.checked)} />
        {field.label}
      </label>
    )
  }
  return (
    <div>
      <label className={labelCls}>{field.label}{field.required ? ' *' : ''}</label>
      {type === 'select' ? (
        <select className={inputCls} value={value ?? ''} onChange={(e) => onChange(e.target.value)} required={field.required}>
          <option value="">— Select —</option>
          {(field.options ?? []).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        </select>
      ) : type === 'textarea' ? (
        <textarea className={inputCls} rows={2} value={value ?? ''} onChange={(e) => onChange(e.target.value)} placeholder={field.placeholder} />
      ) : (
        <input
          className={inputCls}
          type={type === 'password' ? 'password' : type === 'number' ? 'number' : type}
          step={field.step}
          required={field.required}
          placeholder={field.placeholder}
          value={value ?? ''}
          onChange={(e) => onChange(e.target.value)}
        />
      )}
    </div>
  )
}

function CustomerAddresses({ customerId, zones, canManage, onClose }: { customerId: number; zones: any[]; canManage: boolean; onClose: () => void }) {
  const queryClient = useQueryClient()
  const formRef = useRef<HTMLFormElement>(null)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [form, setForm] = useState<Record<string, any>>({
    branch_name: '', address_code: '', address_text: '', lat: '', lng: '', zone_id: '', receiving_start: '', receiving_end: '', is_default: false,
  })

  const detailQuery = useQuery({
    queryKey: ['customer-detail', customerId],
    queryFn: () => fetchOne<any>(`/api/v1/customers/${customerId}`),
  })
  const customer = detailQuery.data

  const reset = () => {
    setEditingId(null)
    setForm({ branch_name: '', address_code: '', address_text: '', lat: '', lng: '', zone_id: '', receiving_start: '', receiving_end: '', is_default: false })
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload: Record<string, any> = {
        branch_name: form.branch_name || null,
        address_code: form.address_code || null,
        address_text: form.address_text,
        lat: form.lat === '' ? null : Number(form.lat),
        lng: form.lng === '' ? null : Number(form.lng),
        zone_id: form.zone_id === '' ? null : Number(form.zone_id),
        receiving_start: form.receiving_start || null,
        receiving_end: form.receiving_end || null,
        is_default: Boolean(form.is_default),
      }
      const res = editingId === null
        ? await api.post(`/api/v1/customers/${customerId}/addresses`, payload)
        : await api.put(`/api/v1/customers/${customerId}/addresses/${editingId}`, payload)
      return res.data.data
    },
    onSuccess: () => {
      toast.success(editingId === null ? 'Branch/address added.' : 'Branch/address updated.')
      reset()
      void queryClient.invalidateQueries({ queryKey: ['customer-detail', customerId] })
      void queryClient.invalidateQueries({ queryKey: ['master', 'customers'] })
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => (await api.delete(`/api/v1/customers/${customerId}/addresses/${id}`)).data,
    onSuccess: () => {
      toast.success('Branch/address deleted.')
      void queryClient.invalidateQueries({ queryKey: ['customer-detail', customerId] })
    },
  })

  const startEdit = (a: any) => {
    setEditingId(a.id)
    setForm({
      branch_name: a.branch_name ?? '', address_code: a.address_code ?? '', address_text: a.address_text ?? '',
      lat: a.lat ?? '', lng: a.lng ?? '', zone_id: a.zone_id ?? '',
      receiving_start: (a.receiving_start ?? '').slice(0, 5), receiving_end: (a.receiving_end ?? '').slice(0, 5),
      is_default: Boolean(a.is_default),
    })
    formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
  }

  const set = (name: string, value: any) => setForm((prev) => ({ ...prev, [name]: value }))

  return (
    <Modal
      title="Branches & delivery addresses"
      subtitle={customer && `${customer.name} (${customer.customer_code})`}
      closeOnBackdrop={false}
      onClose={onClose}
    >
      <ErrorBox error={saveMutation.error ?? deleteMutation.error} />

      {detailQuery.isLoading ? <Loading /> : (
        <div className="space-y-2">
          {(customer?.addresses ?? []).map((a: any) => (
            <div key={a.id} className="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
              <strong>{a.branch_name || a.address_code || 'Branch'}</strong>
              {a.is_default && <Badge value="DONE">Default</Badge>}
              <span className="text-slate-600">{a.address_text}</span>
              <span className="text-xs text-slate-400">{a.zone?.name ?? ''} {a.lat !== null && a.lat !== undefined ? `· ${a.lat}, ${a.lng}` : ''} {a.receiving_start ? `· ${String(a.receiving_start).slice(0, 5)}–${String(a.receiving_end ?? '').slice(0, 5)}` : ''}</span>
              {canManage && (
                <span className="ml-auto flex gap-1">
                  <button className={btnSecondary} onClick={() => startEdit(a)}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
                  <button className={btnDanger} disabled={deleteMutation.isPending} onClick={() => { if (window.confirm('Delete this branch/address?')) deleteMutation.mutate(a.id) }}><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                </span>
              )}
            </div>
          ))}
          {(customer?.addresses ?? []).length === 0 && <Empty text="No delivery addresses yet — add the first branch below (it becomes the default)." />}
        </div>
      )}

      {canManage && (
        <form ref={formRef} className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3" onSubmit={(e) => { e.preventDefault(); saveMutation.mutate() }}>
          <div><label className={labelCls}>Branch name</label><input className={inputCls} value={form.branch_name} onChange={(e) => set('branch_name', e.target.value)} /></div>
          <div><label className={labelCls}>Address code</label><input className={inputCls} value={form.address_code} onChange={(e) => set('address_code', e.target.value)} placeholder="Optional — matched from Excel" /></div>
          <div><label className={labelCls}>Zone</label>
            <select className={inputCls} value={form.zone_id ?? ''} onChange={(e) => set('zone_id', e.target.value)}>
              <option value="">— Select —</option>
              {zones.map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
            </select>
          </div>
          <div className="sm:col-span-2 xl:col-span-3"><label className={labelCls}>Address text *</label><textarea className={inputCls} rows={2} required value={form.address_text} onChange={(e) => set('address_text', e.target.value)} /></div>
          <div><label className={labelCls}>Latitude</label><input className={inputCls} type="number" step="any" value={form.lat ?? ''} onChange={(e) => set('lat', e.target.value)} /></div>
          <div><label className={labelCls}>Longitude</label><input className={inputCls} type="number" step="any" value={form.lng ?? ''} onChange={(e) => set('lng', e.target.value)} /></div>
          <div><label className={labelCls}>Receiving window</label>
            <span className="flex gap-1">
              <input type="time" className={inputCls} value={form.receiving_start ?? ''} onChange={(e) => set('receiving_start', e.target.value)} />
              <input type="time" className={inputCls} value={form.receiving_end ?? ''} onChange={(e) => set('receiving_end', e.target.value)} />
            </span>
          </div>
          <label className="flex items-center gap-2 pb-2 text-sm">
            <input type="checkbox" checked={Boolean(form.is_default)} onChange={(e) => set('is_default', e.target.checked)} /> Default address
          </label>
          <div className="flex items-end gap-2">
            <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{editingId === null ? 'Add address' : 'Save address'}</button>
            {editingId !== null && <button type="button" className={btnSecondary} onClick={reset}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel edit</button>}
          </div>
        </form>
      )}
    </Modal>
  )
}

/** Bulk product import from Excel (upsert by item_code; bad rows are listed, not fatal). */
function ProductImport() {
  const queryClient = useQueryClient()
  const [file, setFile] = useState<File | null>(null)
  const importMutation = useMutation({
    mutationFn: async () => {
      const form = new FormData()
      form.append('file', file as File)
      return (await api.post('/api/v1/products/import', form)).data.data as { created: number; updated: number; skipped?: number; errors: string[] }
    },
    onSuccess: (data) => {
      toast.success(`Products imported: ${data.created} created, ${data.updated} updated${data.errors.length > 0 ? `, ${data.errors.length} row(s) skipped` : ''}.`)
      setFile(null)
      void queryClient.invalidateQueries()
    },
  })
  const result = importMutation.data
  const { columns: customColumns } = useCustomColumns('products')
  const [showGuide, setShowGuide] = useState(false)
  const clearFile = () => { setFile(null); importMutation.reset() }

  return (
    <Card className="mb-4 overflow-hidden">
      <div className="flex flex-wrap items-center gap-4 p-4">
        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-leaf-50 text-leaf-700 ring-1 ring-leaf-200">
          <Icon name="upload" className="h-5 w-5" />
        </span>
        <div className="min-w-56 flex-1">
          <p className="text-base font-bold text-slate-900">Add or update many products at once</p>
          <p className="text-sm text-slate-600">
            Upload an Excel file (.xlsx). Products with the same item code are updated.{' '}
            <button type="button" className="font-semibold text-brand-700 hover:underline" onClick={() => setShowGuide((v) => !v)} aria-expanded={showGuide}>
              {showGuide ? 'Hide file guide' : 'What should the file look like?'}
            </button>
          </p>
        </div>

        <input
          id="product-import-file" type="file" accept=".xlsx,.xls" className="sr-only"
          onChange={(e) => { setFile(e.target.files?.[0] ?? null); importMutation.reset(); e.target.value = '' }}
        />
        {file ? (
          <div className="flex flex-wrap items-center gap-2">
            <span className="inline-flex max-w-72 items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 py-1.5 pl-3 pr-1.5 text-sm">
              <Icon name="invoice" className="h-4 w-4 shrink-0 text-leaf-700" />
              <span className="truncate font-medium text-slate-900" title={file.name}>{file.name}</span>
              <span className="shrink-0 text-slate-500">{Math.max(1, Math.round(file.size / 1024))} KB</span>
              <button type="button" className="rounded p-1 text-slate-400 hover:bg-slate-200 hover:text-slate-700" onClick={clearFile} aria-label="Remove file" disabled={importMutation.isPending}>
                <Icon name="close" className="h-3.5 w-3.5" />
              </button>
            </span>
            <button className={btnPrimary} disabled={importMutation.isPending} onClick={() => importMutation.mutate()}>
              <Icon name="upload" className="h-4 w-4 shrink-0" />{importMutation.isPending ? 'Importing…' : 'Import products'}
            </button>
          </div>
        ) : (
          <label htmlFor="product-import-file" className={`${btnSecondary} cursor-pointer`}>
            <Icon name="upload" className="h-4 w-4" /> Choose Excel file
          </label>
        )}
      </div>

      {showGuide && (
        <div className="border-t border-slate-200 bg-slate-50 px-4 py-4">
          <p className="mb-2 text-sm text-slate-700">Put these column names in the <strong>first row</strong> of the sheet, then one product per row. Only <strong>Item Code</strong> and <strong>Name</strong> are required.</p>
          <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table className="w-full text-left">
              <thead>
                <tr>{PRODUCT_IMPORT_COLUMNS.map(([name]) => <th key={name} className={thCls}>{name}</th>)}{customColumns.map((c) => <th key={c.key} className={thCls}>{c.label}</th>)}</tr>
              </thead>
              <tbody>
                <tr>{PRODUCT_IMPORT_COLUMNS.map(([name, example]) => <td key={name} className={`${tdCls} whitespace-nowrap text-slate-600`}>{example}</td>)}{customColumns.map((c) => <td key={c.key} className={`${tdCls} text-slate-400`}>optional</td>)}</tr>
              </tbody>
            </table>
          </div>
          <p className="mt-2 text-[13px] text-slate-500">Type: <strong>F</strong> = Frozen, <strong>C</strong> = Chill, <strong>N</strong> = Dry. Active: Yes or No. Leave a cell empty to keep the current value.</p>
        </div>
      )}

      {(importMutation.error || result) && (
        <div className="border-t border-slate-200 px-4 py-3">
          <ErrorBox error={importMutation.error} />
          {result && (
            <div className={`rounded-lg border px-4 py-3 text-[15px] ${result.errors.length > 0 ? 'border-amber-200 bg-amber-50' : 'border-leaf-200 bg-leaf-50'}`}>
              <p className="font-semibold text-slate-900">
                Import finished: {result.created} new product{result.created === 1 ? '' : 's'}, {result.updated} updated
                {result.errors.length > 0 && <span className="text-amber-800"> · {result.errors.length} row{result.errors.length === 1 ? '' : 's'} skipped</span>}
              </p>
              {result.errors.length > 0 && (
                <>
                  <p className="mt-1 text-sm text-slate-700">Fix these rows in the Excel file and import it again:</p>
                  <ul className="mt-1 max-h-40 list-disc overflow-y-auto pl-5 text-sm text-red-700">
                    {result.errors.map((e) => <li key={e}>{e}</li>)}
                  </ul>
                </>
              )}
            </div>
          )}
        </div>
      )}
    </Card>
  )
}

/** Column name and an example value, shown in the import guide. */
const PRODUCT_IMPORT_COLUMNS: Array<[string, string]> = [
  ['Item Code', 'FRZ-DUMPLING-1KG'], ['Name', 'Frozen Dumplings 1kg'], ['Delivery Type', 'F'], ['Unit', 'CTN'],
  ['Carton Qty', '12'], ['Weight Kg', '8'], ['Volume', '1'], ['Active', 'Yes'],
]
