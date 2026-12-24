export type SubscriptionPaymentStatus =
  | 'pending'
  | 'paid'
  | 'expired'
  | 'underpaid'
  | 'cancelled'
  | 'manual_review'

export type SubscriptionQrInfo = {
  image_url: string
  bank_id: string
  bank_name: string
  account_no: string
  account_name: string
  transfer_content: string
  amount: number
}

export type SubscriptionOrderPlan = {
  id: number
  code: string
  name: string
  price_vnd: number
  duration_days: number
  included_video_credits: number
}

export type SubscriptionOrder = {
  id: number
  order_code: string
  plan?: SubscriptionOrderPlan
  amount_paid: number
  received_amount: number
  payment_method: string
  payment_status: SubscriptionPaymentStatus
  is_expired: boolean
  expires_at: string | null
  ttl_seconds: number
  start_date: string | null
  end_date: string | null
  qr: SubscriptionQrInfo | null
  created_at: string | null
}

export type CreateSubscriptionOrderResponse = {
  order: SubscriptionOrder
  reused: boolean
}

export type SubscriptionOrderResponse = {
  order: SubscriptionOrder
}

export type SubscriptionOrderListResponse = {
  orders: SubscriptionOrder[]
}

export type CreditPackageItem = {
  id: number
  code: string
  name: string
  price_vnd: number
  credit_amount: number
  is_featured: boolean
}

export type CreditTopupOrder = {
  id: number
  order_code: string
  package?: {
    id: number
    code: string
    name: string
    price_vnd: number
    credit_amount: number
  }
  amount_paid: number
  received_amount: number
  payment_method: string
  payment_status: SubscriptionPaymentStatus
  is_expired: boolean
  expires_at: string | null
  ttl_seconds: number
  paid_at: string | null
  qr: SubscriptionQrInfo | null
  created_at: string | null
}
