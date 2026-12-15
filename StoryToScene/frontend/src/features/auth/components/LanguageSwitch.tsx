import { setLocale, useLocale, useT, type Locale } from '@/i18n'
import { cn } from '@/lib/utils'

const options: { locale: Locale; label: string }[] = [
  { locale: 'en', label: 'EN' },
  { locale: 'vi', label: 'VI' },
]

/** Viên chọn ngôn ngữ "EN / VI" theo thiết kế. Lựa chọn được lưu lại (xem src/i18n/store.ts). */
export function LanguageSwitch({ className }: { className?: string }) {
  const t = useT()
  const locale = useLocale()

  return (
    <div
      role="group"
      aria-label={t.common.language.groupLabel}
      className={cn('flex items-center gap-1 rounded-full border border-[#e1e8dd] bg-[#edf3e9] px-3 py-1 text-xs leading-4', className)}
    >
      {options.map((option, i) => {
        const active = option.locale === locale
        return (
          <span key={option.locale} className="contents">
            {i > 0 && (
              <span aria-hidden="true" className="text-slate-400">
                /
              </span>
            )}
            <button
              type="button"
              aria-pressed={active}
              lang={option.locale}
              title={t.common.language.switchTo[option.locale]}
              onClick={() => setLocale(option.locale)}
              className={cn('transition-colors', active ? 'font-bold text-slate-900' : 'font-medium text-slate-500 hover:text-slate-800')}
            >
              {option.label}
            </button>
          </span>
        )
      })}
    </div>
  )
}
