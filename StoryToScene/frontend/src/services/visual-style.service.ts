import { api } from '@/lib/api'
import type { VisualStyleResponse } from '../types/visual-style'

export const visualStyleService = {
  async getAll(): Promise<VisualStyleResponse> {
    const response = await api.get<VisualStyleResponse>('/visual-styles')

    return response.data
  },
}