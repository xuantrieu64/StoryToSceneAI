import { useSyncExternalStore } from 'react'
import { en } from './locales/en'
import { vi } from './locales/vi'
import { getLocale, intlLocale, setLocale, subscribeLocale, type Locale } from './store'

/**
 * Hệ thống bản dịch tập trung.
 *
 * - Tiếng Việt (`locales/vi`) là bản gốc; kiểu `Messages` suy ra từ nó.
 * - Tiếng Anh (`locales/en`) phải khớp đúng kiểu `Messages` → thiếu/thừa khóa là lỗi TypeScript.
 * - Component dùng `useT()` (tự render lại khi đổi ngôn ngữ); code ngoài React dùng `getT()` tại thời điểm gọi.
 * - Chuỗi có tham số là hàm, vd. `t.blog.readingMinutes(5)`.
 */
export type Messages = typeof vi
export type { Locale }

const catalogs: Record<Locale, Messages> = { vi, en }

export function getT(): Messages {
  return catalogs[getLocale()]
}

/**
 * Bộ dịch của một ngôn ngữ cụ thể (không phụ thuộc giao diện) – dùng cho nội dung sinh tự động
 * theo "Ngôn ngữ AI viết" của dự án, vd. bảng phân cảnh mẫu.
 */
export function getMessages(locale: Locale): Messages {
  return catalogs[locale] ?? catalogs.vi
}

export function useLocale(): Locale {
  return useSyncExternalStore(subscribeLocale, getLocale, getLocale)
}

export function useT(): Messages {
  return catalogs[useLocale()]
}

/** Định dạng theo ngôn ngữ hiện tại. */
export function formatNumber(value: number, options?: Intl.NumberFormatOptions, locale: Locale = getLocale()): string {
  return value.toLocaleString(intlLocale(locale), options)
}

export function formatDate(value: Date | string | number, options?: Intl.DateTimeFormatOptions, locale: Locale = getLocale()): string {
  const date = value instanceof Date ? value : new Date(value)
  return date.toLocaleDateString(intlLocale(locale), options)
}

export function formatDateTime(value: Date | string | number, options?: Intl.DateTimeFormatOptions, locale: Locale = getLocale()): string {
  const date = value instanceof Date ? value : new Date(value)
  return date.toLocaleString(intlLocale(locale), options)
}

/**
 * Tiêu đề / mô tả mặc định của trang (index.html viết bằng tiếng Việt): đổi theo ngôn ngữ.
 * Chỉ thay khi trang đang dùng giá trị mặc định – không ghi đè tiêu đề riêng của bài Blog.
 */
function syncDocumentDefaults() {
  if (typeof document === 'undefined') return
  const current = getT().blog
  const defaults = Object.values(catalogs).map((messages) => messages.blog)
  if (defaults.some((d) => d.seoDefaultTitle === document.title)) document.title = current.seoDefaultTitle
  const description = document.head.querySelector<HTMLMetaElement>('meta[name="description"]')
  if (description && defaults.some((d) => d.seoDefaultDescription === description.content)) description.content = current.seoDefaultDescription
}
syncDocumentDefaults()
subscribeLocale(syncDocumentDefaults)

export { getLocale, intlLocale, setLocale }
