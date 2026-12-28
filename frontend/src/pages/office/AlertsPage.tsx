import { useState } from 'react'
import { Icon } from '../../components/Icon'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { api, fetchList } from '../../lib/api'
import { Badge, btnRow, Card, Empty, ErrorBox, fmtDateTime, inputCls, Loading, PageHeader, Pagination, rowCls, strongCls, tdActCls, tdCls, thActCls, thCls } from '../../components/ui'
import { toast } from '../../lib/toast'

/** Alert kinds in everyday words (codes come from the server's AlertService). */
const ALERT_TYPES: Record<string, string> = {
  UPLOAD_ISSUES: 'Upload problems',
  CUSTOMER_MISSING_ZONE: 'Customer has no zone',
  JOBS_UNASSIGNED: 'Jobs not on a trip',
  TRIP_APPROVED: 'Trip approved',
  STOP_FAILED: 'Delivery failed',
  JOB_FAILED_REPEATEDLY: 'Delivery failed many times',
  INVOICE_NOT_RETURNED: 'Invoice not returned',
  CASH_DIFFERENCE: 'Cash difference',
  TEMPERATURE_RETURN: 'Returned for temperature',
  LOGIN_BLOCKED: 'Login blocked',
}
const alertTypeLabel = (type: string): string => ALERT_TYPES[type] ?? type.charAt(0) + type.slice(1).toLowerCase().replaceAll('_', ' ')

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
      <PageHeader title={t('nav.alerts')} subtitle="Things that need attention. Click Resolve when it has been handled; it is then marked done for everyone." />
      <ErrorBox error={resolveMutation.error ?? query.error} />

      <Card className="mb-4 p-3">
        <div className="flex flex-wrap items-center gap-3">
          <select className={`${inputCls} w-56!`} aria-label="Kind of alert" value={type} onChange={(e) => { setType(e.target.value); setPage(1) }}>
            <option value="">All kinds of alerts</option>
            {Object.entries(ALERT_TYPES).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" checked={unresolvedOnly} onChange={(e) => { setUnresolvedOnly(e.target.checked); setPage(1) }} />
            Show only open alerts
          </label>
        </div>
      </Card>

      <Card>
        {query.isLoading ? <Loading /> : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead><tr><th className={thCls}>Alert</th><th className={thCls}>What happened</th><th className={thCls}>When</th><th className={thCls}>Status</th><th className={thActCls}><span className="sr-only">Action</span></th></tr></thead>
              <tbody>
                {(query.data?.items ?? []).map((alert: any) => (
                  <tr key={alert.id} className={`${rowCls} align-top`}>
                    <td className={tdCls}><span className={strongCls}>{alertTypeLabel(alert.type)}</span></td>
                    <td className={`${tdCls} min-w-64 whitespace-normal!`}>{alert.message}</td>
                    <td className={`${tdCls} whitespace-nowrap`}>{fmtDateTime(alert.sent_at)}</td>
                    <td className={tdCls}>{alert.resolved_at ? <Badge value="DONE">Resolved</Badge> : <Badge value="FAILED">Open</Badge>}</td>
                    <td className={tdActCls}>
                      {!alert.resolved_at && (
                        <button className={btnRow} disabled={resolveMutation.isPending} onClick={() => resolveMutation.mutate(alert.id)}><Icon name="check" className="h-4 w-4 shrink-0" />Resolve</button>
                      )}
                    </td>
                  </tr>
                ))}
                {(query.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={5}><Empty text="No alerts match." /></td></tr>}
              </tbody>
            </table>
          </div>
        )}
        <Pagination meta={query.data?.meta} onPage={setPage} />
      </Card>
    </div>
  )
}
