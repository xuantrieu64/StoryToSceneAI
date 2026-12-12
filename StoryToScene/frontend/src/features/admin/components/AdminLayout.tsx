import type { ReactNode } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { CreditCard, ExternalLink, FileText, LogOut, Tags } from 'lucide-react'
import { Link, NavLink, useNavigate } from 'react-router-dom'
import { LogoMark } from '@/features/home/components/shared/Logo'
import { cn } from '@/lib/utils'
import { logout } from '../api/admin-api'
import { useAdminSession } from '../lib/use-admin-session'
import { useT } from '@/i18n'

const navItems = [
  { to: '/admin/blog', label: 'posts' as const, icon: FileText, end: true },
  { to: '/admin/blog/taxonomies', label: 'taxonomies' as const, icon: Tags, end: false },
  { to: '/admin/plans', label: 'plans' as const, icon: CreditCard, end: false },
]

/** Khung trang quản trị (đặt bên trong RequireAdmin). */
export function AdminLayout({ title, description, actions, children }: { title: string; description?: string; actions?: ReactNode; children: ReactNode }) {
  const a = useT().admin
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const session = useAdminSession()

  const signOut = async () => {
    await logout().catch(() => undefined)
    queryClient.removeQueries({ queryKey: ['admin'] })
    navigate('/admin/login', { replace: true })
  }

  return (
    <div className="min-h-svh bg-slate-50 font-sans text-slate-900">
      {/* Trang quản trị không được lập chỉ mục */}
      <meta name="robots" content="noindex, nofollow" />
      <header className="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div className="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 sm:px-6">
          <Link to="/admin/blog" className="flex shrink-0 items-center gap-2.5">
            <LogoMark className="h-8" />
            <span className="hidden text-[15px] font-bold text-slate-900 sm:inline">{a.brand}</span>
          </Link>
          <nav aria-label={a.navLabel} className="flex min-w-0 flex-1 gap-1 overflow-x-auto [scrollbar-width:none]">
            {navItems.map(({ to, label, icon: Icon, end }) => (
              <NavLink
                key={to}
                to={to}
                end={end}
                className={({ isActive }) =>
                  cn(
                    'inline-flex h-9 shrink-0 items-center gap-2 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors',
                    isActive ? 'bg-jade-50 text-jade-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                  )
                }
              >
                <Icon aria-hidden="true" className="size-4" />
                <span className="max-sm:sr-only">{a.nav[label]}</span>
              </NavLink>
            ))}
          </nav>
          <a href="/blog" target="_blank" rel="noopener" className="hidden h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 md:inline-flex">
            {a.viewBlog} <ExternalLink aria-hidden="true" className="size-3.5" />
          </a>
          <span className="hidden max-w-40 truncate text-sm text-slate-500 lg:inline" title={session.data?.email}>
            {session.data?.name}
          </span>
          <button type="button" onClick={signOut} aria-label={a.logout} title={a.logout} className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900">
            <LogOut aria-hidden="true" className="size-4" />
          </button>
        </div>
      </header>
      <main className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:py-8">
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <div className="min-w-0">
            <h1 className="text-2xl leading-8 font-bold tracking-[-0.02em] text-slate-900">{title}</h1>
            {description && <p className="mt-1 max-w-2xl text-sm leading-6 text-slate-500">{description}</p>}
          </div>
          {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
        {children}
      </main>
    </div>
  )
}
