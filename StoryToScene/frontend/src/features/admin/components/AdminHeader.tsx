import { Menu as MenuIcon } from 'lucide-react'
import { useT } from '@/i18n'
import type { AdminTrail } from '../lib/admin-nav'
import { AdminBreadcrumb } from './AdminBreadcrumb'
import { AdminLanguageToggle } from './AdminLanguageToggle'
import { AdminNotifications } from './AdminNotifications'
import { AdminQuickSearch } from './AdminQuickSearch'
import { AdminUserMenu } from './AdminUserMenu'
import { adminButton } from './ui'

type HeaderProps = { trail: AdminTrail | null; pageTitle: string | null; menuOpen: boolean; onOpenMenu: () => void }

/** Header dính trên vùng nội dung: Breadcrumb · Tìm nhanh · Thông báo · VI/EN · Tài khoản. */
export function AdminHeader({ trail, pageTitle, menuOpen, onOpenMenu }: HeaderProps) {
  const s = useT().admin.shell
  return (
    <header className="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-2 border-b border-admin-border bg-admin-header/90 px-4 backdrop-blur supports-[backdrop-filter]:bg-admin-header/75 sm:gap-3 sm:px-6 lg:px-8">
      <button
        type="button"
        onClick={onOpenMenu}
        aria-label={s.openMenu}
        aria-controls="admin-sidebar"
        aria-expanded={menuOpen}
        className={adminButton({ variant: 'ghost', size: 'icon', className: '-ml-2 lg:hidden' })}
      >
        <MenuIcon aria-hidden="true" />
      </button>
      <AdminBreadcrumb trail={trail} pageTitle={pageTitle} className="flex-1" />
      <div className="flex shrink-0 items-center gap-1.5 sm:gap-2">
        <AdminQuickSearch />
        <AdminNotifications />
        <AdminLanguageToggle className="max-[400px]:hidden" />
        <span aria-hidden="true" className="mx-0.5 h-6 w-px bg-slate-200 max-sm:hidden" />
        <AdminUserMenu />
      </div>
    </header>
  )
}
