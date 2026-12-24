import { api } from '@/lib/api'
import type {
  CreateSubscriptionOrderResponse,
  CreditPackageItem,
  CreditTopupOrder,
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

export async function getCreditPackages(): Promise<CreditPackageItem[]> {
  const response = await api.get<{ packages: CreditPackageItem[] }>('/credit-packages')
  return response.data.packages ?? []
}

export async function createCreditOrder(packageCode: string): Promise<{ order: CreditTopupOrder; reused: boolean }> {
  const response = await api.post<{ order: CreditTopupOrder; reused: boolean }>('/credits/orders', {
    package_code: packageCode,
  })
  return response.data
}

export async function getCreditOrder(orderId: number): Promise<{ order: CreditTopupOrder }> {
  const response = await api.get<{ order: CreditTopupOrder }>(`/credits/orders/${orderId}`)
  return response.data
}

export async function cancelCreditOrder(orderId: number): Promise<{ order: CreditTopupOrder }> {
  const response = await api.post<{ order: CreditTopupOrder }>(`/credits/orders/${orderId}/cancel`)
  return response.data
}
