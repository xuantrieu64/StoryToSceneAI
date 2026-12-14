import { useQueryClient } from '@tanstack/react-query'
import { ChevronDown, ExternalLink, Home, LogOut } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import { useT } from '@/i18n'
import { logout } from '../api/admin-api'
import { useAdminSession } from '../lib/use-admin-session'
import { Badge, Dropdown, DropdownItem, DropdownLabel, DropdownLinkItem, DropdownSeparator } from './ui'

function initials(name: string | undefined) {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return 'A'
  const first = parts[0][0]
  const last = parts.length > 1 ? parts[parts.length - 1][0] : ''
  return (first + last).toUpperCase()
}

/** Avatar + menu tài khoản quản trị (thông tin, liên kết nhanh, đăng xuất). */
export function AdminUserMenu() {
  const a = useT().admin
  const s = a.shell.account
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const session = useAdminSession()
  const user = session.data

  const signOut = async () => {
    await logout().catch(() => undefined)
    queryClient.removeQueries({ queryKey: ['admin'] })
    navigate('/admin/login', { replace: true })
  }

  return (
    <Dropdown
      trigger={
        <button
          type="button"
          aria-label={s.label}
          className="flex h-9 items-center gap-2 rounded-lg pr-1.5 pl-0.5 transition-colors hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none data-[popup-open]:bg-slate-100"
        >
          <span aria-hidden="true" className="grid size-8 place-items-center rounded-full bg-admin-primary text-xs font-semibold text-admin-primary-foreground">
            {initials(user?.name)}
          </span>
          <span className="hidden max-w-32 truncate text-sm font-medium text-slate-700 xl:inline">{user?.name}</span>
          <ChevronDown aria-hidden="true" className="size-4 text-slate-400 max-sm:hidden" />
        </button>
      }
    >
      <DropdownLabel>
        <div className="flex items-center gap-2">
          <p className="truncate text-sm font-semibold text-admin-fg">{user?.name}</p>
          <Badge tone="primary">{s.admin}</Badge>
        </div>
        <p className="mt-0.5 truncate text-xs text-admin-muted">{user?.email}</p>
      </DropdownLabel>
      <DropdownSeparator />
      <DropdownLinkItem render={<a href="/blog" target="_blank" rel="noopener" />}>
        <ExternalLink aria-hidden="true" /> {s.viewBlog}
      </DropdownLinkItem>
      <DropdownLinkItem render={<Link to="/" />}>
        <Home aria-hidden="true" /> {s.viewSite}
      </DropdownLinkItem>
      <DropdownSeparator />
      <DropdownItem tone="danger" onClick={signOut}>
        <LogOut aria-hidden="true" /> {s.logout}
      </DropdownItem>
    </Dropdown>
  )
}
