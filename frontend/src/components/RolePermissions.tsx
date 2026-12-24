import { Fragment, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, fetchOne } from '../lib/api'
import { changePermission, parseChange, sameSet, type PermissionItem } from '../lib/rolePermissions'
import { toast } from '../lib/toast'
import { Icon } from './Icon'
import { btnPrimary, btnSecondary, Card, CardHeader, Empty, ErrorBox, Loading, rowCls, tdCls, thCls } from './ui'

interface RolePermissionData {
  permissions: PermissionItem[]
  always: string[]
  roles: Record<string, string[]>
  defaults: Record<string, string[]>
  history: Array<{ role: string | null; changed_by: string | null; changed_at: string; note: string | null }>
}

const QUERY_KEY = ['role-permissions']

/** One tick cell: the whole cell is the click target, and the box says plainly allowed / not allowed. */
function PermissionCell({ on, locked, edited, disabled, label, onChange }: {
  on: boolean; locked: boolean; edited: boolean; disabled: boolean; label: string; onChange: (on: boolean) => void
}) {
  const box = locked
    ? 'bg-slate-100 text-slate-400 ring-slate-200'
    : on
      ? 'bg-emerald-50 text-emerald-600 ring-emerald-300 group-hover:ring-emerald-500'
      : 'bg-white text-slate-300 ring-slate-200 group-hover:ring-slate-400'
  return (
    <td className={`p-0 text-center ${edited ? 'bg-amber-50' : ''}`}>
      <label className={`group flex h-full min-h-14 items-center justify-center px-3 ${locked || disabled ? 'cursor-not-allowed' : 'cursor-pointer'}`} title={locked ? 'Every role has this' : on ? 'Allowed: click to remove' : 'Not allowed: click to allow'}>
        <input type="checkbox" className="peer sr-only" checked={on} disabled={locked || disabled} aria-label={label} onChange={(e) => onChange(e.target.checked)} />
        <span className={`inline-flex h-7 w-7 items-center justify-center rounded-md ring-1 ring-inset transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 ${box} ${edited ? 'outline-2 outline-offset-2 outline-amber-400' : ''}`}>
          {on ? <Icon name="check" className="h-4 w-4" /> : <span className="text-base leading-none">–</span>}
        </span>
      </label>
    </td>
  )
}

