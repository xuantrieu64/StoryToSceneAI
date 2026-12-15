import { setLocale, useLocale, useT, type Locale } from '@/i18n'
import { cn } from '@/lib/utils'

const options: { locale: Locale; label: string }[] = [
  { locale: 'vi', label: 'VN' },
  { locale: 'en', label: 'EN' },
]

/** Chuyển ngôn ngữ VN / EN theo Figma. Lựa chọn được lưu lại (xem src/i18n/store.ts). */
export function LanguageToggle({ className }: { className?: string }) {
  const t = useT()
  const locale = useLocale()

  return (
    <div role="group" aria-label={t.common.language.groupLabel} className={cn('flex items-center gap-1 text-xs leading-4 font-semibold', className)}>
      {options.map((option, i) => {
        const active = option.locale === locale
        return (
          <span key={option.locale} className="contents">
            {i > 0 && (
              <span aria-hidden="true" className="text-slate-300">
                /
              </span>
            )}
            <button
              type="button"
              aria-pressed={active}
              lang={option.locale}
              title={t.common.language.switchTo[option.locale]}
              onClick={() => setLocale(option.locale)}
              className={cn('rounded px-1 transition-colors', active ? 'text-jade-600' : 'text-slate-400 hover:text-slate-700')}
            >
              {option.label}
            </button>
          </span>
        )
      })}
    </div>
  )
}
