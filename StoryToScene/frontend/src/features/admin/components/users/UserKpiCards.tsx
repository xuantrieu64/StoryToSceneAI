import { useId } from 'react'
import { ArrowDownRight, ArrowUpRight, CirclePause, ShieldCheck, Trash2, Users, type LucideIcon } from 'lucide-react'
import type { AdminUserStats, KpiStatMetric, UserStatusFilter } from '@/features/admin/api/users-api'
import { Skeleton } from '@/features/admin/components/ui'
import { formatNumber, useT } from '@/i18n'
import { cn } from '@/lib/utils'

type CardKey = 'total' | 'active' | 'restricted' | 'trashed'

type CardConfig = {
  key: CardKey
  filterValue: UserStatusFilter
  icon: LucideIcon
  iconBox: string
  stroke: string
  fillStart: string
}

const CARDS: CardConfig[] = [
  {
    key: 'total',
    filterValue: '',
    icon: Users,
    iconBox: 'bg-blue-50 text-blue-600 ring-blue-100',
    stroke: '#2563eb',
    fillStart: '#3b82f6',
  },
  {
    key: 'active',
    filterValue: 'Active',
    icon: ShieldCheck,
    iconBox: 'bg-emerald-50 text-emerald-600 ring-emerald-100',
    stroke: '#059669',
    fillStart: '#10b981',
  },
  {
    key: 'restricted',
    filterValue: 'restricted',
    icon: CirclePause,
    iconBox: 'bg-amber-50 text-amber-600 ring-amber-100',
    stroke: '#d97706',
    fillStart: '#f59e0b',
  },
  {
    key: 'trashed',
    filterValue: 'trashed',
    icon: Trash2,
    iconBox: 'bg-violet-50 text-violet-600 ring-violet-100',
    stroke: '#7c3aed',
    fillStart: '#8b5cf6',
  },
]

function Sparkline({ series, stroke, fillStart }: { series: number[]; stroke: string; fillStart: string }) {
  const gradId = useId()
  const points = series.length >= 2 ? series : [0, 0]
  const width = 92
  const height = 36
  const padY = 4

  const min = Math.min(...points)
  const max = Math.max(...points)
  const span = max - min || 1

  const coords = points.map((val, idx) => {
    const x = (idx / (points.length - 1)) * width
    const y = height - padY - ((val - min) / span) * (height - padY * 2)
    return { x, y }
  })

  const linePath = coords.map((p, idx) => `${idx === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
  const areaPath = `${linePath} L ${width} ${height} L 0 ${height} Z`

  return (
    <svg viewBox={`0 0 ${width} ${height}`} className="h-9 w-[84px] shrink-0 overflow-visible sm:w-[92px]" aria-hidden="true">
      <defs>
        <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stopColor={fillStart} stopOpacity="0.28" />
          <stop offset="100%" stopColor={fillStart} stopOpacity="0" />
        </linearGradient>
      </defs>
      <path d={areaPath} fill={`url(#${gradId})`} />
      <path d={linePath} fill="none" stroke={stroke} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  )
}

type UserKpiCardsProps = {
  stats?: AdminUserStats
  loading: boolean
  activeFilter: UserStatusFilter
  onSelectFilter: (filter: UserStatusFilter) => void
}

export function UserKpiCards({ stats, loading, activeFilter, onSelectFilter }: UserKpiCardsProps) {
  const labels = useT().admin.users.kpi

  return (
    <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
      {CARDS.map((card) => {
        const Icon = card.icon
        const metric: KpiStatMetric | undefined = stats?.[card.key]
        const selected = activeFilter === card.filterValue
        const pct = metric?.change_pct ?? 0
        const positive = pct >= 0

        return (
          <button
            key={card.key}
            type="button"
            onClick={() => onSelectFilter(selected && card.filterValue !== '' ? '' : card.filterValue)}
            aria-pressed={selected}
            className={cn(
              'group flex items-center justify-between gap-3 rounded-2xl bg-admin-card p-4 text-left transition-all ring-1',
              selected
                ? 'ring-2 ring-admin-primary shadow-sm'
                : 'ring-admin-border hover:ring-slate-300 hover:shadow-xs',
            )}
          >
            <div className="flex min-w-0 items-center gap-3">
              <span className={cn('grid size-11 shrink-0 place-items-center rounded-xl ring-1', card.iconBox)}>
                <Icon aria-hidden="true" className="size-5" />
              </span>
              <div className="min-w-0">
                <p className="truncate text-xs font-medium text-admin-muted">{labels[card.key]}</p>
                {loading || !metric ? (
                  <Skeleton className="mt-1.5 h-7 w-20" />
                ) : (
                  <div className="mt-0.5 flex flex-wrap items-baseline gap-2">
                    <span className="text-2xl leading-7 font-bold tracking-tight text-admin-fg tabular-nums">
                      {formatNumber(metric.count)}
                    </span>
                    <span
                      className={cn(
                        'inline-flex items-center gap-0.5 text-2xs font-semibold tabular-nums',
                        positive ? 'text-emerald-600' : 'text-rose-600',
                      )}
                    >
                      {positive ? <ArrowUpRight aria-hidden="true" className="size-3" /> : <ArrowDownRight aria-hidden="true" className="size-3" />}
                      {positive ? `+${pct}%` : `${pct}%`}
                    </span>
                  </div>
                )}
              </div>
            </div>

            {loading || !metric ? (
              <Skeleton className="h-9 w-20 shrink-0" />
            ) : (
              <Sparkline series={metric.series} stroke={card.stroke} fillStart={card.fillStart} />
            )}
          </button>
        )
      })}
    </div>
  )
}
