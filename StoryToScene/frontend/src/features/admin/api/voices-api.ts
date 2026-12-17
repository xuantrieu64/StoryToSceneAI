import { rootApi as api } from '@/lib/api'
import type { Paginated } from './admin-api'

export type VoiceGender = 'female' | 'male' | 'neutral'
export type VoiceProvider = 'resona' | 'elevenlabs' | 'custom'
export type VoiceStatusFilter = '' | 'active' | 'inactive'

export type AdminVoice = {
  id: number
  provider_voice_id: string
  provider: VoiceProvider
  label: string
  description: string | null
  gender: VoiceGender | null
  language: string
  preview_url: string | null
  sort_order: number
  is_active: boolean
  usage_count: number
  projects_count: number
  assets_count: number
  shot_audios_count: number
  created_at: string | null
  updated_at: string | null
}

export type AdminVoiceStats = {
  total: number
  active: number
  inactive: number
  languages_count: number
  languages: string[]
  next_sort_order: number
  resona_configured: boolean
  by_gender: {
    female: number
    male: number
    neutral: number
  }
}

export type AdminVoicesListParams = {
  q?: string
  gender?: '' | VoiceGender
  language?: string
  provider?: '' | VoiceProvider
  status?: VoiceStatusFilter
  per_page?: number
  page?: number
}

export type AdminVoiceInput = {
  provider_voice_id: string
  provider: VoiceProvider
  label: string
  description: string | null
  gender: VoiceGender | null
  language: string
  preview_url: string | null
  sort_order: number
  is_active: boolean
}

export const voiceKeys = {
  all: ['admin', 'voices'] as const,
  stats: ['admin', 'voices', 'stats'] as const,
  list: (params: AdminVoicesListParams) => ['admin', 'voices', 'list', params] as const,
}

export async function fetchAdminVoiceStats(): Promise<AdminVoiceStats> {
  const { data } = await api.get<{ data: AdminVoiceStats }>('/admin/voices/stats')
  return data.data
}

export async function fetchAdminVoices(params: AdminVoicesListParams): Promise<Paginated<AdminVoice>> {
  const cleanParams = {
    ...(params.q ? { q: params.q } : {}),
    ...(params.gender ? { gender: params.gender } : {}),
    ...(params.language ? { language: params.language } : {}),
    ...(params.provider ? { provider: params.provider } : {}),
    ...(params.status ? { status: params.status } : {}),
    per_page: params.per_page ?? 15,
    page: params.page ?? 1,
  }
  const { data } = await api.get<Paginated<AdminVoice>>('/admin/voices', { params: cleanParams })
  return data
}

export async function createAdminVoice(input: AdminVoiceInput): Promise<AdminVoice> {
  const { data } = await api.post<{ data: AdminVoice }>('/admin/voices', input)
  return data.data
}

export async function updateAdminVoice(id: number, input: AdminVoiceInput): Promise<AdminVoice> {
  const { data } = await api.put<{ data: AdminVoice }>(`/admin/voices/${id}`, input)
  return data.data
}

export async function toggleAdminVoice(id: number, isActive?: boolean): Promise<AdminVoice> {
  const { data } = await api.patch<{ data: AdminVoice }>(`/admin/voices/${id}/toggle`, isActive === undefined ? {} : { is_active: isActive })
  return data.data
}

export async function deleteAdminVoice(id: number): Promise<void> {
  await api.delete(`/admin/voices/${id}`)
}

export async function reorderAdminVoices(orderedIds: number[]): Promise<void> {
  await api.post('/admin/voices/reorder', { ordered_ids: orderedIds })
}

export async function bulkAdminVoiceAction(
  ids: number[],
  action: 'activate' | 'deactivate' | 'delete',
): Promise<{ affected: number; skipped: number; message: string }> {
  const { data } = await api.post<{ affected: number; skipped: number; message: string }>('/admin/voices/bulk-action', {
    ids,
    action,
  })
  return data
}

export async function uploadVoicePreview(file: File): Promise<{ url: string; size: number; filename: string }> {
  const form = new FormData()
  form.append('audio', file)
  const { data } = await api.post<{ data: { url: string; size: number; filename: string } }>('/admin/voices/upload-preview', form)
  return data.data
}

export async function syncResonaVoices(): Promise<{ synced: number; message: string }> {
  const { data } = await api.post<{ synced: number; message: string }>('/admin/voices/sync-resona')
  return data
}
