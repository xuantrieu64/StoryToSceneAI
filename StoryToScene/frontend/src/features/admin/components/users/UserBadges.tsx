import type { UserRole, UserStatus } from '@/features/admin/api/users-api'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

export function UserRoleBadge({ role }: { role: UserRole }) {
  const u = useT().admin.users
  const isAdmin = role === 'admin'
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-md px-2 py-0.5 text-2xs font-semibold tracking-wide',
        isAdmin ? 'bg-violet-50 text-violet-700 ring-1 ring-violet-200/80' : 'bg-sky-50 text-sky-700 ring-1 ring-sky-200/80',
      )}
    >
      {u.roles[role]}
    </span>
  )
}

export function UserPlanBadge({ code, name }: { code: string; name?: string }) {
  const normalized = code.toLowerCase()
  const label = (code || name || 'FREE').toUpperCase()

  const tone =
    normalized === 'pro' || normalized === 'pro_yearly' || normalized === 'studio'
      ? 'bg-violet-600 text-white shadow-xs'
      : normalized === 'basic'
        ? 'bg-amber-100 text-amber-800 ring-1 ring-amber-200'
        : 'bg-slate-100 text-slate-700 ring-1 ring-slate-200'

  return (
    <span title={name} className={cn('inline-flex items-center rounded-md px-2 py-0.5 text-2xs font-bold tracking-wider', tone)}>
      {label}
    </span>
  )
}

export function UserStatusBadge({ status, isTrashed }: { status: UserStatus; isTrashed?: boolean }) {
  const labels = useT().admin.users.statusLabels

  if (isTrashed) {
    return (
      <span className="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-slate-600 ring-1 ring-slate-200">
        <span aria-hidden="true" className="size-1.5 rounded-full bg-slate-400" />
        {labels.trashed}
      </span>
    )
  }

  const config: Record<UserStatus, { pill: string; dot: string }> = {
    Active: {
      pill: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80',
      dot: 'bg-emerald-500',
    },
    Suspended: {
      pill: 'bg-amber-50 text-amber-700 ring-1 ring-amber-200/80',
      dot: 'bg-amber-500',
    },
    Banned: {
      pill: 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/80',
      dot: 'bg-rose-500',
    },
  }

  const style = config[status] ?? config.Active

  return (
    <span className={cn('inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap', style.pill)}>
      <span aria-hidden="true" className={cn('size-1.5 rounded-full', style.dot)} />
      {labels[status] ?? status}
    </span>
  )
}

export function GoogleBadge({ title }: { title: string }) {
  return (
    <span
      title={title}
      aria-label={title}
      className="inline-flex size-5 items-center justify-center rounded-full bg-white text-[11px] font-bold text-blue-600 shadow-xs ring-1 ring-slate-200"
    >
      G
    </span>
  )
}
