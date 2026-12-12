import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { paths } from './paths'
import { useT } from '@/i18n'

function AuthLoadingScreen() {
  const t = useT()
  return (
    <div className="grid min-h-svh place-items-center text-sm text-slate-600">
      {t.auth.restoringSession}
    </div>
  )
}

export function ProtectedRoute({
  children,
  roles,
}: {
  children: ReactNode
  roles?: readonly string[]
}) {
  const { user, isAuthenticated, isLoading } = useAuth()
  const location = useLocation()

  if (isLoading) return <AuthLoadingScreen />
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

  if (isLoading) return <AuthLoadingScreen />
  if (isAuthenticated) return <Navigate to={paths.dashboard} replace />

  return children
}