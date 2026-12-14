import { cn } from '@/lib/utils'
import { useT } from '@/i18n'

/** Nhãn trạng thái gói cước: Đang hoạt động / Ngừng hoạt động. */
export function PlanStatusBadge({ active, className }: { active: boolean; className?: string }) {
  const p = useT().admin.plans
  return (
    <span
      className={cn(
        'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs leading-5 font-semibold whitespace-nowrap',
        active ? 'bg-admin-primary-light text-admin-primary-strong ring-1 ring-admin-primary-soft' : 'bg-slate-100 text-slate-600',
        className,
      )}
    >
      <span aria-hidden="true" className={cn('size-1.5 rounded-full', active ? 'bg-admin-primary' : 'bg-slate-400')} />
      {active ? p.active : p.inactive}
    </span>
  )
}
