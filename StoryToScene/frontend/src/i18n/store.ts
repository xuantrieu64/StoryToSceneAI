/**
 * Trạng thái ngôn ngữ giao diện dùng chung cho toàn ứng dụng (React và code ngoài React).
 * - Lưu lựa chọn vào localStorage để giữ nguyên khi tải lại trang / chuyển trang.
 * - Đồng bộ thuộc tính <html lang> cho trình đọc màn hình và trình duyệt.
 * URL không đổi theo ngôn ngữ (không có tiền tố /en) để không ảnh hưởng routing hiện tại.
 */
export type Locale = 'vi' | 'en'

export const LOCALES: readonly Locale[] = ['vi', 'en']
export const DEFAULT_LOCALE: Locale = 'vi'
const STORAGE_KEY = 'storytoscene.locale'

function isLocale(value: unknown): value is Locale {
  return value === 'vi' || value === 'en'
}

function readStoredLocale(): Locale {
  try {
    const stored = window.localStorage.getItem(STORAGE_KEY)
    if (isLocale(stored)) return stored
  } catch {
    /* localStorage bị chặn */
  }
  return DEFAULT_LOCALE
}

let current: Locale = typeof window === 'undefined' ? DEFAULT_LOCALE : readStoredLocale()
const listeners = new Set<() => void>()

function applyDocumentLang(locale: Locale) {
  if (typeof document !== 'undefined') document.documentElement.lang = locale
}
applyDocumentLang(current)

export function getLocale(): Locale {
  return current
}

export function setLocale(locale: Locale) {
  if (!isLocale(locale) || locale === current) return
  current = locale
  try {
    window.localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    /* chỉ giữ trong phiên hiện tại */
  }
  applyDocumentLang(locale)
  listeners.forEach((listener) => listener())
}

export function subscribeLocale(listener: () => void): () => void {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

// Đồng bộ giữa các tab: đổi ngôn ngữ ở tab này thì tab khác cũng đổi theo.
if (typeof window !== 'undefined') {
  window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_KEY && isLocale(event.newValue) && event.newValue !== current) {
      current = event.newValue
      applyDocumentLang(current)
      listeners.forEach((listener) => listener())
    }
  })
}

/** Mã locale cho Intl (định dạng số, ngày, tiền tệ). */
export function intlLocale(locale: Locale = current): string {
  return locale === 'en' ? 'en-US' : 'vi-VN'
}
