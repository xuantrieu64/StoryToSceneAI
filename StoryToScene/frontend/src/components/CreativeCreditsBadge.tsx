import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { siteLinks } from '@/config/site-links'

/** Huy hiệu Điểm sáng tạo (dùng cho Bước 8 Tạo Video) hiển thị ở góc trên bên phải các màn hình đã đăng nhập. */
export function CreativeCreditsBadge() {
  const { user } = useAuth()
  if (!user) return null

  const creditsPerShot = user.wallet?.video_credits_per_shot || 10
  const availableCredits =
    user.wallet?.available_credits ??
    ((user.wallet?.plan_credits ?? 0) + (user.wallet?.usable_credits ?? 0))
  const approxShots = Math.floor(availableCredits / creditsPerShot)
  const approxSeconds = approxShots * 5

  return (
    <Link
      aria-label={`Điểm sáng tạo: ${availableCredits.toLocaleString('vi-VN')} điểm, khoảng ${approxShots} cú máy hoặc ${approxSeconds} giây phim`}
      className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-[#b9e3b6] bg-[#f3faf2] px-3 text-xs font-medium text-[#111827] shadow-2xs transition-colors hover:border-[#39b536] hover:bg-[#eaf7e9] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
      title={`Khoảng ${approxShots} cú máy / ${approxSeconds} giây phim · ${creditsPerShot} Điểm mỗi cú máy`}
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
        {availableCredits.toLocaleString('vi-VN')} Điểm sáng tạo
      </span>
      <span className="hidden text-[11px] text-[#6b7280] sm:inline">
        (~{approxShots} cú máy / {approxSeconds}s)
      </span>
    </Link>
  )
}
