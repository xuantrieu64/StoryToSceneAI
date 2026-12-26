import { rootApi as api } from '@/lib/api'

export type AiTaskType = 'chat' | 'portrait' | 'frame' | 'tts' | 'video' | 'export'
export type AiProviderHealthStatus = 'ok' | 'low_credit' | 'error' | 'disabled'

export type AdminSystemSettings = {
  app_ai_enabled: boolean
  maintenance_message: string | null
  credit_face_value_vnd: number
  default_margin_pct: number
  updated_at: string | null
  recalculated_models?: number
}

export type AdminAiProvider = {
  id: number
  provider_name: string
  is_active: boolean
  monthly_budget_vnd: number | null
  used_budget_vnd: number
  remaining_budget_vnd: number | null
  usage_percent: number
  alert_threshold_pct: number
  health_status: AiProviderHealthStatus
  last_error_message: string | null
  budget_reset_at: string | null
  models_count: number
}

export type AdminAiModel = {
  id: number
  provider_id: number
  provider_name: string | null
  model_code: string
  display_name: string | null
  model_type: string
  task_type: AiTaskType | null
  driver_key: string | null
  is_default_for_task: boolean
  tier: string | null
  credits_per_unit: number
  provider_cost_vnd: number
  margin_pct: number | null
  pricing_unit: 'per_clip' | 'per_5s' | 'per_second' | 'per_1k_chars' | 'per_job' | 'per_turn'
  is_active: boolean
  sort_order: number
  config_json: Record<string, unknown> | null
}

export type AdminAiModelPreset = {
  task_type: AiTaskType
  driver_key: string
  model_code: string
  display_name: string
  tier: string | null
  provider_cost_vnd: number
  credits_per_unit: number
  pricing_unit: 'per_clip' | 'per_5s' | 'per_second' | 'per_1k_chars' | 'per_job' | 'per_turn'
  description: string
  config_json: Record<string, unknown> | null
}

export type AdminAiDriverOption = {
  value: string
  label: string
  tasks?: AiTaskType[]
}

export type AdminAiModelsResponse = {
  models: AdminAiModel[]
  settings: {
    credit_face_value_vnd: number
    default_margin_pct: number
  }
  task_types: { value: AiTaskType; label: string }[]
  drivers: AdminAiDriverOption[]
  model_presets?: AdminAiModelPreset[]
}

export type AdminAiModelInput = {
  provider_id?: number | null
  task_type: AiTaskType
  driver_key: string
  model_code: string
  display_name: string
  provider_cost_vnd: number
  credits_per_unit?: number | null
  margin_pct?: number | null
  pricing_unit: 'per_clip' | 'per_5s' | 'per_second' | 'per_1k_chars' | 'per_job' | 'per_turn'
  tier?: string | null
  is_default_for_task?: boolean
  is_active?: boolean
}

export type AdminAiUsageLogItem = {
  id: number
  task_type: string
  credits_charged: number
  provider_cost_vnd: number
  status: 'success' | 'failed'
  error_message: string | null
  user: { id: number; full_name: string; email: string } | null
  project: { id: number; title: string } | null
  provider_name: string | null
  model_code: string | null
  model_display_name: string | null
  ai_job_id: string | null
  created_at: string | null
}

