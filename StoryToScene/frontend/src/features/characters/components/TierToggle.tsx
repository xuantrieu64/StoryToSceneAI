import { cn } from '@/lib/utils'
import type { ImageQuotaSummary } from '@/services/characterService'
import { remainingByTier } from '../lib/generation-usage'
import type { GenerationTierId } from '../types/generation-tier'

type TierToggleProps = {
  tier: GenerationTierId
  onChange: (tier: GenerationTierId) => void
  quota?: ImageQuotaSummary | null
  /** full: chiếm hết hàng (panel hẹp / màn hình nhỏ). */
  full?: boolean
}

/** Chọn chất lượng tạo ảnh Thường / Cao cấp, kèm số lượt còn lại hôm nay từ gói hiện tại. */
export function TierToggle({ tier, onChange, quota, full = false }: TierToggleProps) {
  const fallback = remainingByTier()
  const stdRemaining = quota ? quota.standard.remaining : fallback.standard
  const stdLimit = quota ? quota.standard.limit : 20
  const premRemaining = quota ? quota.premium.remaining : fallback.premium
  const premLimit = quota ? quota.premium.limit : 10

  return (
    <div aria-label="Chất lượng tạo ảnh" className={cn('inline-flex rounded-lg bg-[#f3f4f6] p-1 max-[560px]:w-full', full && 'w-full')} role="radiogroup">
      <button
        aria-checked={tier === 'standard'}
        className={cn(
          'inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536] max-[560px]:min-w-0 max-[560px]:flex-1 max-[560px]:justify-center max-[420px]:h-auto max-[420px]:min-h-7 max-[420px]:flex-col max-[420px]:gap-0 max-[420px]:py-1 max-[420px]:leading-4',
          tier === 'standard' ? 'bg-white shadow-sm' : 'hover:bg-white/60',
          full && 'min-w-0 flex-1 justify-center',
        )}
        onClick={() => onChange('standard')}
        role="radio"
        title={`Thường: còn ${stdRemaining}/${stdLimit} lượt tạo ảnh hôm nay`}
        type="button"
      >
        <span className={cn('font-semibold', tier === 'standard' ? 'text-[#111827]' : 'text-[#4b5563]')}>Thường</span>
        <span className={cn(stdRemaining === 0 ? 'text-[#dc2626]' : tier === 'standard' ? 'text-[#39b536]' : 'text-[#9ca3af]')}>
          còn {stdRemaining}/{stdLimit}
          <span className={cn('max-[560px]:hidden', full && 'hidden')}> hôm nay</span>
        </span>
      </button>
      <button
        aria-checked={tier === 'premium'}
        className={cn(
          'inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536] max-[560px]:min-w-0 max-[560px]:flex-1 max-[560px]:justify-center max-[420px]:h-auto max-[420px]:min-h-7 max-[420px]:flex-col max-[420px]:gap-0 max-[420px]:py-1 max-[420px]:leading-4',
          tier === 'premium' ? 'bg-white shadow-sm' : 'hover:bg-white/60',
          full && 'min-w-0 flex-1 justify-center',
        )}
        onClick={() => onChange('premium')}
        role="radio"
        title={`Cao cấp: còn ${premRemaining}/${premLimit} lượt tạo ảnh hôm nay`}
        type="button"
      >
        <span className={cn('font-semibold', tier === 'premium' ? 'text-[#111827]' : 'text-[#4b5563]')}>Cao cấp</span>
        <span className={cn(premRemaining === 0 ? 'text-[#dc2626]' : tier === 'premium' ? 'text-[#39b536]' : 'text-[#9ca3af]')}>
          còn {premRemaining}/{premLimit}
          <span className={cn('max-[560px]:hidden', full && 'hidden')}> hôm nay</span>
        </span>
      </button>
    </div>
  )
}
