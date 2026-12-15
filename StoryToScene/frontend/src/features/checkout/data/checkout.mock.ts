/**
 * DỮ LIỆU MẪU cho giao diện Thanh toán – chỉ để minh họa, KHÔNG phải thông tin nhận tiền thật.
 * Khi tích hợp Backend, thay toàn bộ file này bằng dữ liệu trả về từ API đơn hàng / cổng thanh toán.
 */

export type PaymentMethodId = 'bank' | 'qr' | 'momo' | 'usdt'

/** Thứ tự hiển thị các phương thức (theo yêu cầu thiết kế). */
export const PAYMENT_METHOD_ORDER: readonly PaymentMethodId[] = ['bank', 'qr', 'momo', 'usdt']

export const mockBankAccount = {
  bankName: 'Ngân hàng Mẫu (DEMO BANK)',
  bankShort: 'DEMO',
  accountName: 'CONG TY STORYTOSCENE DEMO',
  accountNumber: '0000 1234 5678',
} as const

export const mockUsdt = {
  network: 'TRC20 (Tron)',
  networkShort: 'TRC20',
  /** Địa chỉ ví giả – chỉ để hiển thị bố cục, không dùng để nhận tiền. */
  address: 'TDEMOxxxxSTORYTOSCENExxxxPREVIEWxxxx',
  /** Tỷ giá tham khảo dùng để quy đổi số tiền mẫu. */
  vndPerUsdt: 26_000,
} as const

/** Thời hạn hiệu lực của mã QR mẫu (giây). */
export const QR_TTL_SECONDS = 15 * 60

export type MockCoupon = { code: string } & ({ kind: 'percent'; value: number } | { kind: 'amount'; value: number })

export const mockCoupons: readonly MockCoupon[] = [
  { code: 'STS10', kind: 'percent', value: 10 },
  { code: 'WELCOME50K', kind: 'amount', value: 50_000 },
]

/** Mã đơn hàng mẫu, vd. "STS-PRO-7K2QX". */
export function createMockOrderCode(planCode: string) {
  const suffix = Math.random().toString(36).slice(2, 7).toUpperCase().padEnd(5, '0')
  return `STS-${planCode.toUpperCase()}-${suffix}`
}
