import { api } from '@/lib/api'
import type {
  CreateSubscriptionOrderResponse,
  SubscriptionOrderListResponse,
  SubscriptionOrderResponse,
} from '@/types/subscription'

export async function getSubscriptionOrders(): Promise<SubscriptionOrderListResponse> {
  const response = await api.get<SubscriptionOrderListResponse>('/subscriptions/orders')
  return response.data
}

export async function createSubscriptionOrder(planCode: string): Promise<CreateSubscriptionOrderResponse> {
  const response = await api.post<CreateSubscriptionOrderResponse>('/subscriptions/orders', {
    plan_code: planCode,
  })
  return response.data
}

export async function getSubscriptionOrder(orderId: number): Promise<SubscriptionOrderResponse> {
  const response = await api.get<SubscriptionOrderResponse>(`/subscriptions/orders/${orderId}`)
  return response.data
}

export async function cancelSubscriptionOrder(orderId: number): Promise<SubscriptionOrderResponse> {
  const response = await api.post<SubscriptionOrderResponse>(`/subscriptions/orders/${orderId}/cancel`)
  return response.data
}
