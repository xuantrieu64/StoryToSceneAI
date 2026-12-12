import { getT } from '@/i18n'

/**
 * Chất lượng tạo ảnh nhân vật và hạn mức mỗi ngày.
 * Lượt đã dùng được đếm trên trình duyệt theo ngày (xem lib/generation-usage.ts).
 * TODO(api): lấy hạn mức theo gói của tài khoản khi backend sẵn sàng.
 */
export type GenerationTierId = 'standard' | 'premium'

/** `label` là getter → luôn theo ngôn ngữ giao diện hiện tại. */
const tier = (id: GenerationTierId, dailyLimit: number) => ({
  id,
  dailyLimit,
  get label() {
    return getT().characters.tiers[id]
  },
})

export const generationTiers: { id: GenerationTierId; label: string; dailyLimit: number }[] = [tier('standard', 20), tier('premium', 10)]

export const tierById = (id: GenerationTierId) => generationTiers.find((tier) => tier.id === id) ?? generationTiers[0]