/** Table where an admin ticks what each office role can do. Nothing changes until "Save changes". */
export function RolePermissions() {
  const queryClient = useQueryClient()
  const query = useQuery({ queryKey: QUERY_KEY, queryFn: () => fetchOne<RolePermissionData>('/api/v1/role-permissions') })
  const [draft, setDraft] = useState<Record<string, string[]>>({})

  const data = query.data
  const changed = Object.keys(draft).filter((role) => data && !sameSet(draft[role], data.roles[role]))

  const saveMutation = useMutation({
    mutationFn: async () => (await api.put('/api/v1/role-permissions', {
      roles: Object.fromEntries(changed.map((role) => [role, draft[role]])),
    })).data.data as RolePermissionData,
    onSuccess: (saved) => {
      toast.success('Role permissions saved.')
      queryClient.setQueryData(QUERY_KEY, saved)
      setDraft({})
    },
  })

  if (query.isLoading) return <Loading />
  if (!data) return <ErrorBox error={query.error} />

  const roles = Object.keys(data.roles)
  const groups = [...new Set(data.permissions.map((p) => p.group))]
  const labelOf = Object.fromEntries(data.permissions.map((p) => [p.name, p.label]))
  const of = (role: string) => draft[role] ?? data.roles[role]

  return (
    <>
      <ErrorBox error={saveMutation.error ?? query.error} />
      <Card className="mb-6">
        <CardHeader
          title="What each role can do"
          subtitle="Admin can always do everything, and only Admin manages users and settings. The Driver role is fixed for the driver app."
          actions={(
            <>
              {changed.length > 0 && <span className="text-sm text-amber-700">Not saved: <span className="capitalize">{changed.join(', ')}</span></span>}
              <button type="button" className={btnSecondary} disabled={changed.length === 0 || saveMutation.isPending} onClick={() => { saveMutation.reset(); setDraft({}) }}><Icon name="undo" className="h-4 w-4 shrink-0" />Undo</button>
              <button type="button" className={btnPrimary} disabled={changed.length === 0 || saveMutation.isPending} onClick={() => saveMutation.mutate()}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save changes'}</button>
            </>
          )}
        />
        <div className="flex flex-wrap items-center gap-x-5 gap-y-1 border-b border-slate-100 px-5 py-2 text-xs text-slate-500">
          <span className="inline-flex items-center gap-1.5"><span className="inline-flex h-4 w-4 items-center justify-center rounded bg-emerald-50 text-emerald-600 ring-1 ring-inset ring-emerald-300"><Icon name="check" className="h-3 w-3" /></span>Allowed</span>
          <span className="inline-flex items-center gap-1.5"><span className="inline-flex h-4 w-4 items-center justify-center rounded bg-white text-slate-300 ring-1 ring-inset ring-slate-200">–</span>Not allowed</span>
          <span className="inline-flex items-center gap-1.5"><span className="h-4 w-4 rounded bg-amber-50 ring-2 ring-amber-400" />Changed, not saved yet</span>
          <span>Click a box to change it. Needed permissions are ticked for you.</span>
        </div>
        <div className="overflow-x-auto lg:overflow-visible">
          <table className="w-full border-separate border-spacing-0">
            <thead>
              <tr>
                <th className={`border-b-2 border-slate-200 bg-slate-100 text-sm font-bold text-slate-800 px-4 py-2.5 sticky left-0 z-20 min-w-72 text-center align-middle lg:top-16`}>Permission</th>
                {roles.map((role) => {
                  const count = of(role).filter((name) => labelOf[name]).length
                  const custom = !sameSet(of(role), data.defaults[role])
                  return (
                    <th key={role} className={`border-b-2 border-slate-200 bg-slate-100 text-sm font-bold text-slate-800 px-4 py-2.5 z-10 min-w-28 text-center align-top lg:sticky lg:top-16`}>
                      <span className="block text-sm font-semibold capitalize tracking-normal text-slate-800">{role}</span>
                      <span className="block font-normal normal-case tracking-normal text-slate-500">{count} of {data.permissions.length}</span>
                      <span className="block h-4">
                        {custom && <button type="button" className="inline-flex items-center gap-1 text-[11px] font-medium normal-case tracking-normal text-brand-700 hover:underline" onClick={() => setDraft({ ...draft, [role]: data.defaults[role] })}><Icon name="undo" className="h-3.5 w-3.5 shrink-0" />Reset to default</button>}
                      </span>
                    </th>
                  )
                })}
              </tr>
            </thead>
            <tbody>
              {groups.map((group) => (
                <Fragment key={group}>
                  <tr>
                    <th colSpan={roles.length + 1} className="border-b border-slate-200 bg-slate-50 px-4 py-2 text-left text-sm font-bold text-slate-700">{group}</th>
                  </tr>
                  {data.permissions.filter((p) => p.group === group).map((permission) => (
                    <tr key={permission.name} className="hover:bg-slate-50/70 [&>*]:border-b [&>*]:border-slate-100">
                      <td className={`${tdCls} sticky left-0 z-[5] bg-white`}>
                        <div className="font-medium text-slate-900">{permission.label}</div>
                        <div className="mt-0.5 text-xs text-slate-500">{permission.opens}</div>
                        {permission.requires.length > 0 && (
                          <div className="mt-0.5 text-xs text-slate-400">Needs: {permission.requires.map((name) => labelOf[name]).join(', ')}</div>
                        )}
                      </td>
                      {roles.map((role) => {
                        const on = of(role).includes(permission.name)
                        return (
                          <PermissionCell
                            key={role}
                            on={on}
                            locked={data.always.includes(permission.name)}
                            edited={on !== data.roles[role].includes(permission.name)}
                            disabled={saveMutation.isPending}
                            label={`${role}: ${permission.label}`}
                            onChange={(checked) => setDraft({ ...draft, [role]: changePermission(data.permissions, of(role), permission.name, checked) })}
                          />
                        )
                      })}
                    </tr>
                  ))}
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      </Card>

      <Card>
        <CardHeader title="Last changes" subtitle="Who changed a role, and what was added or removed." />
        {data.history.length === 0 ? <Empty text="No role has been changed yet." /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>When</th><th className={thCls}>Who</th><th className={thCls}>Role</th><th className={thCls}>Change</th></tr></thead>
              <tbody>
                {data.history.map((row, i) => {
                  const change = parseChange(row.note)
                  return (
                    <tr key={i} className={`${rowCls} align-top`}>
                      <td className={`${tdCls} whitespace-nowrap text-slate-500`}>{new Date(row.changed_at).toLocaleString()}</td>
                      <td className={`${tdCls} whitespace-nowrap`}>{row.changed_by ?? '—'}</td>
                      <td className={`${tdCls} font-medium capitalize text-slate-900`}>{row.role ?? '—'}</td>
                      <td className={tdCls}>
                        <div className="flex flex-wrap gap-1.5">
                          {change.added.map((name) => <span key={`a-${name}`} className="rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-200">+ {name}</span>)}
                          {change.removed.map((name) => <span key={`r-${name}`} className="rounded-md bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">− {name}</span>)}
                          {change.added.length + change.removed.length === 0 && <span className="whitespace-pre-line">{row.note}</span>}
                        </div>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </>
  )
}
