import { ExternalLink, PanelLeftClose, PanelLeftOpen, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { LogoMark } from '@/features/home/components/shared/Logo'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { ADMIN_HOME, adminMenu } from '../config/admin-menu'
import type { AdminTrail } from '../lib/admin-nav'
import { AdminMenuGroup } from './AdminMenuGroup'
import { Tooltip } from './ui'

type SidebarProps = {
  trail: AdminTrail | null
  collapsed: boolean
  isDesktop: boolean
  mobileOpen: boolean
  onToggleCollapsed: () => void
  onCloseMobile: () => void
}

/**
 * Sidebar quản trị: cố định bên trái (≥ lg, thu gọn được 264px ↔ 72px), drawer trên màn hình nhỏ.
 * Nội dung menu lấy hoàn toàn từ `config/admin-menu.ts`.
 */
export function AdminSidebar({ trail, collapsed, isDesktop, mobileOpen, onToggleCollapsed, onCloseMobile }: SidebarProps) {
  const a = useT().admin
  const s = a.shell
  const hiddenDrawer = !isDesktop && !mobileOpen

  return (
    <>
      {/* Lớp phủ khi drawer mở */}
      <div
        aria-hidden="true"
        onClick={onCloseMobile}
        className={cn('fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-[1px] transition-opacity lg:hidden', mobileOpen ? 'opacity-100' : 'pointer-events-none opacity-0')}
      />
      <aside
        id="admin-sidebar"
        inert={hiddenDrawer}
        aria-label={s.mainNav}
        className={cn(
          'fixed inset-y-0 left-0 z-50 flex flex-col bg-admin-sidebar text-slate-300 transition-[width,transform] duration-200 ease-out',
          'w-[280px] max-w-[85vw] lg:max-w-none',
          collapsed ? 'lg:w-18' : 'lg:w-66',
          mobileOpen ? 'translate-x-0 shadow-2xl' : '-translate-x-full lg:translate-x-0',
        )}
      >
        {/* Header Sidebar */}
        <div className={cn('flex h-16 shrink-0 items-center gap-2 border-b border-admin-sidebar-border', collapsed ? 'justify-center px-2' : 'px-4')}>
          {!collapsed && (
            <Link to={ADMIN_HOME} className="flex min-w-0 flex-1 items-center gap-2.5 rounded-lg focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none">
              <span className="grid h-9 w-11 shrink-0 place-items-center rounded-lg bg-white p-1">
                <LogoMark className="h-full" />
              </span>
              <span className="flex min-w-0 flex-col">
                <span className="truncate text-[15px] leading-5 font-bold tracking-[-0.01em] text-white">StoryToScene<span className="text-admin-sidebar-icon-active">AI</span></span>
                <span className="truncate text-2xs leading-4 font-semibold tracking-[0.08em] text-admin-muted uppercase">{s.area}</span>
              </span>
            </Link>
          )}
          {isDesktop ? (
            <Tooltip label={collapsed ? s.expand : s.collapse} side="right">
              <button
                type="button"
                onClick={onToggleCollapsed}
                aria-label={collapsed ? s.expand : s.collapse}
                aria-controls="admin-sidebar"
                aria-expanded={!collapsed}
                className="grid size-9 shrink-0 place-items-center rounded-lg text-slate-400 transition-colors hover:bg-admin-sidebar-hover hover:text-white focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none"
              >
                {collapsed ? <PanelLeftOpen aria-hidden="true" className="size-[18px]" /> : <PanelLeftClose aria-hidden="true" className="size-[18px]" />}
              </button>
            </Tooltip>
          ) : (
            <button
              type="button"
              onClick={onCloseMobile}
              aria-label={s.closeMenu}
              className="grid size-9 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-admin-sidebar-hover hover:text-white focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none"
            >
              <X aria-hidden="true" className="size-5" />
            </button>
          )}
        </div>

        {/* Menu */}
        <nav aria-label={s.mainNav} className={cn('flex-1 space-y-5 overflow-y-auto overscroll-contain py-4 [scrollbar-color:rgb(255_255_255/0.1)_transparent] [scrollbar-width:thin]', collapsed ? 'px-3' : 'px-3')}>
          {adminMenu.map((group, index) => (
            <AdminMenuGroup key={group.id} group={group} trail={trail} collapsed={collapsed} first={index === 0} />
          ))}
        </nav>

        {/* Footer Sidebar */}
        <div className="shrink-0 border-t border-admin-sidebar-border p-3">
          <Tooltip label={a.viewBlog} side="right" disabled={!collapsed}>
            <a
              href="/blog"
              target="_blank"
              rel="noopener"
              aria-label={collapsed ? a.viewBlog : undefined}
              className={cn(
                'flex h-9 items-center gap-3 rounded-lg text-sm font-medium text-slate-400 transition-colors hover:bg-admin-sidebar-hover hover:text-white focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none',
                collapsed ? 'justify-center' : 'px-3',
              )}
            >
              <ExternalLink aria-hidden="true" className="size-[18px] shrink-0" />
              {!collapsed && <span className="truncate">{a.viewBlog}</span>}
            </a>
          </Tooltip>
        </div>
      </aside>
    </>
  )
}
