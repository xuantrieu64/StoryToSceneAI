import { AudioLines, Bot, Coins, FileText, FolderKanban, Image, ImagePlus, ScrollText, type LucideIcon } from 'lucide-react'
import { getT, intlLocale } from '@/i18n'
import type { AdminPlan } from '../api/plans-api'

// Định dạng theo ngôn ngữ giao diện hiện tại (giờ hiển thị vẫn theo múi giờ Việt Nam).
const numberFormatter = () => new Intl.NumberFormat(intlLocale())
const dateFormatter = () => new Intl.DateTimeFormat(intlLocale(), { dateStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' })
const dateTimeFormatter = () =>
  new Intl.DateTimeFormat(intlLocale(), { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Ho_Chi_Minh' })

export const formatNumber = (value: number) => numberFormatter().format(value)

/** 99000 → "99.000 ₫"; 0 → "Miễn phí" */
export const formatPrice = (value: number) => (value === 0 ? getT().admin.plans.free : `${formatNumber(value)} ₫`)

/** 0 → "Không giới hạn"; 30 → "30 ngày"; 365 → "365 ngày (1 năm)" khi chia hết cho 365. */
export function formatDuration(days: number, withHint = false) {
  const p = getT().admin.plans
  if (days <= 0) return p.unlimitedDuration
  const base = p.days(formatNumber(days))
  if (!withHint) return base
  if (days % 365 === 0) return `${base} (${p.years(days / 365)})`
  if (days % 30 === 0 && days >= 60) return `${base} (${p.months(days / 30)})`
  return base
}

export const formatDate = (iso: string | null | undefined) => (iso ? dateFormatter().format(new Date(iso)) : '—')
export const formatDateTime = (iso: string | null | undefined) => (iso ? dateTimeFormatter().format(new Date(iso)) : '—')

/** 0 → "Không có"; còn lại có phân tách nghìn + đơn vị. */
export const formatLimit = (value: number, unit: string) => (value === 0 ? getT().admin.plans.none : `${formatNumber(value)} ${unit}`)

export type LimitField = {
  key: keyof Pick<
    AdminPlan,
    | 'max_active_projects'
    | 'max_story_words'
    | 'max_script_chars'
    | 'daily_ai_chats_limit'
    | 'daily_std_images_limit'
    | 'daily_prem_images_limit'
    | 'voice_chars_per_cycle'
    | 'included_video_credits'
  >
  label: string
  unit: string
  icon: LucideIcon
}

/** Nhãn & đơn vị là getter → luôn theo ngôn ngữ hiện tại (`t.admin.plans.limits`). */
const limitField = (key: LimitField['key'], icon: LucideIcon): LimitField => ({
  key,
  icon,
  get label() {
    return getT().admin.plans.limits[key].label
  },
  get unit() {
    return getT().admin.plans.limits[key].unit
  },
})

/** Giới hạn dự án & kịch bản. */
export const projectLimitFields: LimitField[] = [
  limitField('max_active_projects', FolderKanban),
  limitField('max_story_words', ScrollText),
  limitField('max_script_chars', FileText),
]

/** Giới hạn AI & Credits tặng kèm. */
export const aiLimitFields: LimitField[] = [
  limitField('daily_ai_chats_limit', Bot),
  limitField('daily_std_images_limit', Image),
  limitField('daily_prem_images_limit', ImagePlus),
  limitField('voice_chars_per_cycle', AudioLines),
  limitField('included_video_credits', Coins),
]
