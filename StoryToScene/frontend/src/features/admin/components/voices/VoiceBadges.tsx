import type { VoiceGender, VoiceProvider } from '@/features/admin/api/voices-api'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

export function VoiceGenderBadge({ gender }: { gender: VoiceGender | null }) {
  const g = useT().admin.voices.genders

  if (!gender) {
    return (
      <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">
        {g.unknown}
      </span>
    )
  }

  const styles: Record<VoiceGender, { pill: string; dot: string }> = {
    female: { pill: 'bg-pink-50 text-pink-700 ring-1 ring-pink-200/80', dot: 'bg-pink-500' },
    male: { pill: 'bg-sky-50 text-sky-700 ring-1 ring-sky-200/80', dot: 'bg-sky-500' },
    neutral: { pill: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80', dot: 'bg-amber-500' },
  }

  const s = styles[gender]
  return (
    <span className={cn('inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap', s.pill)}>
      <span aria-hidden="true" className={cn('size-1.5 rounded-full', s.dot)} />
      {g[gender]}
    </span>
  )
}

export function VoiceLanguageBadge({ language }: { language: string }) {
  return (
    <span className="inline-flex items-center justify-center rounded-md bg-slate-100 px-2 py-0.5 font-mono text-2xs font-bold tracking-wider text-slate-700 uppercase ring-1 ring-slate-200">
      {language || 'vi'}
    </span>
  )
}

export function VoiceProviderBadge({ provider }: { provider: VoiceProvider }) {
  const labels = useT().admin.voices.providers
  const styles: Record<VoiceProvider, string> = {
    resona: 'bg-emerald-50 text-emerald-700 ring-emerald-200/80',
    elevenlabs: 'bg-violet-50 text-violet-700 ring-violet-200/80',
    custom: 'bg-slate-100 text-slate-600 ring-slate-200',
  }

  return (
    <span className={cn('inline-flex items-center rounded-md px-1.5 py-0.5 text-2xs font-semibold ring-1 ring-inset', styles[provider] ?? styles.custom)}>
      {labels[provider] ?? provider}
    </span>
  )
}

export function VoiceStatusBadge({
  active,
  onClick,
  disabled,
}: {
  active: boolean
  onClick?: () => void
  disabled?: boolean
}) {
  const f = useT().admin.voices.form
  const label = active ? f.statusActiveText : f.statusInactiveText
  const cls = cn(
    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap transition',
    active
      ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80 hover:bg-emerald-100/80'
      : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80 hover:bg-amber-100/80',
    onClick && 'cursor-pointer',
    disabled && 'opacity-50 cursor-not-allowed',
  )

  if (onClick) {
    return (
      <button type="button" onClick={onClick} disabled={disabled} className={cls}>
        <span aria-hidden="true" className={cn('size-1.5 rounded-full', active ? 'bg-emerald-500' : 'bg-amber-500')} />
        {label}
      </button>
    )
  }

  return (
    <span className={cls}>
      <span aria-hidden="true" className={cn('size-1.5 rounded-full', active ? 'bg-emerald-500' : 'bg-amber-500')} />
      {label}
    </span>
  )
}
