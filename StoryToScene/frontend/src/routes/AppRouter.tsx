import { lazy } from 'react'
import { Route, Routes } from 'react-router-dom'
import routeConfig from './routeConfig'
import { adminRoutes } from './adminRoutes'
import { GuestOnlyRoute, ProtectedRoute } from './guards'

const RequireAdmin = lazy(() => import('@/features/admin/components/RequireAdmin').then((m) => ({ default: m.RequireAdmin })))
const AdminLayout = lazy(() => import('@/features/admin/layouts/AdminLayout').then((m) => ({ default: m.AdminLayout })))

export function AppRouter() {
  return (
    <Routes>
      {routeConfig.map(({ path, element: Page, access, roles }) => {
        const page = <Page />
        const element =
          access === 'protected' ? (
            <ProtectedRoute roles={roles}>{page}</ProtectedRoute>
          ) : access === 'guestOnly' ? (
            <GuestOnlyRoute>{page}</GuestOnlyRoute>
          ) : (
            page
          )

        return <Route key={path} path={path} element={element} />
      })}

      {/* Khu quản trị: phiên Sanctum riêng (RequireAdmin) + khung Sidebar/Header dùng chung cho mọi trang con */}
      <Route
        path="/admin"
        element={
          <RequireAdmin>
            <AdminLayout />
          </RequireAdmin>
        }
      >
        {adminRoutes.map(({ path, index, element }) =>
          index ? <Route key="index" index element={element} /> : <Route key={path} path={path} element={element} />,
        )}
      </Route>
    </Routes>
  )
}
