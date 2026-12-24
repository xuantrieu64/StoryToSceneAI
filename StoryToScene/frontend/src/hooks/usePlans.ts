import { getPlans } from '@/services/planService'
import { useQuery } from '@tanstack/react-query'

export function usePlans(enabled = true) {
  return useQuery({
    queryKey: ['plans'],
    queryFn: getPlans,
    enabled,
    staleTime: 10 * 60_000,
  })
}
