import { cn } from '@/lib/utils'

/** Biểu tượng MoMo dạng đơn giản (placeholder) – thay bằng logo chính thức khi tích hợp. */
export function MomoMark({ className }: { className?: string }) {
  return (
    <span
      aria-hidden="true"
      className={cn('grid size-8 place-items-center rounded-lg bg-[#a50064] text-[9px] leading-[9px] font-bold tracking-tight text-white', className)}
    >
      <span className="text-center">
        mo
        <br />
        mo
      </span>
    </span>
  )
}

/** Biểu tượng USDT (Tether) dạng đơn giản (placeholder). */
export function UsdtMark({ className }: { className?: string }) {
  return (
    <span aria-hidden="true" className={cn('grid size-8 place-items-center rounded-full bg-[#26a17b] text-base leading-none font-bold text-white', className)}>
      ₮
    </span>
  )
}
