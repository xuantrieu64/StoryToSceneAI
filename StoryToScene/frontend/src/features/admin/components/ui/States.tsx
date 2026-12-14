import type { ReactNode } from 'react'
import { AlertTriangle, Inbox, LoaderCircle, type LucideIcon } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { Button } from './Button'

type StateProps = { title?: ReactNode; description?: ReactNode; action?: ReactNode; className?: string }

/** Trạng thái rỗng: biểu tượng + tiêu đề + mô tả + thao tác tùy chọn. */
export function EmptyState({ icon: Icon = Inbox, title, description, action, className }: StateProps & { icon?: LucideIcon }) {
  return (
    <div className={cn('flex flex-col items-center px-6 py-10 text-center', className)}>
      <span className="grid size-11 place-items-center rounded-xl bg-slate-100 text-admin-muted">
        <Icon aria-hidden="true" className="size-5" />
      </span>
      {title && <p className="mt-3 text-sm font-semibold text-admin-fg">{title}</p>}
      {description && <p className="mt-1 max-w-sm text-[13px] leading-5 text-admin-muted">{description}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  )
}

export function LoadingState({ label, className }: { label?: ReactNode; className?: string }) {
  const u = useT().admin.ui
  return (
    <div role="status" className={cn('flex items-center justify-center gap-2 px-6 py-10 text-sm text-admin-muted', className)}>
      <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
      {label ?? u.loading}
    </div>
  )
}

export function ErrorState({ title, description, onRetry, className }: StateProps & { onRetry?: () => void }) {
  const u = useT().admin.ui
  return (
    <div role="alert" className={cn('flex flex-col items-center px-6 py-10 text-center', className)}>
      <span className="grid size-11 place-items-center rounded-xl bg-red-50 text-admin-danger">
        <AlertTriangle aria-hidden="true" className="size-5" />
      </span>
      <p className="mt-3 text-sm font-semibold text-admin-fg">{title ?? u.errorTitle}</p>
      {description && <p className="mt-1 max-w-sm text-[13px] leading-5 text-admin-muted">{description}</p>}
      {onRetry && (
        <Button variant="secondary" size="sm" className="mt-4" onClick={onRetry}>
          {u.retry}
        </Button>
      )}
    </div>
  )
}

/** Khung xương khi tải (giữ bố cục ổn định). */
export function Skeleton({ className }: { className?: string }) {
  return <span aria-hidden="true" className={cn('block animate-pulse rounded-md bg-slate-200/70', className)} />
}
