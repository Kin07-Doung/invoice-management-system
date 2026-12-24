import { useState } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList } from '../../lib/api'
import { Badge, btnRow, Card, Empty, ErrorBox, inputCls, Loading, PageHeader, Pagination, rowCls, strongCls, tdActCls, tdCls, thActCls, thCls } from '../../components/ui'
import { toast } from '../../lib/toast'

export default function AlertsPage() {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [unresolvedOnly, setUnresolvedOnly] = useState(true)
  const [type, setType] = useState('')

  const query = useQuery({
    queryKey: ['alerts', page, unresolvedOnly, type],
    queryFn: () => fetchList<any>('/api/v1/alerts', {
      page, unresolved: unresolvedOnly ? 1 : undefined, type: type || undefined,
    }),
    refetchInterval: 30_000,
  })

  const resolveMutation = useMutation({
    mutationFn: async (id: number) => (await api.post(`/api/v1/alerts/${id}/resolve`)).data.data,
    onSuccess: () => {
      toast.success('Alert resolved.')
      void queryClient.invalidateQueries({ queryKey: ['alerts'] })
      void queryClient.invalidateQueries({ queryKey: ['alerts-open-count'] })
    },
  })

  return (
    <div>
      <PageHeader title={t('nav.alerts')} subtitle="Operational alerts addressed to you or your role. Resolving acknowledges them for the team." />
      <ErrorBox error={resolveMutation.error ?? query.error} />

      <Card className="mb-4 p-3">
        <div className="flex flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={unresolvedOnly} onChange={(e) => { setUnresolvedOnly(e.target.checked); setPage(1) }} />
            Unresolved only
          </label>
          <input className={inputCls} style={{ width: 240 }} placeholder="Filter by type (e.g. STOP_FAILED)" value={type} onChange={(e) => { setType(e.target.value); setPage(1) }} />
        </div>
      </Card>

      <Card>
        {query.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Type</th><th className={thCls}>Message</th><th className={thCls}>About</th><th className={thCls}>Sent via</th><th className={thCls}>Recipient</th><th className={thCls}>Sent</th><th className={thCls}>Status</th><th className={thActCls}><span className="sr-only">Action</span></th></tr></thead>
              <tbody>
                {(query.data?.items ?? []).map((alert: any) => (
                  <tr key={alert.id} className={`${rowCls} align-top`}>
                    <td className={tdCls}><span className={strongCls}>{alert.type}</span></td>
                    <td className={`${tdCls} min-w-64 whitespace-normal`}>{alert.message}</td>
                    <td className={tdCls}>{alert.entity_type ? `${alert.entity_type} #${alert.entity_id}` : '—'}</td>
                    <td className={tdCls}>{alert.sent_via ?? '—'}</td>
                    <td className={tdCls}>{alert.recipient_role ?? (alert.recipient_user_id ? `User #${alert.recipient_user_id}` : '—')}</td>
                    <td className={`${tdCls} whitespace-nowrap`}>{alert.sent_at ? new Date(alert.sent_at).toLocaleString() : '—'}</td>
                    <td className={tdCls}>{alert.resolved_at ? <Badge value="DONE">Resolved</Badge> : <Badge value="FAILED">Open</Badge>}</td>
                    <td className={tdActCls}>
                      {!alert.resolved_at && (
                        <button className={btnRow} disabled={resolveMutation.isPending} onClick={() => resolveMutation.mutate(alert.id)}><Icon name="check" className="h-4 w-4 shrink-0" />Resolve</button>
                      )}
                    </td>
                  </tr>
                ))}
                {(query.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={8}><Empty text="No alerts match." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={query.data?.meta} onPage={setPage} />
      </Card>
    </div>
  )
}
