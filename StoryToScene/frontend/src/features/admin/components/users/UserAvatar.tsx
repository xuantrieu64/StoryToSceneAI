import { useState } from 'react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

type UserAvatarProps = {
  name?: string | null
  avatarUrl?: string | null
  isOnline?: boolean
  size?: 'sm' | 'md' | 'lg'
  className?: string
}

const sizeClasses: Record<NonNullable<UserAvatarProps['size']>, { box: string; text: string; dot: string }> = {
  sm: { box: 'size-8', text: 'text-xs', dot: 'size-2.5 -right-0.5 -bottom-0.5 ring-[1.5px]' },
  md: { box: 'size-10', text: 'text-[13px]', dot: 'size-3 -right-0.5 -bottom-0.5 ring-2' },
  lg: { box: 'size-[72px]', text: 'text-xl', dot: 'size-4 right-0.5 bottom-0.5 ring-[3px]' },
}

function getInitials(name?: string | null): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)
  if (parts.length === 0) return 'U'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

/**
 * Avatar người dùng kèm chấm tròn xanh lá ở góc dưới bên phải khi đang online.
 */
export function UserAvatar({ name, avatarUrl, isOnline = false, size = 'md', className }: UserAvatarProps) {
  const [imgFailed, setImgFailed] = useState(false)
  const u = useT().admin.users
  const s = sizeClasses[size]
  const showImage = Boolean(avatarUrl) && !imgFailed

  return (
    <span className={cn('relative inline-flex shrink-0 select-none', s.box, className)}>
      {showImage ? (
        <img
          src={avatarUrl ?? undefined}
          alt={name ?? 'Avatar'}
          onError={() => setImgFailed(true)}
          className="size-full rounded-full bg-slate-100 object-cover ring-1 ring-slate-200/80"
        />
      ) : (
        <span
          aria-hidden="true"
          className={cn(
            'grid size-full place-items-center rounded-full bg-slate-200/85 font-semibold text-slate-600 ring-1 ring-slate-200',
            s.text,
          )}
        >
          {getInitials(name)}
        </span>
      )}

      {isOnline && (
        <span
          title={u.onlineBadge}
          aria-label={u.onlineBadge}
          className={cn(
            'absolute rounded-full bg-emerald-500 ring-white shadow-xs',
            s.dot,
          )}
        />
      )}
    </span>
  )
}
