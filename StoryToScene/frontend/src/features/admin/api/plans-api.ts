import { rootApi as api } from '@/lib/api'

export type AdminPlan = {
  id: number
  code: string
  name: string
  price_vnd: number
  duration_days: number
  max_active_projects: number
  max_story_words: number
  max_script_chars: number
  daily_ai_chats_limit: number
  daily_std_images_limit: number
  daily_prem_images_limit: number
  voice_chars_per_cycle: number
  included_video_credits: number
  is_active: boolean
  is_default_free?: boolean
  user_subscriptions_count?: number
  user_quotas_count?: number
  created_at: string | null
  updated_at?: string | null
}

export type PlanInput = Omit<
  AdminPlan,
  'id' | 'created_at' | 'updated_at' | 'is_default_free' | 'user_subscriptions_count' | 'user_quotas_count'
>

export const planKeys = {
  all: ['admin', 'plans'] as const,
}

function normalizeAdminPlan(raw: AdminPlan): AdminPlan {
  return {
    ...raw,
    id: Number(raw.id),
    price_vnd: Number(raw.price_vnd) || 0,
    duration_days: Number(raw.duration_days) || 0,
    max_active_projects: Number(raw.max_active_projects) || 0,
    max_story_words: Number(raw.max_story_words) || 0,
    max_script_chars: Number(raw.max_script_chars) || 0,
    daily_ai_chats_limit: Number(raw.daily_ai_chats_limit) || 0,
    daily_std_images_limit: Number(raw.daily_std_images_limit) || 0,
    daily_prem_images_limit: Number(raw.daily_prem_images_limit) || 0,
    voice_chars_per_cycle: Number(raw.voice_chars_per_cycle) || 0,
    included_video_credits: Number(raw.included_video_credits) || 0,
    is_active: Boolean(raw.is_active),
    is_default_free: Boolean(raw.is_default_free ?? raw.code?.toLowerCase() === 'free'),
    user_subscriptions_count:
      raw.user_subscriptions_count !== undefined ? Number(raw.user_subscriptions_count) : undefined,
    user_quotas_count: raw.user_quotas_count !== undefined ? Number(raw.user_quotas_count) : undefined,
  }
}

export async function fetchAdminPlans(): Promise<AdminPlan[]> {
  const { data } = await api.get<{ data: AdminPlan[] }>('/admin/plans')
  return (data.data ?? []).map(normalizeAdminPlan)
}

export async function createPlan(input: PlanInput): Promise<AdminPlan> {
  const { data } = await api.post<{ data: AdminPlan }>('/admin/plans', input)
  return normalizeAdminPlan(data.data)
}

export async function updatePlan(id: number, input: PlanInput): Promise<AdminPlan> {
  const { data } = await api.put<{ data: AdminPlan }>(`/admin/plans/${id}`, input)
  return normalizeAdminPlan(data.data)
}

export async function setPlanActive(id: number, isActive: boolean): Promise<AdminPlan> {
  const { data } = await api.patch<{ data: AdminPlan }>(`/admin/plans/${id}/toggle`, { is_active: isActive })
  return normalizeAdminPlan(data.data)
}

export async function deletePlan(id: number): Promise<void> {
  await api.delete(`/admin/plans/${id}`)
}
