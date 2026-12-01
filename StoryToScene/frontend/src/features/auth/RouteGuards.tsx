import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from './AuthContext'

function AuthLoadingScreen() {
  return (
    <div className="grid min-h-svh place-items-center bg-white">
      <div className="flex items-center gap-3 text-sm font-semibold text-slate-600" role="status">
        <span className="size-5 animate-spin rounded-full border-2 border-jade-200 border-t-jade-600" />
        Đang kiểm tra phiên đăng nhập...
      </div>
    </div>
  )
}

export function ProtectedRoute() {
  const { isAuthenticated, isInitializing } = useAuth()
  const location = useLocation()

  if (isInitializing) return <AuthLoadingScreen />
  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  }
  return <Outlet />
}

export function GuestRoute() {
  const { isAuthenticated, isInitializing } = useAuth()
  if (isInitializing) return <AuthLoadingScreen />
  if (isAuthenticated) return <Navigate to="/dashboard" replace />
  return <Outlet />
}
