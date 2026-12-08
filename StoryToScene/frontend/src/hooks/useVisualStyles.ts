import { useQuery } from '@tanstack/react-query'
import { visualStyleService } from '../services/visual-style.service'

export function useVisualStyles() {
  return useQuery({
    queryKey: ['visual-styles'],
    queryFn: visualStyleService.getAll,
  })
}