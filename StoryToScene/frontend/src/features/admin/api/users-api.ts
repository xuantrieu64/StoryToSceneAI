import { rootApi as api } from '@/lib/api'
import type { Paginated } from './admin-api'

export type UserRole = 'user' | 'admin'
export type UserStatus = 'Active' | 'Suspended' | 'Banned'
export type UserStatusFilter = '' | UserStatus | 'trashed' | 'restricted'
export type UserAuthMethod = 'password' | 'google' | 'both' | 'none'

export type AdminUserPlanSummary = {
  id: number | null
  code: string
  name: string
}

export type AdminUser = {
  id: number
  name: string
  full_name: string | null
  email: string
  avatar_url: string | null
  role: UserRole
  status: UserStatus
  is_trashed: boolean
  deleted_at: string | null
  email_verified: boolean
  email_verified_at: string | null
  has_google: boolean
  has_password: boolean
  auth_method: UserAuthMethod
  two_factor_enabled: boolean
  two_factor_enabled_at: string | null
  is_online: boolean
  last_seen_at: string | null
  last_login_at: string | null
  last_login_ip: string | null
  plan: AdminUserPlanSummary
  credits: {
    available: number
    plan_credits: number
    usable_credits: number
    held_credits: number
  }
  projects_count: number
  active_tokens_count: number
  created_at: string | null
  updated_at: string | null
}

export type AdminUserDetail = AdminUser & {
  password_changed_at: string | null
  two_factor_recovery_codes_remaining: number
  quota: {
    plan: {
      id: number
      code: string
      name: string
      price_vnd: number
      duration_days: number
      max_active_projects: number
      max_story_words: number
      daily_ai_chats_limit: number
      daily_std_images_limit: number
      daily_prem_images_limit: number
      voice_chars_per_cycle: number
      included_video_credits: number
    } | null
    cycle_start_date: string | null
    cycle_end_date: string | null
    used_ai_chats: number
    used_voice_chars: number
    used_std_images_today: number
    used_prem_images_today: number
    last_daily_reset: string | null
    used_active_projects: number
  }
  wallet: {
    id: number | null
    plan_credits: number
    held_plan_credits: number
    usable_credits: number
    held_credits: number
    available_credits: number
    updated_at: string | null
  }
  recent_subscriptions: {
    id: number
    order_code: string | null
    plan_name: string | null
    plan_code: string | null
    amount_paid: number
    payment_method: string | null
    payment_status: string
    start_date: string | null
    end_date: string | null
    created_at: string | null
  }[]
  recent_credit_transactions: {
    id: number
    type: string
    plan_credits_change: number
    usable_credits_change: number
    plan_credits_after: number
    usable_credits_after: number
    created_at: string | null
  }[]
  recent_projects: {
    id: number
    title: string
    project_type: string
    status: string
    word_count: number
    created_at: string | null
    updated_at: string | null
  }[]
  recent_activities: {
    id: number
    action: string
    entity_name: string
    entity_id: string
    project_id: number | null
    ip_address: string | null
    meta_json: Record<string, unknown> | null
    created_at: string | null
  }[]
}

export type KpiStatMetric = {
  count: number
  change_pct: number
  series: number[]
}

export type AdminUserPlanOption = {
  id: number
  code: string
  name: string
  price_vnd: number
  is_active: boolean
}

export type AdminUserStats = {
  total: KpiStatMetric
  active: KpiStatMetric
  restricted: KpiStatMetric
  trashed: KpiStatMetric
  online_count: number
  plans: AdminUserPlanOption[]
}

export type AdminUsersListParams = {
  q?: string
  status?: UserStatusFilter
  role?: '' | UserRole
  plan_code?: string
  online_only?: boolean
  per_page?: number
  page?: number
}

export type StoreAdminUserInput = {
  full_name: string
  email: string
  password: string
  role: UserRole
  status: UserStatus
  email_verified: boolean
  plan_id: number | null
  initial_credits: number
}

export type UpdateAdminUserInput = {
  full_name: string
  email: string
  password?: string
  role: UserRole
  status: UserStatus
  email_verified: boolean
  plan_id: number | null
}

export const userKeys = {
  all: ['admin', 'users'] as const,
  stats: ['admin', 'users', 'stats'] as const,
  list: (params: AdminUsersListParams) => ['admin', 'users', 'list', params] as const,
  detail: (id: number) => ['admin', 'users', 'detail', id] as const,
}

export async function fetchAdminUserStats(): Promise<AdminUserStats> {
  const { data } = await api.get<{ data: AdminUserStats }>('/admin/users/stats')
  return data.data
}

export async function fetchAdminUsers(params: AdminUsersListParams): Promise<Paginated<AdminUser>> {
  const cleanParams = {
    ...(params.q ? { q: params.q } : {}),
    ...(params.status ? { status: params.status } : {}),
    ...(params.role ? { role: params.role } : {}),
    ...(params.plan_code ? { plan_code: params.plan_code } : {}),
    ...(params.online_only ? { online_only: 1 } : {}),
    per_page: params.per_page ?? 15,
    page: params.page ?? 1,
  }
  const { data } = await api.get<Paginated<AdminUser>>('/admin/users', { params: cleanParams })
  return data
}

export async function fetchAdminUserDetail(id: number): Promise<AdminUserDetail> {
  const { data } = await api.get<{ data: AdminUserDetail }>(`/admin/users/${id}`)
  return data.data
}

export async function createAdminUser(input: StoreAdminUserInput): Promise<AdminUser> {
  const { data } = await api.post<{ data: AdminUser }>('/admin/users', input)
  return data.data
}

export async function updateAdminUser(id: number, input: UpdateAdminUserInput): Promise<AdminUser> {
  const { data } = await api.put<{ data: AdminUser }>(`/admin/users/${id}`, input)
  return data.data
}

export async function updateAdminUserStatus(id: number, status: UserStatus): Promise<AdminUser> {
  const { data } = await api.patch<{ data: AdminUser }>(`/admin/users/${id}/status`, { status })
  return data.data
}

export async function deleteAdminUser(id: number, force = false): Promise<void> {
  await api.delete(`/admin/users/${id}`, { params: force ? { force: 1 } : undefined })
}

export async function restoreAdminUser(id: number): Promise<AdminUser> {
  const { data } = await api.post<{ data: AdminUser }>(`/admin/users/${id}/restore`)
  return data.data
}

export async function revokeAdminUserSessions(id: number): Promise<AdminUser> {
  const { data } = await api.post<{ data: AdminUser }>(`/admin/users/${id}/revoke-sessions`)
  return data.data
}

export async function disableAdminUserTwoFactor(id: number): Promise<AdminUser> {
  const { data } = await api.post<{ data: AdminUser }>(`/admin/users/${id}/disable-2fa`)
  return data.data
}

export async function adjustAdminUserCredits(id: number, amount: number, reason?: string): Promise<AdminUser> {
  const { data } = await api.post<{ data: AdminUser }>(`/admin/users/${id}/credits`, { amount, reason })
  return data.data
}

export async function bulkAdminUserAction(
  ids: number[],
  action: 'activate' | 'suspend' | 'ban' | 'delete' | 'restore',
): Promise<{ affected: number; message: string }> {
  const { data } = await api.post<{ affected: number; message: string }>('/admin/users/bulk-action', { ids, action })
  return data
}
