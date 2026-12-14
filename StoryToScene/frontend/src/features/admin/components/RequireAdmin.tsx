import type { ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { AxiosError } from 'axios'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { getAuthToken } from '@/lib/api'
import { logout } from '../api/admin-api'
import { useAdminSession } from '../lib/use-admin-session'
import { useAdminTheme } from '../hooks/useAdminTheme'
import { useT } from '@/i18n'

/**
 * Bảo vệ route quản trị: chưa đăng nhập → /admin/login; không phải admin → thông báo.
 * Trang con chỉ được render (và chỉ gọi API) khi đã xác thực quyền. API vẫn tự kiểm tra quyền phía server.
 */
export function RequireAdmin({ children }: { children: ReactNode }) {
  const a = useT().admin
  const location = useLocation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const session = useAdminSession()
  useAdminTheme()
  const next = encodeURIComponent(location.pathname + location.search)

  if (!getAuthToken() || (session.error instanceof AxiosError && session.error.response?.status === 401)) {
    return <Navigate to={`/admin/login?next=${next}`} replace />
  }

  if (session.isPending) {
    return <div className="grid min-h-svh place-items-center bg-admin-bg text-sm text-admin-muted">{a.checkingSession}</div>
  }

  if (session.isError || !session.data?.is_admin) {
    return (
      <div className="grid min-h-svh place-items-center bg-admin-bg px-4">
        <div className="max-w-sm rounded-2xl bg-admin-card p-8 text-center shadow-sm ring-1 ring-admin-border">
          <h1 className="text-lg font-bold text-admin-fg">{a.forbiddenTitle}</h1>
          <p className="mt-2 text-sm leading-6 text-admin-muted">{a.forbiddenBody}</p>
          <button
            type="button"
            onClick={async () => {
              await logout().catch(() => undefined)
              queryClient.clear()
              navigate('/admin/login', { replace: true })
            }}
            className="mt-6 rounded-lg bg-admin-primary px-5 py-2.5 text-sm font-semibold text-admin-primary-foreground hover:bg-admin-primary-hover"
          >
            {a.switchAccount}
          </button>
        </div>
      </div>
    )
  }

  return <>{children}</>
}
