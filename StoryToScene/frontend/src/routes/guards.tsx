import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { paths } from './paths'

export function ProtectedRoute({
  children,
  roles,
}: {
  children: ReactNode
  roles?: readonly string[]
}) {
  const { user, isAuthenticated, isLoading } = useAuth()
  const location = useLocation()

  // Duy trì/khôi phục phiên chạy ngầm: không hiển thị trang chờ phiên cho người dùng
  if (isLoading) return null
  if (! isAuthenticated) {
    return (
      <Navigate
        to={paths.login}
        replace
        state={{ from: location.pathname + location.search + location.hash }}
      />
    )
  }
  if (roles?.length && (!user || !roles.includes(user.role))) {
    return <Navigate to={paths.forbidden} replace />
  }

  return children
}

export function GuestOnlyRoute({ children }: { children: ReactNode }) {
  const { isAuthenticated, isLoading } = useAuth()

  if (isLoading) return null
  if (isAuthenticated) return <Navigate to={paths.dashboard} replace />

  return children
}