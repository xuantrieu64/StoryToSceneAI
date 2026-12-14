import { setLocale, useLocale, useT, type Locale } from '@/i18n'
import { cn } from '@/lib/utils'

const options: { locale: Locale; label: string }[] = [
  { locale: 'vi', label: 'VI' },
  { locale: 'en', label: 'EN' },
]

/** Chuyển ngôn ngữ VI/EN – dùng chung kho ngôn ngữ của toàn website (src/i18n). */
export function AdminLanguageToggle({ className }: { className?: string }) {
  const t = useT()
  const locale = useLocale()
  return (
    <div role="group" aria-label={t.common.language.groupLabel} className={cn('inline-flex h-9 shrink-0 items-center rounded-lg border border-admin-border bg-admin-card p-0.5', className)}>
      {options.map((option) => {
        const active = option.locale === locale
        return (
          <button
            key={option.locale}
            type="button"
            lang={option.locale}
            aria-pressed={active}
            title={t.common.language.switchTo[option.locale]}
            onClick={() => setLocale(option.locale)}
            className={cn(
              'h-full min-w-9 rounded-md px-2 text-xs font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none',
              active ? 'bg-slate-900 text-white' : 'text-admin-muted hover:text-admin-fg',
            )}
          >
            {option.label}
          </button>
        )
      })}
    </div>
  )
}
