import { useState, type FormEvent } from 'react'
import { useMutation } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Avatar } from '../../components/Avatar'
import { Icon } from '../../components/Icon'
import { btnPrimary, btnRowDanger, btnSecondary, Card, ErrorBox, inputCls, labelCls, PageHeader } from '../../components/ui'
import { useAuth } from '../../context/AuthContext'
import { api } from '../../lib/api'
import { toast } from '../../lib/toast'

const EMPTY_PASSWORDS = { current_password: '', password: '', password_confirmation: '' }

/** My profile: every signed-in user can change their own photo, name, phone and password. */
export default function ProfilePage() {
  const { t } = useTranslation()
  const { user, refreshUser } = useAuth()
  const [details, setDetails] = useState({ name: user?.name ?? '', phone: user?.phone ?? '' })
  const [passwords, setPasswords] = useState(EMPTY_PASSWORDS)

  const photoMutation = useMutation({
    mutationFn: async (file: File | null) => {
      if (file) {
        const data = new FormData()
        data.append('photo', file)
        await api.post('/api/v1/me/avatar', data)
      } else {
        await api.delete('/api/v1/me/avatar')
      }
    },
    onSuccess: async (_, file) => {
      await refreshUser()
      toast.success(file ? 'Your photo is saved.' : 'Your photo is removed.')
    },
  })

  const detailsMutation = useMutation({
    mutationFn: async () => (await api.put('/api/v1/me', { name: details.name, phone: details.phone || null })).data,
    onSuccess: async () => {
      await refreshUser()
      toast.success('Your details are saved.')
    },
  })

  const passwordMutation = useMutation({
    mutationFn: async () => (await api.put('/api/v1/me/password', passwords)).data,
    onSuccess: () => {
      setPasswords(EMPTY_PASSWORDS)
      toast.success('Your password is changed. Use the new password next time you log in.')
    },
  })

  const saveDetails = (e: FormEvent) => {
    e.preventDefault()
    detailsMutation.mutate()
  }
  const savePassword = (e: FormEvent) => {
    e.preventDefault()
    passwordMutation.mutate()
  }

  if (!user) return null

  return (
    <div>
      <PageHeader title={t('common.myProfile')} subtitle="Change your photo, your name and phone number, or your password." />

      <div className="space-y-4">
        <Card className="p-5">
          <ErrorBox error={photoMutation.error} />
          <div className="flex flex-wrap items-center gap-4">
            <Avatar name={user.name} url={user.avatar_url} size="lg" />
            <div className="min-w-0">
              <p className="text-base font-semibold text-slate-900">{user.name}</p>
              <p className="text-sm text-slate-500">{user.email}</p>
              <p className="mt-0.5 text-xs capitalize text-slate-400">{user.roles.join(', ')}</p>
              <div className="mt-3 flex flex-wrap gap-2">
                <label className={`${btnSecondary} ${photoMutation.isPending ? 'pointer-events-none opacity-60' : 'cursor-pointer'}`}>
                  <Icon name="upload" className="h-4 w-4 shrink-0" />
                  {photoMutation.isPending ? 'Saving…' : user.avatar_url ? 'Change photo' : 'Add photo'}
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="sr-only"
                    disabled={photoMutation.isPending}
                    onChange={(e) => {
                      const file = e.target.files?.[0]
                      e.target.value = ''
                      if (file) photoMutation.mutate(file)
                    }}
                  />
                </label>
                {user.avatar_url && (
                  <button type="button" className={btnRowDanger} disabled={photoMutation.isPending} onClick={() => photoMutation.mutate(null)}>
                    <Icon name="trash" className="h-4 w-4 shrink-0" />Remove photo
                  </button>
                )}
              </div>
              <p className="mt-1.5 text-xs text-slate-400">JPG, PNG or WEBP, up to 5 MB. The photo is saved right away.</p>
            </div>
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-4 text-base font-semibold text-slate-900">My details</h2>
          <ErrorBox error={detailsMutation.error} />
          <form onSubmit={saveDetails} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div>
              <label className={labelCls} htmlFor="profile-name">Full name *</label>
              <input id="profile-name" className={inputCls} required value={details.name} onChange={(e) => setDetails({ ...details, name: e.target.value })} />
            </div>
            <div>
              <label className={labelCls} htmlFor="profile-phone">Phone (can also be used to log in)</label>
              <input id="profile-phone" className={inputCls} value={details.phone} onChange={(e) => setDetails({ ...details, phone: e.target.value })} />
            </div>
            <div>
              <label className={labelCls} htmlFor="profile-email">Email (login name)</label>
              <input id="profile-email" className={inputCls} value={user.email ?? ''} disabled />
              <p className="mt-1 text-xs text-slate-400">To change your email, ask an admin.</p>
            </div>
            <div className="sm:col-span-2 xl:col-span-3">
              <button type="submit" className={btnPrimary} disabled={detailsMutation.isPending}>
                <Icon name="save" className="h-4 w-4 shrink-0" />{detailsMutation.isPending ? 'Saving…' : 'Save details'}
              </button>
            </div>
          </form>
        </Card>

        <Card className="p-5">
          <h2 className="mb-4 text-base font-semibold text-slate-900">Change password</h2>
          <ErrorBox error={passwordMutation.error} />
          <form onSubmit={savePassword} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div>
              <label className={labelCls} htmlFor="profile-current-password">Current password *</label>
              <input id="profile-current-password" type="password" autoComplete="current-password" className={inputCls} required
                value={passwords.current_password} onChange={(e) => setPasswords({ ...passwords, current_password: e.target.value })} />
            </div>
            <div>
              <label className={labelCls} htmlFor="profile-new-password">New password * (at least 8 characters)</label>
              <input id="profile-new-password" type="password" autoComplete="new-password" className={inputCls} required minLength={8}
                value={passwords.password} onChange={(e) => setPasswords({ ...passwords, password: e.target.value })} />
            </div>
            <div>
              <label className={labelCls} htmlFor="profile-confirm-password">Type the new password again *</label>
              <input id="profile-confirm-password" type="password" autoComplete="new-password" className={inputCls} required minLength={8}
                value={passwords.password_confirmation} onChange={(e) => setPasswords({ ...passwords, password_confirmation: e.target.value })} />
            </div>
            <div className="sm:col-span-2 xl:col-span-3">
              <button type="submit" className={btnPrimary} disabled={passwordMutation.isPending}>
                <Icon name="save" className="h-4 w-4 shrink-0" />{passwordMutation.isPending ? 'Saving…' : 'Change password'}
              </button>
            </div>
          </form>
        </Card>
      </div>
    </div>
  )
}