export type AdminAiUsageResponse = {
  summary: {
    total_requests: number
    success_requests: number
    failed_requests: number
    total_credits_charged: number
    total_credits_value_vnd: number
    total_provider_cost_vnd: number
    estimated_margin_vnd: number
    credit_face_value_vnd: number
  }
  recent_errors: AdminAiUsageLogItem[]
  logs: AdminAiUsageLogItem[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export type AdminCreditTransactionItem = {
  id: number
  type: string
  task_type: string | null
  provider_cost_vnd: number
  plan_credits_change: number
  held_plan_credits_change: number
  usable_credits_change: number
  held_credits_change: number
  plan_credits_after: number
  usable_credits_after: number
  unique_key: string
  user: { id: number; full_name: string; email: string } | null
  created_at: string | null
}

export type AdminCreditPackage = {
  id: number
  code: string
  name: string
  price_vnd: number
  credit_amount: number
  is_featured: boolean
  is_active: boolean
}

export type AdminCreditPurchase = {
  id: number
  order_code: string | null
  user: { id: number; full_name: string; email: string } | null
  package_name: string | null
  credit_amount: number
  amount_paid: number
  received_amount: number
  payment_status: string
  paid_at: string | null
  created_at: string | null
}

export const aiAdminKeys = {
  settings: ['admin', 'ai', 'settings'] as const,
  providers: ['admin', 'ai', 'providers'] as const,
  models: ['admin', 'ai', 'models'] as const,
  usage: (filters: Record<string, unknown>) => ['admin', 'ai', 'usage', filters] as const,
  reservations: (filters: Record<string, unknown>) => ['admin', 'ai', 'reservations', filters] as const,
  transactions: (filters: Record<string, unknown>) => ['admin', 'credits', 'transactions', filters] as const,
  creditPackages: ['admin', 'credits', 'packages'] as const,
}

export async function fetchAiSystemSettings(): Promise<AdminSystemSettings> {
  const { data } = await api.get<{ data: AdminSystemSettings }>('/admin/ai/settings')
  return data.data
}

export async function updateAiSystemSettings(
  input: Partial<AdminSystemSettings> & { recalculate_models?: boolean },
): Promise<AdminSystemSettings> {
  const { data } = await api.put<{ data: AdminSystemSettings }>('/admin/ai/settings', input)
  return data.data
}

export async function fetchAiProviders(): Promise<AdminAiProvider[]> {
  const { data } = await api.get<{ data: AdminAiProvider[] }>('/admin/ai/providers')
  return data.data ?? []
}

export async function updateAiProvider(
  id: number,
  input: Partial<{
    is_active: boolean
    monthly_budget_vnd: number | null
    alert_threshold_pct: number
    health_status: AiProviderHealthStatus
    last_error_message: string | null
  }>,
): Promise<AdminAiProvider> {
  const { data } = await api.put<{ data: AdminAiProvider }>(`/admin/ai/providers/${id}`, input)
  return data.data
}

export async function toggleAiProvider(id: number, isActive: boolean): Promise<AdminAiProvider> {
  const { data } = await api.patch<{ data: AdminAiProvider }>(`/admin/ai/providers/${id}/toggle`, { is_active: isActive })
  return data.data
}

export async function resetAiProviderBudget(id: number): Promise<AdminAiProvider> {
  const { data } = await api.post<{ data: AdminAiProvider }>(`/admin/ai/providers/${id}/reset-budget`)
  return data.data
}

export async function fetchAiModels(): Promise<AdminAiModelsResponse> {
  const { data } = await api.get<{ data: AdminAiModelsResponse }>('/admin/ai/models')
  return data.data
}

export async function createAiModel(input: AdminAiModelInput): Promise<AdminAiModel> {
  const { data } = await api.post<{ data: AdminAiModel }>('/admin/ai/models', input)
  return data.data
}

export async function updateAiModel(id: number, input: Partial<AdminAiModelInput>): Promise<AdminAiModel> {
  const { data } = await api.put<{ data: AdminAiModel }>(`/admin/ai/models/${id}`, input)
  return data.data
}

export async function toggleAiModel(id: number, isActive: boolean): Promise<AdminAiModel> {
  const { data } = await api.patch<{ data: AdminAiModel }>(`/admin/ai/models/${id}/toggle`, { is_active: isActive })
  return data.data
}

export async function setDefaultAiModel(id: number): Promise<AdminAiModel> {
  const { data } = await api.patch<{ data: AdminAiModel }>(`/admin/ai/models/${id}/set-default`)
  return data.data
}

export async function deleteAiModel(id: number): Promise<void> {
  await api.delete(`/admin/ai/models/${id}`)
}

export async function fetchAiUsageAnalytics(filters: {
  task_type?: string
  provider_id?: string
  status?: string
  date_from?: string
  date_to?: string
  q?: string
  page?: number
}): Promise<AdminAiUsageResponse> {
  const { data } = await api.get<{ data: AdminAiUsageResponse }>('/admin/ai/usage', { params: filters })
  return data.data
}

export async function fetchAdminCreditTransactions(filters: {
  type?: string
  task_type?: string
  q?: string
  page?: number
}): Promise<{ data: AdminCreditTransactionItem[]; meta: { current_page: number; last_page: number; total: number } }> {
  const { data } = await api.get<{
    data: AdminCreditTransactionItem[]
    meta: { current_page: number; last_page: number; total: number }
  }>('/admin/credits/transactions', { params: filters })
  return data
}

export async function fetchAdminCreditPackages(): Promise<{
  packages: AdminCreditPackage[]
  purchases: AdminCreditPurchase[]
}> {
  const { data } = await api.get<{ data: { packages: AdminCreditPackage[]; purchases: AdminCreditPurchase[] } }>(
    '/admin/credits/packages',
  )
  return data.data
}

export async function saveAdminCreditPackage(
  id: number | null,
  input: Omit<AdminCreditPackage, 'id'>,
): Promise<AdminCreditPackage> {
  if (id === null) {
    const { data } = await api.post<{ data: AdminCreditPackage }>('/admin/credits/packages', input)
    return data.data
  }
  const { data } = await api.put<{ data: AdminCreditPackage }>(`/admin/credits/packages/${id}`, input)
  return data.data
}

export type AdminReservationTimelineEvent = {
  source: 'ledger' | 'provider_log'
  type: string
  task_type: string | null
  plan_delta?: number
  usable_delta?: number
  held_plan_delta?: number
  held_usable_delta?: number
  credits_charged?: number
  provider_cost_vnd: number
  provider_name?: string | null
  model_code?: string | null
  error_message?: string | null
  created_at: string | null
}

export type AdminAiReservationItem = {
  id: string
  status: 'holding' | 'committed' | 'released'
  ai_job_id: string | null
  job_type: string | null
  job_status: string | null
  job_progress: number
  job_error: string | null
  task_type: string | null
  user: { id: number; full_name: string; email: string } | null
  wallet: {
    plan_credits: number
    usable_credits: number
    available_credits: number
    held_total: number
  } | null
  project: { id: number; title: string } | null
  model: {
    model_code: string
    display_name: string | null
    credits_per_unit: number
    pricing_unit: string | null
  } | null
  provider: {
    id: number
    provider_name: string
    used_budget_vnd: number
    monthly_budget_vnd: number | null
  } | null
  held_initial_credits: number
  held_initial_plan: number
  held_initial_purchased: number
  held_remaining_credits: number
  user_charged_credits: number
  user_charged_plan: number
  user_charged_purchased: number
  user_refunded_credits: number
  provider_cost_vnd: number
  is_expired: boolean
  expires_at: string | null
  finished_at: string | null
  created_at: string | null
  timeline: AdminReservationTimelineEvent[]
}

export type AdminAiReservationsResponse = {
  summary: {
    holding_credits: number
    holding_count: number
    expired_holding_count: number
    committed_credits: number
    released_credits: number
    video_holding_credits: number
    video_committed_credits: number
    total_provider_cost_vnd: number
    providers: {
      id: number
      provider_name: string
      used_budget_vnd: number
      monthly_budget_vnd: number | null
      health_status: AiProviderHealthStatus
    }[]
  }
  reservations: AdminAiReservationItem[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export async function fetchAdminAiReservations(filters: {
  status?: string
  task_type?: string
  q?: string
  page?: number
}): Promise<AdminAiReservationsResponse> {
  const { data } = await api.get<{ data: AdminAiReservationsResponse }>('/admin/ai/reservations', { params: filters })
  return data.data
}

export async function releaseAdminReservation(id: string): Promise<{ message: string }> {
  const { data } = await api.post<{ message: string }>(`/admin/ai/reservations/${id}/release`)
  return data
}

export async function reconcileAdminReservations(): Promise<{ message: string; data: { released_count: number } }> {
  const { data } = await api.post<{ message: string; data: { released_count: number } }>('/admin/ai/reservations/reconcile')
  return data
}
