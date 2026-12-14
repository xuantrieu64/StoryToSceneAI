import { mockCoupons, mockUsdt, type MockCoupon } from '../data/checkout.mock'

export type CheckoutTotals = {
  price: number
  discount: number
  total: number
}

/** Tìm mã giảm giá mẫu (không phân biệt hoa/thường). */
export function findMockCoupon(code: string): MockCoupon | undefined {
  const normalized = code.trim().toUpperCase()
  return mockCoupons.find((coupon) => coupon.code === normalized)
}

export function computeTotals(price: number, coupon: MockCoupon | null): CheckoutTotals {
  let discount = 0
  if (coupon?.kind === 'percent') discount = Math.round((price * coupon.value) / 100)
  if (coupon?.kind === 'amount') discount = coupon.value
  discount = Math.min(Math.max(discount, 0), price)
  return { price, discount, total: price - discount }
}

/** Quy đổi VND → USDT theo tỷ giá mẫu, làm tròn lên 2 chữ số thập phân. */
export function vndToUsdt(vnd: number) {
  return Math.ceil((vnd / mockUsdt.vndPerUsdt) * 100) / 100
}
