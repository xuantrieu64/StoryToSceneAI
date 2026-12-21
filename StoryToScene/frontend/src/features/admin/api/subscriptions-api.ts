import { rootApi as api } from '@/lib/api'
import type { Paginated } from './admin-api'

export type AdminSubscriptionStatus =
  | 'pending'
  | 'paid'
  | 'expired'
  | 'underpaid'
  | 'cancelled'
  | 'manual_review'
  | 'refunded'

export type AdminSubscriptionTransaction = {
  id: number
  transaction_code: string
  amount: number
  ip_address: string | null
  received_at: string | null
}

export type AdminSubscriptionOrder = {
  id: number
  order_code: string
  user: {
    id: number
    name: string | null
    email: string
  } | null
  plan: {
    id: number
    code: string
    name: string
    price_vnd: number
    duration_days: number
    included_video_credits: number
  } | null
  amount_paid: number
  received_amount: number
  payment_method: string | null
  payment_status: AdminSubscriptionStatus
  transaction_code: string | null
  start_date: string | null
  end_date: string | null
  expires_at: string | null
  gateway_payload_json: Record<string, unknown> | null
  transactions?: AdminSubscriptionTransaction[]
  created_at: string | null
  updated_at: string | null
}

export type AdminSubscriptionStats = {
  total_orders: number
  paid_orders: number
  pending_orders: number
  attention_orders: number
  total_revenue_vnd: number
  unmatched_webhook_logs: number
}

export type AdminWebhookLog = {
  id: number
  provider: string
  transaction_code: string | null
  order_code: string | null
  user_subscription_id: number | null
  transfer_type: string | null
  receiving_account: string | null
  amount: number
  status: string
  ip_address: string | null
  payload_json: Record<string, unknown> | null
  processed_at: string | null
  created_at: string | null
}

export const adminSubscriptionKeys = {
  stats: ['admin', 'subscriptions', 'stats'] as const,
  orders: (params: Record<string, unknown>) => ['admin', 'subscriptions', 'orders', params] as const,
  webhookLogs: (params: Record<string, unknown>) => ['admin', 'webhook-logs', params] as const,
}

export async function fetchAdminSubscriptionStats(): Promise<AdminSubscriptionStats> {
  const { data } = await api.get<{ data: AdminSubscriptionStats }>('/admin/subscriptions/stats')
  return data.data
}

export async function fetchAdminSubscriptions(params: {
  q?: string
  status?: string
  plan_code?: string
  page?: number
  per_page?: number
}): Promise<Paginated<AdminSubscriptionOrder>> {
  const cleanParams = Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== '' && value !== undefined),
  )
  const { data } = await api.get<Paginated<AdminSubscriptionOrder>>('/admin/subscriptions', { params: cleanParams })
  return data
}

export async function manualActivateAdminSubscription(
  orderId: number,
  payload: {
    bank_transaction_code: string
    reason: string
    received_amount?: number
  },
): Promise<{ message: string; data: AdminSubscriptionOrder }> {
  const { data } = await api.post<{ message: string; data: AdminSubscriptionOrder }>(
    `/admin/subscriptions/${orderId}/manual-activate`,
    payload,
  )
  return data
}

export async function refundAdminSubscription(
  orderId: number,
  payload: {
    reason: string
    refund_reference?: string
  },
): Promise<{ message: string; data: AdminSubscriptionOrder }> {
  const { data } = await api.post<{ message: string; data: AdminSubscriptionOrder }>(
    `/admin/subscriptions/${orderId}/refund`,
    payload,
  )
  return data
}

export async function fetchAdminWebhookLogs(params: {
  q?: string
  status?: string
  page?: number
  per_page?: number
}): Promise<Paginated<AdminWebhookLog>> {
  const cleanParams = Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== '' && value !== undefined),
  )
  const { data } = await api.get<Paginated<AdminWebhookLog>>('/admin/webhook-logs', { params: cleanParams })
  return data
}
