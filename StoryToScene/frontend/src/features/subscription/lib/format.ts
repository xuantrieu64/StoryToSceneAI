import { formatDate, formatNumber as formatLocaleNumber, getT } from '@/i18n'

/** 99000 → "99.000" (vi) / "99,000" (en) – cách viết giá giống trang chủ, đơn vị ghi riêng */
export const formatNumber = (value: number) => formatLocaleNumber(value)

/** Tỉ lệ sử dụng (0–100). Hạn mức null/0 → 0. */
export function usagePercent(used: number, limit: number | null) {
  if (!limit) return 0
  return Math.min(100, Math.round((used / limit) * 100))
}

export function formatExpiry(expiresAt: string | null) {
  if (!expiresAt) return getT().subscription.current.noExpiry
  return formatDate(expiresAt)
}

export const formatLimit = (limit: number | null) => (limit === null ? '∞' : String(limit))
