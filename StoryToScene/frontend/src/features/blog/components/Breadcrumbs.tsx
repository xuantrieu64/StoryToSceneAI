import { ChevronRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { cn } from '@/lib/utils'

export type Crumb = { name: string; to?: string }

/** Breadcrumb điều hướng (dữ liệu có cấu trúc BreadcrumbList được server/useSeo chèn riêng). */
export function Breadcrumbs({ items, className }: { items: Crumb[]; className?: string }) {
  return (
    <nav aria-label="Breadcrumb" className={className}>
      <ol className="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] leading-5 text-slate-500">
        {items.map((item, index) => {
          const last = index === items.length - 1
          return (
            <li key={`${item.name}-${index}`} className={cn('flex min-w-0 items-center gap-1.5', last && 'max-w-full')}>
              {item.to && !last ? (
                <Link to={item.to} className="rounded transition-colors hover:text-jade-700 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none">
                  {item.name}
                </Link>
              ) : (
                <span aria-current={last ? 'page' : undefined} className={cn(last && 'line-clamp-1 font-medium text-slate-700')}>
                  {item.name}
                </span>
              )}
              {!last && <ChevronRight aria-hidden="true" className="size-3.5 shrink-0 text-slate-300" />}
            </li>
          )
        })}
      </ol>
    </nav>
  )
}
