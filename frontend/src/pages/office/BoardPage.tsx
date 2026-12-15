import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { api, fetchList } from '../../lib/api'
import { Badge, Card, Empty, ErrorBox, inputCls, Loading, num, PageHeader, tdCls, thCls, todayLocal } from '../../components/ui'

const LANES = [
  { type: 'F', title: 'Frozen', accent: 'border-sky-300 bg-sky-50' },
  { type: 'C', title: 'Chill', accent: 'border-violet-300 bg-violet-50' },
  { type: 'N', title: 'Normal', accent: 'border-slate-300 bg-slate-50' },
] as const

export default function BoardPage() {
  const { t } = useTranslation()
  const [params] = useSearchParams()
  const [date, setDate] = useState(params.get('date') || todayLocal())
  const [type, setType] = useState('')
  const [zoneId, setZoneId] = useState('')

  const zonesQuery = useQuery({ queryKey: ['zones-board'], queryFn: () => fetchList<any>('/api/v1/zones', { per_page: 100 }) })
  const boardQuery = useQuery({
    queryKey: ['delivery-board', date, type, zoneId],
    queryFn: async () => {
      const res = await api.get('/api/v1/delivery-board', { params: { date, type: type || undefined, zone_id: zoneId || undefined } })
      return res.data.data
    },
  })
  const board = boardQuery.data
  const filteredQuery = boardQuery

  return (
    <div>
      <PageHeader
        title={t('nav.board')}
        subtitle="Scheduled jobs for the day, grouped by temperature lane and status."
        actions={(
          <>
            <input type="date" className={inputCls} style={{ width: 170 }} value={date} onChange={(e) => setDate(e.target.value)} />
            <select className={inputCls} style={{ width: 150 }} value={type} onChange={(e) => setType(e.target.value)}>
              <option value="">All lanes</option><option value="F">Frozen</option><option value="C">Chill</option><option value="N">Normal</option>
            </select>
            <select className={inputCls} style={{ width: 180 }} value={zoneId} onChange={(e) => setZoneId(e.target.value)}>
              <option value="">All zones</option>
              {(zonesQuery.data?.items ?? []).map((z: any) => <option key={z.id} value={z.id}>{z.name}</option>)}
            </select>
          </>
        )}
      />
      <ErrorBox error={filteredQuery.error} />
      {filteredQuery.isLoading ? <Loading /> : board ? (
        <div className="grid gap-4 xl:grid-cols-3">
          {LANES.filter((lane) => !type || type === lane.type).map((lane) => {
            const byStatus = board.lanes?.[lane.type] ?? {}
            const entries = Object.entries<any>(byStatus).filter(([, jobs]) => jobs.length > 0)
            const total = entries.reduce((sum, [, jobs]) => sum + jobs.length, 0)
            return (
              <Card key={lane.type} className={`border-t-4 p-3 ${lane.accent}`}>
                <div className="mb-3 flex items-center justify-between">
                  <h2 className="font-bold text-slate-900">{lane.title} <span className="text-slate-500">({lane.type})</span></h2>
                  <span className="text-sm text-slate-600">{total} job(s)</span>
                </div>
                {entries.length === 0 && <Empty text="No jobs in this lane." />}
                {entries.map(([status, jobs]) => (
                  <div key={status} className="mb-4">
                    <p className="mb-2"><Badge value={status} /> <span className="text-xs text-slate-500">{jobs.length}</span></p>
                    <div className="space-y-2">
                      {jobs.map((job: any) => (
                        <div key={job.id} className="rounded-lg bg-white p-3 shadow-sm ring-1 ring-slate-200">
                          <p className="text-sm font-semibold">{job.invoice?.customer?.name ?? 'Customer'}</p>
                          <p className="text-xs text-slate-500">{job.invoice?.invoice_no} · {job.invoice?.address?.zone?.name ?? ''}</p>
                          <p className="mt-1 truncate text-xs text-slate-500">{job.invoice?.address?.address_text ?? ''}</p>
                          <p className="mt-1 text-xs text-slate-600">{num(job.total_cartons)} cartons · {num(job.total_kg, 2)} kg · Attempt {job.attempt_no}</p>
                          {job.trip && <p className="mt-1 text-xs text-slate-500">Trip {job.trip.trip_no} · {job.trip.status?.replaceAll('_', ' ')}</p>}
                        </div>
                      ))}
                    </div>
                  </div>
                ))}
              </Card>
            )
          })}
        </div>
      ) : null}

      <Card className="mt-6">
        <h2 className="border-b border-slate-100 px-4 py-3 font-semibold">All jobs for {date}</h2>
        <JobsTable date={date} type={type} zoneId={zoneId} />
      </Card>
    </div>
  )
}

function JobsTable({ date, type, zoneId }: { date: string; type: string; zoneId: string }) {
  const query = useQuery({
    queryKey: ['board-jobs', date, type, zoneId],
    queryFn: () => fetchList<any>('/api/v1/delivery-jobs', { date, type: type || undefined, zone_id: zoneId || undefined, per_page: 100 }),
  })
  if (query.isLoading) return <Loading />
  return (
    <div className="overflow-x-auto">
      <table className="w-full">
        <thead><tr><th className={thCls}>Invoice</th><th className={thCls}>Customer</th><th className={thCls}>Zone</th><th className={thCls}>Type</th><th className={thCls}>Status</th><th className={thCls}>Load</th><th className={thCls}>Trip</th></tr></thead>
        <tbody>
          {(query.data?.items ?? []).map((job: any) => (
            <tr key={job.id} className="border-t border-slate-100">
              <td className={tdCls}>{job.invoice?.invoice_no ?? '—'}</td>
              <td className={tdCls}>{job.invoice?.customer?.name ?? '—'}</td>
              <td className={tdCls}>{job.invoice?.address?.zone?.name ?? '—'}</td>
              <td className={tdCls}><Badge value={job.delivery_type} /></td>
              <td className={tdCls}><Badge value={job.status} /></td>
              <td className={tdCls}>{num(job.total_cartons)} ctn · {num(job.total_kg, 2)} kg</td>
              <td className={tdCls}>{job.trip?.trip_no ?? '—'}</td>
            </tr>
          ))}
          {(query.data?.items ?? []).length === 0 && <tr><td className={tdCls} colSpan={7}><Empty text="No jobs scheduled for this date." /></td></tr>}
        </tbody>
      </table>
    </div>
  )
}
