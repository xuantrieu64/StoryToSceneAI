import { useEffect, useId, useState } from 'react'
import { ArrowRight, Menu, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { anchor, sectionIds, siteLinks } from '@/config/site-links'
import { cn } from '@/lib/utils'
import { LanguageToggle } from './LanguageToggle'
import { ActionLink } from './shared/ActionLink'
import { homeButton } from './shared/button-styles'
import { Logo } from './shared/Logo'
import { Container } from './shared/Container'
import { useAuth } from '@/auth/useAuth'
import { useT } from '@/i18n'

type SiteHeaderProps = {
  /**
   * Trang đang hiển thị header. Ở trang chủ, link section là anchor trong trang (#...);
   * ở trang khác, link trỏ về trang chủ (/#...). Mục tương ứng được đánh dấu đang chọn.
   */
  page?: 'home' | 'tutorials' | 'blog'
}

export function SiteHeader({ page = 'home' }: SiteHeaderProps) {
  const t = useT()
  const { isAuthenticated } = useAuth()
  const [open, setOpen] = useState(false)
  const panelId = useId()

  // Đóng menu thu gọn bằng Esc hoặc khi màn hình đủ rộng (≥1280px) để hiện menu đầy đủ.
  useEffect(() => {
    if (!open) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false)
    const mq = window.matchMedia('(min-width: 1280px)')
    const onChange = () => mq.matches && setOpen(false)
    window.addEventListener('keydown', onKey)
    mq.addEventListener('change', onChange)
    return () => {
      window.removeEventListener('keydown', onKey)
      mq.removeEventListener('change', onChange)
    }
  }, [open])

  const close = () => setOpen(false)
  const navLink = 'text-sm leading-5 font-medium whitespace-nowrap text-slate-600 transition-colors hover:text-slate-900'
  const isHome = page === 'home'

  /** Link menu: route nội bộ dùng react-router, anchor section dùng thẻ <a>. */
  const renderNavLink = (label: string, href: string, itemPage: 'tutorials' | 'blog' | undefined, className: string, onClick?: () => void) => {
    if (href.startsWith('/')) {
      const active = itemPage === page
      return (
        <Link to={href} onClick={onClick} aria-current={active ? 'page' : undefined} className={cn(className, active && 'font-semibold text-jade-700 hover:text-jade-700')}>
          {label}
        </Link>
      )
    }
    return (
      <a href={isHome ? href : `/${href}`} onClick={onClick} className={className}>
        {label}
      </a>
    )
  }

  return (
    <header className="sticky top-0 z-50 border-b border-slate-100 bg-white/90 backdrop-blur-md">
      <Container className="flex h-[72px] items-center justify-between gap-4">
        {isHome ? (
          <a href={anchor(sectionIds.top)} aria-label={t.home.header.homeTop} className="rounded-lg">
            <Logo />
          </a>
        ) : (
          <Link to="/" aria-label={t.common.brandHome} className="rounded-lg">
            <Logo />
          </Link>
        )}

        <nav aria-label={t.home.header.mainNav} className="hidden xl:block">
          <ul className="flex items-center gap-8">
            <li>{renderNavLink(t.home.nav.pipeline, anchor(sectionIds.pipeline), undefined, navLink)}</li>
            <li>{renderNavLink(t.home.nav.genres, anchor(sectionIds.genres), undefined, navLink)}</li>
            <li>{renderNavLink(t.home.nav.pricing, anchor(sectionIds.pricing), undefined, navLink)}</li>
            <li>{renderNavLink('FAQ', anchor(sectionIds.faq), undefined, navLink)}</li>
            <li>{renderNavLink(t.home.nav.tutorials, siteLinks.tutorials ?? '/tutorials', 'tutorials', cn(navLink, page === 'tutorials' && "relative after:absolute after:inset-x-0 after:-bottom-[26px] after:h-0.5 after:rounded-full after:bg-jade-500 after:content-['']"))}</li>
            <li>{renderNavLink('Blog', siteLinks.blog ?? '/blog', 'blog', cn(navLink, page === 'blog' && "relative after:absolute after:inset-x-0 after:-bottom-[26px] after:h-0.5 after:rounded-full after:bg-jade-500 after:content-['']"))}</li>
          </ul>
        </nav>

        <div className="flex items-center gap-3 sm:gap-5">
          <LanguageToggle className="hidden sm:flex" />
          <span aria-hidden="true" className="hidden h-5 w-px bg-slate-200 sm:block" />
          {isAuthenticated ? (
            <ActionLink href="/dashboard" className="hidden text-sm leading-5 font-semibold text-jade-700 sm:inline">
              {t.home.header.myProjects}
            </ActionLink>
          ) : (
            <ActionLink href={siteLinks.login} className="hidden text-sm leading-5 font-semibold text-slate-700 sm:inline">
              {t.home.header.login}
            </ActionLink>
          )}
          {/* < 640px: nút này chuyển vào menu ☰ để header không bị tràn */}
          <ActionLink href={siteLinks.register} className={cn(homeButton({ size: 'sm' }), 'hidden sm:inline-flex')}>
            {t.home.header.tryFree}
            <ArrowRight aria-hidden="true" />
          </ActionLink>
          <button
            type="button"
            className="-mr-1 inline-flex size-10 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 xl:hidden"
            aria-expanded={open}
            aria-controls={panelId}
            aria-label={open ? t.common.closeMenu : t.common.openMenu}
            onClick={() => setOpen((v) => !v)}
          >
            {open ? <X className="size-5" aria-hidden="true" /> : <Menu className="size-5" aria-hidden="true" />}
          </button>
        </div>
      </Container>

      {/* Menu thu gọn (mobile / tablet) */}
      <div id={panelId} hidden={!open} className="border-t border-slate-100 bg-white xl:hidden">
        <Container className="pb-4">
          <nav aria-label={t.home.header.compactNav}>
            <ul className="flex flex-col py-2">
              <li>{renderNavLink(t.home.nav.pipeline, anchor(sectionIds.pipeline), undefined, cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
              <li>{renderNavLink(t.home.nav.genres, anchor(sectionIds.genres), undefined, cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
              <li>{renderNavLink(t.home.nav.pricing, anchor(sectionIds.pricing), undefined, cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
              <li>{renderNavLink('FAQ', anchor(sectionIds.faq), undefined, cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
              <li>{renderNavLink(t.home.nav.tutorials, siteLinks.tutorials ?? '/tutorials', 'tutorials', cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
              <li>{renderNavLink('Blog', siteLinks.blog ?? '/blog', 'blog', cn(navLink, 'block rounded-lg px-2 py-3 hover:bg-slate-50'), close)}</li>
            </ul>
          </nav>
          <div className="flex items-center justify-between gap-3 border-t border-slate-100 px-2 pt-4 sm:hidden">
            <LanguageToggle />
            {isAuthenticated ? (
              <ActionLink href="/dashboard" className="text-sm leading-5 font-semibold text-jade-700">
                {t.home.header.myProjects}
              </ActionLink>
            ) : (
              <ActionLink href={siteLinks.login} className="text-sm leading-5 font-semibold text-slate-700">
                {t.home.header.login}
              </ActionLink>
            )}
          </div>
          <ActionLink
            href={siteLinks.register}
            onClick={close}
            className={cn(homeButton({ size: 'block' }), 'mt-4 sm:hidden')}
          >
            {t.home.header.tryFree}
            <ArrowRight aria-hidden="true" />
          </ActionLink>
        </Container>
      </div>
    </header>
  )
}
