import { getPlans } from '@/services/planService'
import { useQuery } from '@tanstack/react-query'

export function usePlans() {
  return useQuery({
    queryKey: ['plans'],
    queryFn: getPlans,
    staleTime: 10 * 60_000,
  })
}
