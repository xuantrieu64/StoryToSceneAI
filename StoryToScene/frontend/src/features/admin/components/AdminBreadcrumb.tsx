import { ChevronRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { ADMIN_HOME } from '../config/admin-menu'
import type { AdminTrail } from '../lib/admin-nav'

type Crumb = { label: string; to?: string }

/** Breadcrumb tạo từ cấu hình menu + tiêu đề trang hiện tại. Trên điện thoại chỉ hiện mục cuối. */
export function AdminBreadcrumb({ trail, pageTitle, className }: { trail: AdminTrail | null; pageTitle: string | null; className?: string }) {
  const a = useT().admin
  const items = a.menu.items
  const crumbs: Crumb[] = [{ label: a.shell.home, to: ADMIN_HOME }]

  if (trail && trail.item.path !== ADMIN_HOME) {
    crumbs.push({ label: a.menu.groups[trail.group.id] })
    if (trail.parent) crumbs.push({ label: items[trail.parent.id].label, to: trail.parent.path })
    crumbs.push({ label: items[trail.item.id].label, to: trail.item.path })
  } else if (trail) {
    crumbs.push({ label: items[trail.item.id].label })
  }

  // Trang không có mục menu riêng (vd. "Chỉnh sửa bài viết", 404) → tiêu đề trang là mục cuối.
  if (pageTitle && !trail?.exact) crumbs.push({ label: pageTitle })

  return (
    <nav aria-label={a.shell.breadcrumb} className={cn('min-w-0', className)}>
      <ol className="flex min-w-0 items-center gap-1.5 text-sm">
        {crumbs.map((crumb, index) => {
          const last = index === crumbs.length - 1
          return (
            <li key={`${index}-${crumb.label}`} className={cn('flex min-w-0 items-center gap-1.5', !last && 'max-md:hidden')}>
              {index > 0 && <ChevronRight aria-hidden="true" className="size-3.5 shrink-0 text-slate-300 max-md:hidden" />}
              {last ? (
                <span aria-current="page" className="truncate font-semibold text-admin-fg">
                  {crumb.label}
                </span>
              ) : crumb.to ? (
                <Link to={crumb.to} className="truncate text-admin-muted transition-colors hover:text-admin-fg">
                  {crumb.label}
                </Link>
              ) : (
                <span className="truncate text-admin-muted">{crumb.label}</span>
              )}
            </li>
          )
        })}
      </ol>
    </nav>
  )
}
