import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { siteLinks } from '@/config/site-links'
import { formatNumber, useT } from '@/i18n'

/** Huy hiệu Điểm sáng tạo (dùng cho Bước 8 Tạo Video) hiển thị ở góc trên bên phải các màn hình đã đăng nhập. */
export function CreativeCreditsBadge() {
  const { user } = useAuth()
  const b = useT().subscription.creditsBadge
  if (!user) return null

  const availableCredits =
    user.wallet?.available_credits ??
    ((user.wallet?.plan_credits ?? 0) + (user.wallet?.usable_credits ?? 0))
  const heldCredits =
    (user.wallet?.held_plan_credits ?? 0) + (user.wallet?.held_credits ?? 0)
  const totalBalance = user.wallet?.total_balance ?? (availableCredits + heldCredits)
  const formattedCredits = formatNumber(availableCredits)
  const formattedHeld = formatNumber(heldCredits)
  const formattedTotal = formatNumber(totalBalance)
  const titleText =
    heldCredits > 0
      ? b.heldTitle(formattedCredits, formattedHeld, formattedTotal)
      : b.label(formattedCredits)

  return (
    <Link
      aria-label={titleText}
      className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-[#b9e3b6] bg-[#f3faf2] px-2.5 text-xs font-medium text-[#111827] shadow-2xs transition-colors hover:border-[#39b536] hover:bg-[#eaf7e9] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] sm:px-3"
      title={titleText}
      to={siteLinks.upgrade ?? '/upgrade'}
    >
      <span aria-hidden="true">🎬</span>
      <span
        className={
          availableCredits > 0
            ? 'font-semibold text-[#198c22] tabular-nums'
            : 'font-semibold text-[#dc2626] tabular-nums'
        }
      >
        {formattedCredits}
        <span className="hidden sm:inline"> {b.unit}</span>
      </span>
      {heldCredits > 0 && (
        <span className="inline-flex items-center rounded-full bg-[#fef3c7] px-1.5 py-0.5 text-[10px] font-semibold text-[#b45309] tabular-nums">
          <span className="sm:hidden">+{formattedHeld}</span>
          <span className="hidden sm:inline">{b.heldShort(formattedHeld)}</span>
        </span>
      )}
    </Link>
  )
}
