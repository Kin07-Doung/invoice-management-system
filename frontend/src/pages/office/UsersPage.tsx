import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { Avatar } from '../../components/Avatar'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList } from '../../lib/api'
import { useAuth } from '../../context/AuthContext'
import { Badge, btnPrimary, btnRow, btnRowDanger, btnSecondary, Card, Empty, ErrorBox, inputCls, labelCls, Loading, Modal, PageHeader, Pagination, rowCls, strongCls, Tabs, tdActCls, tdCls, thActCls, thCls, TRUCK_TYPE_LABELS, TRUCK_TYPE_OPTIONS } from '../../components/ui'
import { toast } from '../../lib/toast'
import { RolePermissions } from '../../components/RolePermissions'

const ROLES = ['admin', 'sales', 'dispatcher', 'warehouse', 'driver', 'accounting', 'management']

const LANGUAGE_NAMES: Record<string, string> = { en: 'English', kh: 'Khmer', km: 'Khmer' }

export default function UsersPage() {
  const { t } = useTranslation()
  const { user, refreshUser } = useAuth()
  const queryClient = useQueryClient()
  const [tab, setTab] = useState('users')
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [driverType, setDriverType] = useState('')
  const [showForm, setShowForm] = useState(false)
  const [editingId, setEditingId] = useState<number | null>(null)
  // Profile photo: chosen file (uploaded when the user is saved), or a request to remove the current one.
  const [photo, setPhoto] = useState<{ file: File | null; preview: string | null; current: string | null; remove: boolean }>(
    { file: null, preview: null, current: null, remove: false },
  )
  const [form, setForm] = useState<Record<string, any>>({
    name: '', email: '', phone: '', password: '', locale: 'en', telegram_chat_id: '', active: true, roles: ['sales'], driver_type: '', truck_id: '',
  })

  // Vehicles for the driver form; deliveries are known by plate number.
  const vehiclesQuery = useQuery({
    queryKey: ['users-vehicles'],
    queryFn: () => fetchList<any>('/api/v1/trucks', { per_page: 100, active: 1 }),
    enabled: showForm && (form.roles ?? []).includes('driver'),
  })
  const vehicles: any[] = vehiclesQuery.data?.items ?? []

  const listQuery = useQuery({
    queryKey: ['office-users', page, search, driverType],
    queryFn: () => fetchList<any>('/api/v1/users', { page, search: search || undefined, driver_type: driverType || undefined }),
  })

  const choosePhoto = (file: File | undefined) => {
    if (!file) return
    if (photo.preview) URL.revokeObjectURL(photo.preview)
    setPhoto((prev) => ({ ...prev, file, preview: URL.createObjectURL(file), remove: false }))
  }
  const removePhoto = () => {
    if (photo.preview) URL.revokeObjectURL(photo.preview)
    setPhoto((prev) => ({ ...prev, file: null, preview: null, remove: prev.current !== null }))
  }
  const shownPhoto = photo.preview ?? (photo.remove ? null : photo.current)

  const reset = () => {
    if (photo.preview) URL.revokeObjectURL(photo.preview)
    setPhoto({ file: null, preview: null, current: null, remove: false })
    setEditingId(null)
    setForm({ name: '', email: '', phone: '', password: '', locale: 'en', telegram_chat_id: '', active: true, roles: ['sales'], driver_type: '', truck_id: '' })
  }

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload: Record<string, any> = {
        name: form.name,
        email: form.email,
        phone: form.phone || null,
        locale: form.locale,
        telegram_chat_id: form.telegram_chat_id || null,
        active: Boolean(form.active),
        roles: form.roles,
      }
      if ((form.roles ?? []).includes('driver')) {
        payload.driver_type = form.driver_type || null
        payload.truck_id = form.truck_id ? Number(form.truck_id) : null
      }
      if (form.password) payload.password = form.password
      const res = editingId === null
        ? await api.post('/api/v1/users', payload)
        : await api.put(`/api/v1/users/${editingId}`, payload)
      const saved = res.data.data
      if (photo.file) {
        const data = new FormData()
        data.append('photo', photo.file)
        await api.post(`/api/v1/users/${saved.id}/avatar`, data)
      } else if (photo.remove) {
        await api.delete(`/api/v1/users/${saved.id}/avatar`)
      }
      if (saved.id === user?.id && (photo.file || photo.remove)) await refreshUser()
      return saved
    },
    onSuccess: () => {
      toast.success(editingId === null ? 'User created.' : 'User updated.')
      reset()
      setShowForm(false)
      void queryClient.invalidateQueries({ queryKey: ['office-users'] })
      void queryClient.invalidateQueries({ queryKey: ['md-drivers'] })
      void queryClient.invalidateQueries({ queryKey: ['users-vehicles'] })
    },
  })

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => (await api.delete(`/api/v1/users/${id}`)).data,
    onSuccess: () => {
      toast.success('User deleted.')
      void queryClient.invalidateQueries({ queryKey: ['office-users'] })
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

  const startEdit = (u: any) => {
    setEditingId(u.id)
    setForm({
      name: u.name ?? '', email: u.email ?? '', phone: u.phone ?? '', password: '',
      locale: u.locale ?? 'en', telegram_chat_id: u.telegram_chat_id ?? '',
      active: Boolean(u.active), roles: Array.isArray(u.roles) ? u.roles : [], driver_type: u.driver_type ?? '',
      truck_id: u.vehicle?.id ? String(u.vehicle.id) : '',
    })
    setPhoto({ file: null, preview: null, current: u.avatar_url ?? null, remove: false })
    openForm()
  }

  const set = (name: string, value: any) => setForm((prev) => ({ ...prev, [name]: value }))
  const toggleRole = (role: string, checked: boolean) =>
    setForm((prev) => ({
      ...prev,
      roles: checked ? [...new Set([...(prev.roles ?? []), role])] : (prev.roles ?? []).filter((r: string) => r !== role),
    }))

  const onSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }

  return (
    <div>
      <PageHeader
        title={t('nav.users')}
        subtitle="Everyone who can log in, office staff and drivers. Their role decides what they can see and do."
        actions={tab === 'users' && <button className={btnPrimary} onClick={() => { reset(); openForm() }}><Icon name="plus" className="h-4 w-4 shrink-0" />New user</button>}
      />
      {user?.roles.includes('admin') && (
        <Tabs tabs={[{ key: 'users', label: 'Users' }, { key: 'permissions', label: 'Role permissions' }]} value={tab} onChange={setTab} />
      )}
      {tab === 'permissions' ? <RolePermissions /> : <>
      <ErrorBox error={deleteMutation.error ?? listQuery.error} />

      {showForm && (
        <Modal title={editingId === null ? 'Create user' : 'Edit user'} closeOnBackdrop={false} onClose={closeForm}>
          <ErrorBox error={saveMutation.error} />
          <form onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <div className="flex items-center gap-4 sm:col-span-2 xl:col-span-3">
              <Avatar name={form.name} url={shownPhoto} size="lg" />
              <div>
                <p className={labelCls}>Profile photo</p>
                <div className="flex flex-wrap gap-2">
                  <label className={`${btnSecondary} cursor-pointer`}>
                    <Icon name="upload" className="h-4 w-4 shrink-0" />{shownPhoto ? 'Change photo' : 'Choose photo'}
                    <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(e) => { choosePhoto(e.target.files?.[0]); e.target.value = '' }} />
                  </label>
                  {shownPhoto && (
                    <button type="button" className={btnRowDanger} onClick={removePhoto}><Icon name="trash" className="h-4 w-4 shrink-0" />Remove photo</button>
                  )}
                </div>
                <p className="mt-1 text-xs text-slate-400">JPG, PNG or WEBP, up to 5 MB. Saved when you click Save user.</p>
              </div>
            </div>
            <div><label className={labelCls}>Full name *</label><input className={inputCls} required value={form.name} onChange={(e) => set('name', e.target.value)} /></div>
            <div><label className={labelCls}>Email *</label><input className={inputCls} type="email" required value={form.email} onChange={(e) => set('email', e.target.value)} /></div>
            <div><label className={labelCls}>Phone (login alternative)</label><input className={inputCls} value={form.phone ?? ''} onChange={(e) => set('phone', e.target.value)} /></div>
            <div><label className={labelCls}>Password {editingId === null ? '*' : '(blank = unchanged)'}</label><input className={inputCls} type="password" required={editingId === null} minLength={8} value={form.password} onChange={(e) => set('password', e.target.value)} autoComplete="new-password" /></div>
            <div><label className={labelCls}>Locale</label>
              <select className={inputCls} value={form.locale} onChange={(e) => set('locale', e.target.value)}>
                <option value="en">English</option><option value="kh">ខ្មែរ (Khmer)</option>
              </select>
            </div>
            <div><label className={labelCls}>Telegram chat ID</label><input className={inputCls} value={form.telegram_chat_id ?? ''} onChange={(e) => set('telegram_chat_id', e.target.value)} /></div>
            <div className="sm:col-span-2 xl:col-span-3">
              <span className={labelCls}>Roles</span>
              <div className="flex flex-wrap gap-3 text-sm capitalize">
                {ROLES.map((role) => (
                  <label key={role} className="flex items-center gap-1">
                    <input type="checkbox" checked={(form.roles ?? []).includes(role)} onChange={(e) => toggleRole(role, e.target.checked)} />
                    {role}
                  </label>
                ))}
              </div>
              <p className="mt-1 text-xs text-slate-400">Admin has full access. Driver accounts are used by the driver PWA (/driver).</p>
            </div>
            {(form.roles ?? []).includes('driver') && (
              <div>
                <label className={labelCls} htmlFor="user-driver-type">Driver type *</label>
                <select id="user-driver-type" className={inputCls} required value={form.driver_type ?? ''} onChange={(e) => set('driver_type', e.target.value)}>
                  <option value="">— Select Dry / Frozen / Chill —</option>
                  {TRUCK_TYPE_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </select>
                <p className="mt-1 text-xs text-slate-400">Which cars this driver drives. Trips only go to drivers of the same type.</p>
              </div>
            )}
            {(form.roles ?? []).includes('driver') && (
              <div>
                <label className={labelCls} htmlFor="user-vehicle">Vehicle (plate number)</label>
                <select id="user-vehicle" className={inputCls} value={form.truck_id ?? ''} onChange={(e) => {
                  const truck = vehicles.find((t: any) => String(t.id) === e.target.value)
                  setForm((prev) => ({ ...prev, truck_id: e.target.value, driver_type: prev.driver_type || truck?.truck_type || '' }))
                }}>
                  <option value="">— No vehicle —</option>
                  {vehicles
                    .filter((t: any) => !form.driver_type || t.truck_type === form.driver_type || String(t.id) === String(form.truck_id))
                    .map((t: any) => (
                      <option key={t.id} value={t.id}>
                        {t.plate_no} · {t.truck_type_label ?? TRUCK_TYPE_LABELS[t.truck_type]}
                        {t.default_driver && t.default_driver.user_id !== editingId ? ` (now: ${t.default_driver.name})` : ''}
                      </option>
                    ))}
                </select>
                <p className="mt-1 text-xs text-slate-400">Pick the vehicle this driver uses. To change a plate number or add a new vehicle, go to{' '}
                  <Link to="/app/master?tab=trucks" className="font-medium text-brand-700 hover:underline">Master Data → Trucks</Link>.</p>
              </div>
            )}
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={Boolean(form.active)} onChange={(e) => set('active', e.target.checked)} /> Active
            </label>
            <div className="flex items-end gap-2">
              <button type="submit" className={btnPrimary} disabled={saveMutation.isPending}><Icon name="save" className="h-4 w-4 shrink-0" />{saveMutation.isPending ? 'Saving…' : 'Save user'}</button>
              <button type="button" className={btnSecondary} onClick={closeForm}><Icon name="close" className="h-4 w-4 shrink-0" />Cancel</button>
            </div>
          </form>
        </Modal>
      )}

      <Card>
        <div className="flex flex-wrap gap-2 border-b border-slate-100 p-3">
          <input className={inputCls} style={{ width: 260 }} placeholder="Search name, email or phone" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
          <select className={inputCls} style={{ width: 200 }} aria-label="Driver type" value={driverType} onChange={(e) => { setDriverType(e.target.value); setPage(1) }}>
            <option value="">All users</option>
            {TRUCK_TYPE_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label} drivers</option>)}
          </select>
        </div>
        {listQuery.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Name</th><th className={thCls}>Vehicle</th><th className={thCls}>Email</th><th className={thCls}>Phone</th><th className={thCls}>Language</th><th className={thCls}>Roles</th><th className={thCls}>Driver type</th><th className={thCls}>Active</th><th className={thActCls}><span className="sr-only">Actions</span></th></tr></thead>
              <tbody>
                {(listQuery.data?.items ?? []).map((u: any) => (
                  <tr key={u.id} className={rowCls}>
                    <td className={tdCls}>
                      <span className="inline-flex items-center gap-2.5">
                        <Avatar name={u.name} url={u.avatar_url} size="sm" />
                        <span><span className={strongCls}>{u.name}</span>{user?.id === u.id && <span className="ml-1 text-xs text-slate-400">(you)</span>}</span>
                      </span>
                    </td>
                    <td className={tdCls}>{u.vehicle
                      ? <span className="inline-flex items-center gap-1.5 font-semibold text-slate-900"><Icon name="truck" className="h-4 w-4 shrink-0 text-slate-400" />{u.vehicle.plate_no}</span>
                      : (u.roles ?? []).includes('driver') ? <span className="text-xs text-amber-700">No vehicle</span> : <span className="text-slate-400">—</span>}</td>
                    <td className={tdCls}>{u.email}</td>
                    <td className={tdCls}>{u.phone || '—'}</td>
                    <td className={tdCls}>{LANGUAGE_NAMES[u.locale] ?? u.locale ?? '—'}</td>
                    <td className={tdCls}><span className="flex flex-wrap gap-1">{(u.roles ?? []).map((r: string) => <Badge key={r} value="PENDING">{r}</Badge>)}</span></td>
                    <td className={tdCls}>{u.driver_type
                      ? <Badge value={u.driver_type}>{TRUCK_TYPE_LABELS[u.driver_type] ?? u.driver_type}</Badge>
                      : (u.roles ?? []).includes('driver') ? <span className="text-xs text-amber-700">Not set</span> : <span className="text-slate-400">—</span>}</td>
                    <td className={tdCls}>{u.active ? <Badge value="DONE">Active</Badge> : <Badge value="CANCELLED">Inactive</Badge>}</td>
                    <td className={tdActCls}>
                      <span className="inline-flex gap-1">
                        <button className={btnRow} onClick={() => startEdit(u)}><Icon name="pencil" className="h-4 w-4 shrink-0" />Edit</button>
                        <button className={btnRowDanger} disabled={deleteMutation.isPending || user?.id === u.id} onClick={() => { if (window.confirm('Delete this user?')) deleteMutation.mutate(u.id) }}><Icon name="trash" className="h-4 w-4 shrink-0" />Delete</button>
                      </span>
                    </td>
                  </tr>
                ))}
                {(listQuery.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={9}><Empty text="No users found." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={listQuery.data?.meta} onPage={setPage} />
      </Card>
      </>}
    </div>
  )
}
