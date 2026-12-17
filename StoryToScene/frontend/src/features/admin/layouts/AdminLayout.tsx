import { Suspense, useEffect, useMemo, useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { sendAdminHeartbeat } from '../api/admin-api'
import { AdminHeader } from '../components/AdminHeader'
import { AdminSidebar } from '../components/AdminSidebar'
import { LoadingState } from '../components/ui'
import { useAdminSidebar } from '../hooks/useAdminSidebar'
import { useAdminTheme } from '../hooks/useAdminTheme'
import { AdminPageTitleContext } from '../lib/admin-page-context'
import { findAdminTrail } from '../lib/admin-nav'

/**
 * Khung quản trị dùng chung cho mọi route /admin/* (đặt bên trong RequireAdmin):
 * Sidebar cố định bên trái + Header dính phía trên + vùng nội dung (<Outlet />).
 * Khung không render lại khi chuyển trang – chỉ vùng nội dung thay đổi.
 */
export function AdminLayout() {
  const s = useT().admin.shell
  const location = useLocation()
  const sidebar = useAdminSidebar()
  const [pageTitle, setPageTitle] = useState<string | null>(null)
  const trail = useMemo(() => findAdminTrail(location.pathname), [location.pathname])

  // Design token thương hiệu của khu quản trị (`.admin-theme` trong index.css)
  useAdminTheme()

  // Duy trì trạng thái online cho phiên quản trị khi tab đang mở
  useEffect(() => {
    const ping = () => {
      if (document.visibilityState === 'visible') {
        void sendAdminHeartbeat().catch(() => undefined)
      }
    }
    const timer = window.setInterval(ping, 90_000)
    const onVisibility = () => {
      if (document.visibilityState === 'visible') ping()
    }
    document.addEventListener('visibilitychange', onVisibility)
    return () => {
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisibility)
    }
  }, [])

  return (
    <AdminPageTitleContext.Provider value={setPageTitle}>
      <div className="min-h-svh bg-admin-bg font-sans text-admin-fg">
        {/* Trang quản trị không được lập chỉ mục */}
        <meta name="robots" content="noindex, nofollow" />
        <a
          href="#admin-main"
          className="sr-only z-[80] rounded-lg bg-admin-primary px-4 py-2 text-sm font-semibold text-admin-primary-foreground focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
          {s.skipToContent}
        </a>
        <AdminSidebar
          trail={trail}
          collapsed={sidebar.collapsed}
          isDesktop={sidebar.isDesktop}
          mobileOpen={sidebar.mobileOpen}
          onToggleCollapsed={sidebar.toggleCollapsed}
          onCloseMobile={sidebar.closeMobile}
        />
        <div className={cn('flex min-h-svh min-w-0 flex-col transition-[padding] duration-200 ease-out', sidebar.collapsed ? 'lg:pl-18' : 'lg:pl-66')}>
          <AdminHeader trail={trail} pageTitle={pageTitle} menuOpen={sidebar.mobileOpen} onOpenMenu={sidebar.openMobile} />
          <main id="admin-main" tabIndex={-1} className="mx-auto w-full max-w-[1440px] min-w-0 flex-1 px-4 py-6 outline-none sm:px-6 lg:px-8 lg:py-8">
            <Suspense fallback={<LoadingState label={s.loadingPage} className="py-24" />}>
              <Outlet />
            </Suspense>
          </main>
        </div>
      </div>
    </AdminPageTitleContext.Provider>
  )
}
