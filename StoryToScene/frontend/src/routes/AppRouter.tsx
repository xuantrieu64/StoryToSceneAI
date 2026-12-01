import { Route, Routes } from 'react-router-dom'
import routeConfig from './routeConfig'
import { GuestOnlyRoute, ProtectedRoute } from './guards'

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
    </Routes>
  )
}