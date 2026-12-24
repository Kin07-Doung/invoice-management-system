import { useId, useRef, useState, type FormEvent } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useAuth } from '../context/AuthContext'
import { api } from '../lib/api'
import {
  arrangeColumns, COLUMN_TYPE_LABELS, customColumnsKey, useCustomColumns,
  type ColumnLayout, type CustomColumn, type CustomColumnTable, type CustomColumnType, type CustomValues, type TableColumn,
} from '../lib/customColumns'
import { toast } from '../lib/toast'
import { Icon } from './Icon'
import { btnPrimary, btnRow, btnRowDanger, btnSecondary, ErrorBox, inputCls, labelCls, Modal, rowCls, rowSelectedCls, strongCls, tdActCls, tdCls, thActCls, thCls } from './ui'

/** Form input for one added column. Emits null when it is left empty. */
export function CustomFieldInput({ column, value, onChange }: {
  column: CustomColumn; value: CustomValues[string] | undefined; onChange: (value: CustomValues[string]) => void
}) {
  const id = useId()
  const text = value === null || value === undefined ? '' : String(value)
  // Keep showing a choice this record already has, even if an admin has removed it from the list.
  const choices = text !== '' && !column.options.includes(text) ? [...column.options, text] : column.options

  return (
    <div>
      <label className={labelCls} htmlFor={id}>{column.label}</label>
      {column.type === 'YES_NO' ? (
        <select id={id} className={inputCls} value={text} onChange={(e) => onChange(e.target.value === '' ? null : e.target.value === 'true')}>
          <option value="">— Select —</option><option value="true">Yes</option><option value="false">No</option>
        </select>
      ) : column.type === 'LIST' ? (
        <select id={id} className={inputCls} value={text} onChange={(e) => onChange(e.target.value || null)}>
          <option value="">— Select —</option>
          {choices.map((choice) => <option key={choice} value={choice}>{choice}</option>)}
        </select>
      ) : (
        <input
          id={id}
          className={inputCls}
          type={column.type === 'NUMBER' ? 'number' : column.type === 'DATE' ? 'date' : 'text'}
          step="any"
          maxLength={column.type === 'TEXT' ? 500 : undefined}
          value={text}
          onChange={(e) => onChange(e.target.value || null)}
        />
      )}
    </div>
  )
}

/** Button with the pop-up where an admin adds, renames, moves, hides and deletes the columns of one table. */
export function ManageColumnsButton({ table, label, builtIn }: { table: CustomColumnTable; label: string; builtIn: Array<{ key: string; label: string }> }) {
  const { can } = useAuth()
  const [open, setOpen] = useState(false)
  if (!can('settings.manage')) return null
  return (
    <>
      <button type="button" className={btnSecondary} onClick={() => setOpen(true)}><Icon name="settings" className="h-4 w-4" />Manage columns</button>
      {open && <ColumnManager table={table} label={label} builtIn={builtIn} onClose={() => setOpen(false)} />}
    </>
  )
}

const EMPTY_FORM = { label: '', type: 'TEXT' as CustomColumnType, choices: '' }

