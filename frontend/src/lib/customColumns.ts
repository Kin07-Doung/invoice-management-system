import { useQuery } from '@tanstack/react-query'
import { api } from './api'

/** Tables an admin can add columns to. */
export type CustomColumnTable = 'customers' | 'products' | 'invoices'
export type CustomColumnType = 'TEXT' | 'NUMBER' | 'DATE' | 'YES_NO' | 'LIST'

export interface CustomColumn {
  id: number
  /** Where a record keeps the value: record.custom_fields[key]. */
  key: string
  label: string
  type: CustomColumnType
  options: string[]
}

export type CustomValues = Record<string, string | number | boolean | null>

export const COLUMN_TYPE_LABELS: Record<CustomColumnType, string> = {
  TEXT: 'Text', NUMBER: 'Number', DATE: 'Date', YES_NO: 'Yes / No', LIST: 'List of choices',
}

/** How an admin arranged a table: column order, hidden columns, and new names for built-in columns. */
export interface ColumnLayout {
  order: string[]
  hidden: string[]
  labels: Record<string, string>
}

/** One column of a table as it is shown now. `custom` is set when an admin added it. */
export interface TableColumn {
  key: string
  label: string
  originalLabel: string
  hidden: boolean
  custom?: CustomColumn
}

const NO_LAYOUT: ColumnLayout = { order: [], hidden: [], labels: {} }

/** Built-in and added columns in the admin's order; columns the saved order does not know go last. */
export function arrangeColumns(builtIn: Array<{ key: string; label: string }>, added: CustomColumn[], layout: ColumnLayout): TableColumn[] {
  const position = (key: string) => {
    const index = layout.order.indexOf(key)
    return index === -1 ? layout.order.length : index
  }
  return [
    ...builtIn.map(({ key, label }) => ({ key, label: layout.labels[key] ?? label, originalLabel: label, hidden: layout.hidden.includes(key) })),
    ...added.map((custom) => ({ key: custom.key, label: custom.label, originalLabel: custom.label, hidden: layout.hidden.includes(custom.key), custom })),
  ].sort((a, b) => position(a.key) - position(b.key))
}

export const customColumnsKey = (table: CustomColumnTable | undefined) => ['custom-columns', table] as const

export function useCustomColumns(table: CustomColumnTable | undefined) {
  const query = useQuery({
    queryKey: customColumnsKey(table),
    queryFn: async () => {
      const { data } = await api.get<{ data: CustomColumn[]; layout: ColumnLayout }>('/api/v1/custom-columns', { params: { table } })
      return { columns: data.data, layout: data.layout }
    },
    enabled: table !== undefined,
  })
  return { columns: query.data?.columns ?? [], layout: query.data?.layout ?? NO_LAYOUT, error: query.error }
}

export function formatCustomValue(column: CustomColumn, values: CustomValues | undefined): string {
  const value = values?.[column.key]
  if (value === undefined || value === null || value === '') return '—'
  if (column.type === 'YES_NO') return value ? 'Yes' : 'No'
  if (column.type === 'NUMBER') return Number(value).toLocaleString('en-US', { maximumFractionDigits: 6 })
  return String(value)
}
