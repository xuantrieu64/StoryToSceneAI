import type { ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { AxiosError } from 'axios'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { getAuthToken } from '@/lib/api'
import { logout } from '../api/admin-api'
import { useAdminSession } from '../lib/use-admin-session'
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
  const next = encodeURIComponent(location.pathname + location.search)

  if (!getAuthToken() || (session.error instanceof AxiosError && session.error.response?.status === 401)) {
    return <Navigate to={`/admin/login?next=${next}`} replace />
  }

  if (session.isPending) {
    return <div className="grid min-h-svh place-items-center bg-slate-50 text-sm text-slate-500">{a.checkingSession}</div>
  }

  if (session.isError || !session.data?.is_admin) {
    return (
      <div className="grid min-h-svh place-items-center bg-slate-50 px-4">
        <div className="max-w-sm rounded-2xl bg-white p-8 text-center shadow-sm ring-1 ring-slate-200">
          <h1 className="text-lg font-bold text-slate-900">{a.forbiddenTitle}</h1>
          <p className="mt-2 text-sm leading-6 text-slate-500">{a.forbiddenBody}</p>
          <button
            type="button"
            onClick={async () => {
              await logout().catch(() => undefined)
              queryClient.clear()
              navigate('/admin/login', { replace: true })
            }}
            className="mt-6 rounded-full bg-jade-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-jade-700"
          >
            {a.switchAccount}
          </button>
        </div>
      </div>
    )
  }

  return <>{children}</>
}
