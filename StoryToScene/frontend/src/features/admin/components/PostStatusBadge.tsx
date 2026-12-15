import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import type { AdminPost } from '../api/admin-api'

/** Nhãn trạng thái: Đã xuất bản / Hẹn giờ (xuất bản nhưng chưa tới giờ đăng) / Bản nháp. */
export function PostStatusBadge({ post }: { post: Pick<AdminPost, 'status' | 'is_live'> }) {
  const s = useT().admin.status
  const [label, tone] =
    post.status === 'draft'
      ? [s.draft, 'bg-slate-100 text-slate-600']
      : post.is_live
        ? [s.published, 'bg-admin-primary-light text-admin-primary-strong ring-1 ring-admin-primary-soft']
        : [s.scheduled, 'bg-amber-50 text-amber-700 ring-1 ring-amber-100']

  return <span className={cn('inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs leading-5 font-semibold whitespace-nowrap', tone)}>{label}</span>
}
