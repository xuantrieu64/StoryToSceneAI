import { cn } from '@/lib/utils'
import { useT } from '@/i18n'

/** Nhãn trạng thái gói cước: Đang hoạt động / Ngừng hoạt động. */
export function PlanStatusBadge({ active, className }: { active: boolean; className?: string }) {
  const p = useT().admin.plans
  return (
    <span
      className={cn(
        'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs leading-5 font-semibold whitespace-nowrap',
        active ? 'bg-jade-50 text-jade-700 ring-1 ring-jade-100' : 'bg-slate-100 text-slate-600',
        className,
      )}
    >
      <span aria-hidden="true" className={cn('size-1.5 rounded-full', active ? 'bg-jade-500' : 'bg-slate-400')} />
      {active ? p.active : p.inactive}
    </span>
  )
}
