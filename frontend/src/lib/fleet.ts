import { useQuery } from '@tanstack/react-query'
import { api } from './api'
import type { FleetSummary } from './types'

/** Fleet capacity by type (Dry / Frozen / Chill) for one date. */
export function useFleetSummary(date: string) {
  return useQuery({
    queryKey: ['fleet-summary', date],
    queryFn: async () => (await api.get('/api/v1/fleet/summary', { params: { date } })).data.data as FleetSummary,
  })
}