function ColumnManager({ table, label, builtIn, onClose }: {
  table: CustomColumnTable; label: string; builtIn: Array<{ key: string; label: string }>; onClose: () => void
}) {
  const queryClient = useQueryClient()
  const { columns: added, layout, error } = useCustomColumns(table)
  const columns = arrangeColumns(builtIn, added, layout)
  const formRef = useRef<HTMLFormElement>(null)
  const [editing, setEditing] = useState<TableColumn | null>(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const isBuiltIn = editing !== null && editing.custom === undefined

  const startForm = (column: TableColumn | null) => {
    saveMutation.reset()
    setEditing(column)
    setForm(column
      ? { label: column.label, type: column.custom?.type ?? 'TEXT', choices: column.custom?.options.join('\n') ?? '' }
      : EMPTY_FORM)
  }
  const startEdit = (column: TableColumn) => {
    startForm(column)
    formRef.current?.scrollIntoView({ block: 'nearest' })
    formRef.current?.querySelector('input')?.focus()
  }
  const refresh = () => queryClient.invalidateQueries({ queryKey: customColumnsKey(table) })
  const putLayout = (change: Partial<ColumnLayout>) => api.put(`/api/v1/column-layouts/${table}`, {
    order: columns.map((c) => c.key), hidden: columns.filter((c) => c.hidden).map((c) => c.key), labels: layout.labels, ...change,
  })

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (editing !== null && editing.custom === undefined) {
        const { [editing.key]: _old, ...labels } = layout.labels
        const name = form.label.trim()
        return putLayout({ labels: name === editing.originalLabel ? labels : { ...labels, [editing.key]: name } })
      }
      const options = form.type === 'LIST' ? form.choices.split('\n').map((choice) => choice.trim()).filter(Boolean) : undefined
      const body = { label: form.label, type: form.type, options }
      return editing?.custom
        ? api.put(`/api/v1/custom-columns/${editing.custom.id}`, body)
        : api.post('/api/v1/custom-columns', { ...body, table })
    },
    onSuccess: async () => {
      toast.success(editing === null ? `Column "${form.label.trim()}" added to ${label}.` : `Column "${form.label.trim()}" updated.`)
      startForm(null)
      await refresh()
      // Changing a type also converts the values in the list.
      void queryClient.invalidateQueries({ queryKey: table === 'invoices' ? ['invoices'] : ['master', table] })
    },
  })

  const layoutMutation = useMutation({
    mutationFn: async ({ change }: { change: Partial<ColumnLayout>; done: string }) => putLayout(change),
    onSuccess: async (_data, { done }) => {
      toast.success(done)
      await refresh()
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (column: CustomColumn) => api.delete(`/api/v1/custom-columns/${column.id}`),
    onSuccess: (_data, column) => {
      toast.success(`Column "${column.label}" deleted.`)
      if (editing?.key === column.key) startForm(null)
      void refresh()
    },
  })

  const move = (index: number, step: -1 | 1) => {
    if (layoutMutation.isPending) return
    const order = columns.map((c) => c.key)
    order.splice(index + step, 0, ...order.splice(index, 1))
    layoutMutation.mutate({ change: { order }, done: 'Column order saved.' })
  }
  const toggle = (column: TableColumn) => {
    if (layoutMutation.isPending) return
    const hidden = columns.filter((c) => (c.key === column.key ? !c.hidden : c.hidden)).map((c) => c.key)
    layoutMutation.mutate({ change: { hidden }, done: `Column "${column.label}" is now ${column.hidden ? 'shown' : 'hidden'}.` })
  }

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }
  const iconBtn = 'rounded-md border border-slate-200 p-1 text-slate-600 hover:bg-slate-50 disabled:pointer-events-none disabled:opacity-30'

  return (
    <Modal title={`Columns of ${label}`} subtitle="Changes are for everyone who can open this list." closeOnBackdrop={false} onClose={onClose}>
      <ErrorBox error={saveMutation.error ?? layoutMutation.error ?? deleteMutation.error ?? error} />
      <form ref={formRef} onSubmit={onSubmit} className="rounded-lg border border-slate-200 p-4">
        <h3 className="mb-3 font-semibold">{editing === null ? 'New column' : `Edit column "${editing.label}"`}</h3>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label className={labelCls} htmlFor="column-name">Column name *</label>
            <input id="column-name" className={inputCls} required maxLength={60} value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
          </div>
          {!isBuiltIn && (
            <div>
              <label className={labelCls} htmlFor="column-type">Type of data</label>
              <select id="column-type" className={inputCls} value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value as CustomColumnType })}>
                {Object.entries(COLUMN_TYPE_LABELS).map(([type, text]) => <option key={type} value={type}>{text}</option>)}
              </select>
            </div>
          )}
          {!isBuiltIn && form.type === 'LIST' && (
            <div className="sm:col-span-2">
              <label className={labelCls} htmlFor="column-choices">Choices, one on each line *</label>
              <textarea id="column-choices" className={inputCls} rows={4} required value={form.choices} onChange={(e) => setForm({ ...form, choices: e.target.value })} />
            </div>
          )}
        </div>
        {isBuiltIn ? (
          <p className="mt-3 text-xs text-slate-500">
            Original name: {editing.originalLabel}. Only the name on screen changes; Excel files keep using the original header.
            {editing.label !== editing.originalLabel && <> <button type="button" className="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline" onClick={() => setForm({ ...form, label: editing.originalLabel })}><Icon name="undo" className="h-3.5 w-3.5 shrink-0" />Use original name</button></>}
          </p>
        ) : editing?.custom && form.type !== editing.custom.type ? (
          <p className="mt-3 text-xs text-slate-500">Existing values are converted to the new type. If one does not fit, nothing is changed and you will see which record to fix.</p>
        ) : table !== 'customers' && (
          <p className="mt-3 text-xs text-slate-500">The Excel {table === 'products' ? 'product import' : 'upload'} fills this column when the file has a header with the same name.</p>
        )}
        <div className="mt-4 flex gap-2">
          <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : editing === null ? 'Add column' : 'Save column'}</button>
          {editing !== null && <button type="button" className={btnSecondary} onClick={() => startForm(null)}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>}
        </div>
      </form>

      <div className="mt-5 overflow-x-auto rounded-lg border border-slate-200">
        <table className="w-full">
          <thead><tr><th className={thCls}>Order</th><th className={thCls}>Column</th><th className={thCls}>Original name</th><th className={thCls}>Type</th><th className={thCls}>Choices</th><th className={thCls}>Show in table</th><th className={thActCls}><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>
            {columns.map((column, index) => (
              <tr key={column.key} className={`${rowCls} ${editing?.key === column.key ? rowSelectedCls : ''}`}>
                <td className={tdCls}>
                  <span className="flex gap-1">
                    <button type="button" className={iconBtn} disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Move ${column.label} up`}><Icon name="chevronDown" className="h-4 w-4 rotate-180" /></button>
                    <button type="button" className={iconBtn} disabled={index === columns.length - 1} onClick={() => move(index, 1)} aria-label={`Move ${column.label} down`}><Icon name="chevronDown" className="h-4 w-4" /></button>
                  </span>
                </td>
                <td className={tdCls}><span className={strongCls}>{column.label}</span></td>
                <td className={tdCls}>{column.label !== column.originalLabel ? column.originalLabel : <span className="text-slate-400">—</span>}</td>
                <td className={tdCls}>
                  {column.custom ? COLUMN_TYPE_LABELS[column.custom.type] : <span className="text-slate-400">System column</span>}
                </td>
                <td className={`${tdCls} max-w-56 truncate`} title={column.custom?.options.join(', ')}>{(column.custom?.options.length ?? 0) > 0 ? column.custom?.options.join(', ') : <span className="text-slate-400">—</span>}</td>
                <td className={tdCls}><input type="checkbox" checked={!column.hidden} onChange={() => toggle(column)} aria-label={`Show ${column.label} in the table`} /></td>
                <td className={tdActCls}>
                  <span className="inline-flex gap-1">
                    <button type="button" className={btnRow} onClick={() => startEdit(column)}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
                    {column.custom && (
                      <button
                        type="button"
                        className={btnRowDanger}
                        disabled={deleteMutation.isPending}
                        onClick={() => { if (window.confirm(`Delete the column "${column.label}"? Its data will no longer show in ${label}.`)) deleteMutation.mutate(column.custom as CustomColumn) }}
                      ><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                    )}
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Modal>
  )
}
