import logoUrl from '@/assets/brand/storytoscene-logo.webp'
import { cn } from '@/lib/utils'

/**
 * Biểu tượng logo StoryToScene (sách mở + dải phim), nền trong suốt.
 * Logo nằm ngang (~3:2) → đặt kích thước theo CHIỀU CAO (h-*), chiều rộng tự tính.
 * Trên nền tối: thêm `rounded-xl bg-white p-1.5` để logo nổi rõ.
 */
export function LogoMark({ className }: { className?: string }) {
  return (
    <img
      alt=""
      aria-hidden="true"
      className={cn('h-9 w-auto shrink-0 object-contain select-none', className)}
      decoding="async"
      draggable={false}
      height={323}
      src={logoUrl}
      width={480}
    />
  )
}

/** Logo đầy đủ ở header: icon + "StoryToScene" + nhãn AI + tagline. */
export function Logo({ className }: { className?: string }) {
  return (
    <span className={cn('inline-flex items-center gap-2.5', className)}>
      <LogoMark />
      <span className="flex flex-col">
        <span className="flex items-center gap-1.5">
          <span className="text-[17px] leading-5 font-bold tracking-[-0.02em] text-slate-900">StoryToScene</span>
          <span className="rounded-md bg-jade-50 px-1.5 py-px text-2xs font-bold text-jade-600">AI</span>
        </span>
        <span className="text-2xs leading-3 font-semibold tracking-[0.08em] text-slate-400 uppercase">
          Hollywood Script Engine
        </span>
      </span>
    </span>
  )
}
