import { cn } from '@/lib/utils'
import type { GenerationTierId } from '../types/generation-tier'
import { remainingByTier } from '../lib/generation-usage'

type TierToggleProps = {
  tier: GenerationTierId
  onChange: (tier: GenerationTierId) => void
  /** full: chiếm hết hàng (panel hẹp / màn hình nhỏ). */
  full?: boolean
}

/** Chọn chất lượng tạo ảnh Thường / Cao cấp, kèm số lượt còn lại hôm nay. */
export function TierToggle({ tier, onChange, full = false }: TierToggleProps) {
  const remaining = remainingByTier()

  return (
    <div aria-label="Chất lượng tạo ảnh" className={cn('inline-flex rounded-lg bg-[#f3f4f6] p-1 max-[560px]:w-full', full && 'w-full')} role="radiogroup">
      <button aria-checked={tier === 'standard'} className={cn('inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536] max-[560px]:min-w-0 max-[560px]:flex-1 max-[560px]:justify-center max-[420px]:h-auto max-[420px]:min-h-7 max-[420px]:flex-col max-[420px]:gap-0 max-[420px]:py-1 max-[420px]:leading-4', tier === 'standard' ? 'bg-white shadow-sm' : 'hover:bg-white/60', full && 'min-w-0 flex-1 justify-center')} onClick={() => onChange('standard')} role="radio" title={`Thường: còn ${remaining.standard}/20 lượt tạo ảnh hôm nay`} type="button">
        <span className={cn('font-semibold', tier === 'standard' ? 'text-[#111827]' : 'text-[#4b5563]')}>Thường</span>
        <span className={cn(remaining.standard === 0 ? 'text-[#dc2626]' : tier === 'standard' ? 'text-[#39b536]' : 'text-[#9ca3af]')}>còn {remaining.standard}/20<span className={cn('max-[560px]:hidden', full && 'hidden')}> hôm nay</span></span>
      </button>
      <button aria-checked={tier === 'premium'} className={cn('inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-md px-2.5 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536] max-[560px]:min-w-0 max-[560px]:flex-1 max-[560px]:justify-center max-[420px]:h-auto max-[420px]:min-h-7 max-[420px]:flex-col max-[420px]:gap-0 max-[420px]:py-1 max-[420px]:leading-4', tier === 'premium' ? 'bg-white shadow-sm' : 'hover:bg-white/60', full && 'min-w-0 flex-1 justify-center')} onClick={() => onChange('premium')} role="radio" title={`Cao cấp: còn ${remaining.premium}/10 lượt tạo ảnh hôm nay`} type="button">
        <span className={cn('font-semibold', tier === 'premium' ? 'text-[#111827]' : 'text-[#4b5563]')}>Cao cấp</span>
        <span className={cn(remaining.premium === 0 ? 'text-[#dc2626]' : tier === 'premium' ? 'text-[#39b536]' : 'text-[#9ca3af]')}>còn {remaining.premium}/10<span className={cn('max-[560px]:hidden', full && 'hidden')}> hôm nay</span></span>
      </button>
    </div>
  )
}
