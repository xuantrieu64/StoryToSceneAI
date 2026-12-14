import type { HTMLAttributes, ReactNode } from 'react'
import { cn } from '@/lib/utils'

/** Thẻ nội dung: nền trắng, viền slate-200, bo 12px. */
export function Card({ className, ...props }: HTMLAttributes<HTMLElement>) {
  return <section className={cn('rounded-xl border border-admin-border bg-admin-card shadow-[0_1px_2px_rgb(15_23_42/0.04)]', className)} {...props} />
}

export function CardHeader({ title, description, actions, className }: { title: ReactNode; description?: ReactNode; actions?: ReactNode; className?: string }) {
  return (
    <header className={cn('flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-5 py-4', className)}>
      <div className="min-w-0">
        <h2 className="text-[15px] leading-6 font-semibold text-admin-fg">{title}</h2>
        {description && <p className="mt-0.5 text-[13px] leading-5 text-admin-muted">{description}</p>}
      </div>
      {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
    </header>
  )
}

export function CardBody({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return <div className={cn('px-5 py-4', className)} {...props} />
}
