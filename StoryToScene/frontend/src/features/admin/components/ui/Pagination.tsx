import type { ReactNode } from 'react'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { Button } from './Button'

type PaginationProps = {
  page: number
  lastPage: number
  onPageChange: (page: number) => void
  /** Thông tin bên trái, vd. "Trang 1/3 · 42 bài viết". Mặc định: "Trang x/y". */
  summary?: ReactNode
  className?: string
}

export function Pagination({ page, lastPage, onPageChange, summary, className }: PaginationProps) {
  const u = useT().admin.ui
  return (
    <nav aria-label={u.pagination} className={cn('flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600', className)}>
      <span>{summary ?? u.pageOf(page, lastPage)}</span>
      <div className="flex gap-2">
        <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => onPageChange(page - 1)}>
          <ChevronLeft aria-hidden="true" /> {u.prev}
        </Button>
        <Button variant="secondary" size="sm" disabled={page >= lastPage} onClick={() => onPageChange(page + 1)}>
          {u.next} <ChevronRight aria-hidden="true" />
        </Button>
      </div>
    </nav>
  )
}
