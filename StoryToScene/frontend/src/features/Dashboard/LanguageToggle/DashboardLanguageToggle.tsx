import { setLocale, useLocale, useT, type Locale } from '@/i18n'
import { cn } from '@/lib/utils'

const options: { locale: Locale; label: string }[] = [
  { locale: 'vi', label: 'VN' },
  { locale: 'en', label: 'EN' },
]

/**
 * Nút VN / EN trong khu vực Dashboard (góc trên phải nội dung chính).
 * Dùng chung kho ngôn ngữ của website (src/i18n) → chọn ở trang chủ hay ở Dashboard đều đồng bộ và được lưu lại.
 */
export function DashboardLanguageToggle({ className }: { className?: string }) {
  const t = useT()
  const locale = useLocale()

  return (
    <div
      aria-label={t.common.language.groupLabel}
      className={cn('inline-flex h-8 shrink-0 items-center rounded-lg border border-[#e5e7eb] bg-white p-0.5 text-xs font-semibold leading-4', className)}
      role="group"
    >
      {options.map((option) => {
        const active = option.locale === locale
        return (
          <button
            aria-pressed={active}
            className={cn(
              'h-full min-w-9 rounded-md px-2 transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536]',
              active ? 'bg-[#eaf7e9] text-[#2f9a2d]' : 'text-[#6b7280] hover:text-[#111827]',
            )}
            key={option.locale}
            lang={option.locale}
            onClick={() => setLocale(option.locale)}
            title={t.common.language.switchTo[option.locale]}
            type="button"
          >
            {option.label}
          </button>
        )
      })}
    </div>
  )
}
