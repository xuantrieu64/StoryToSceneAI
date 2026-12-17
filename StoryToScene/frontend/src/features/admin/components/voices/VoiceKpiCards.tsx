import { useId } from 'react'
import { CheckCircle2, Globe, Mic, type LucideIcon } from 'lucide-react'
import type { AdminVoiceStats } from '@/features/admin/api/voices-api'
import { Skeleton } from '@/features/admin/components/ui'
import { formatNumber, useT } from '@/i18n'
import { cn } from '@/lib/utils'

function MiniWave({ stroke, fillStart }: { stroke: string; fillStart: string }) {
  const gradId = useId()
  return (
    <svg viewBox="0 0 84 32" className="h-8 w-20 shrink-0 overflow-visible" aria-hidden="true">
      <defs>
        <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor={fillStart} stopOpacity="0.28" />
          <stop offset="100%" stopColor={fillStart} stopOpacity="0" />
        </linearGradient>
      </defs>
      <path d="M 0 26 Q 18 24 34 15 T 64 11 T 84 4 L 84 32 L 0 32 Z" fill={`url(#${gradId})`} />
      <path d="M 0 26 Q 18 24 34 15 T 64 11 T 84 4" fill="none" stroke={stroke} strokeWidth="2" strokeLinecap="round" />
    </svg>
  )
}

type VoiceKpiCardsProps = {
  stats?: AdminVoiceStats
  loading: boolean
}

export function VoiceKpiCards({ stats, loading }: VoiceKpiCardsProps) {
  const k = useT().admin.voices.kpi

  const items: {
    key: string
    label: string
    icon: LucideIcon
    iconBox: string
    stroke: string
    fillStart: string
    value: number | undefined
    sub?: string
  }[] = [
    {
      key: 'total',
      label: k.total,
      icon: Mic,
      iconBox: 'bg-emerald-50 text-emerald-600 ring-emerald-100',
      stroke: '#00b074',
      fillStart: '#10b981',
      value: stats?.total,
    },
    {
      key: 'active',
      label: k.active,
      icon: CheckCircle2,
      iconBox: 'bg-teal-50 text-teal-600 ring-teal-100',
      stroke: '#0d9488',
      fillStart: '#14b8a6',
      value: stats?.active,
    },
    {
      key: 'languages',
      label: k.languages,
      icon: Globe,
      iconBox: 'bg-blue-50 text-blue-600 ring-blue-100',
      stroke: '#2563eb',
      fillStart: '#3b82f6',
      value: stats?.languages_count,
      sub: stats?.languages.join(', '),
    },
  ]

  return (
    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
      {items.map((item) => {
        const Icon = item.icon
        return (
          <div
            key={item.key}
            className="flex items-center justify-between gap-3 rounded-2xl bg-admin-card p-4 ring-1 ring-admin-border"
          >
            <div className="flex min-w-0 items-center gap-3">
              <span className={cn('grid size-11 shrink-0 place-items-center rounded-xl ring-1', item.iconBox)}>
                <Icon aria-hidden="true" className="size-5" />
              </span>
              <div className="min-w-0">
                <p className="truncate text-xs font-medium text-admin-muted">{item.label}</p>
                {loading || item.value === undefined ? (
                  <Skeleton className="mt-1.5 h-7 w-16" />
                ) : (
                  <div className="mt-0.5 flex items-baseline gap-2">
                    <span className="text-2xl leading-7 font-bold tracking-tight text-admin-fg tabular-nums">
                      {formatNumber(item.value)}
                    </span>
                    {item.sub && <span className="truncate text-xs font-medium text-admin-muted">{item.sub}</span>}
                  </div>
                )}
              </div>
            </div>
            <MiniWave stroke={item.stroke} fillStart={item.fillStart} />
          </div>
        )
      })}
    </div>
  )
}
