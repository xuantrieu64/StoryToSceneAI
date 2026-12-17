import { Globe, Mail, MessageCircle } from 'lucide-react'
import { anchor, sectionIds, siteLinks } from '@/config/site-links'
import { ActionLink } from './shared/ActionLink'
import { LogoMark } from './shared/Logo'
import { Container } from './shared/Container'
import { useT } from '@/i18n'

const year = new Date().getFullYear()

/**
 * @param onHomePage  false khi footer nằm ở trang khác trang chủ (vd. Blog): link section "#…" được đổi thành "/#…".
 */
export function SiteFooter({ onHomePage = true }: { onHomePage?: boolean }) {
  const t = useT()
  const resolve = (href?: string) => (href && !onHomePage && href.startsWith('#') ? `/${href}` : href)

  return (
    <footer className="border-t border-slate-100 bg-white">
      <Container className="py-12 lg:py-16">
        <div className="grid grid-cols-1 gap-10 sm:grid-cols-3 lg:grid-cols-[1.6fr_1fr_1fr_1fr]">
          <div className="sm:col-span-3 lg:col-span-1">
            <span className="flex items-center gap-2.5">
              <LogoMark />
              <span className="text-[17px] leading-5 font-bold tracking-[-0.02em] text-slate-900">
                StoryToScene <span className="text-jade-500">AI</span>
              </span>
            </span>
            <p className="mt-4 max-w-sm text-[13px] leading-6 text-slate-500">
              {t.home.footer.tagline}
            </p>
            <ul className="mt-5 flex items-center gap-2">
              <li><ActionLink href={siteLinks.website} aria-label="Website" unavailableLabel={t.home.footer.socialUnavailable('Website')} className="flex size-8 items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"><Globe aria-hidden="true" className="size-4" /></ActionLink></li>
              <li><ActionLink href={siteLinks.email} aria-label="Email" unavailableLabel={t.home.footer.socialUnavailable('Email')} className="flex size-8 items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"><Mail aria-hidden="true" className="size-4" /></ActionLink></li>
              <li><ActionLink href={siteLinks.zalo} aria-label="Zalo" unavailableLabel={t.home.footer.socialUnavailable('Zalo')} className="flex size-8 items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"><MessageCircle aria-hidden="true" className="size-4" /></ActionLink></li>
            </ul>
          </div>

          <nav aria-label={t.home.footer.columns.product}>
            <h2 className="text-xs leading-4 font-semibold tracking-[0.06em] text-slate-900 uppercase">{t.home.footer.columns.product}</h2>
            <ul className="mt-4 flex flex-col gap-3">
              <li><ActionLink href={resolve(anchor(sectionIds.pipeline))} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.nav.pipeline}</ActionLink></li>
              <li><ActionLink href={resolve(anchor(sectionIds.genres))} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.genres}</ActionLink></li>
              <li><ActionLink href={resolve(anchor(sectionIds.pricing))} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.nav.pricing}</ActionLink></li>
              <li><ActionLink href={siteLinks.releaseNotes} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.releaseNotes}</ActionLink></li>
            </ul>
          </nav>
          <nav aria-label={t.home.footer.columns.resources}>
            <h2 className="text-xs leading-4 font-semibold tracking-[0.06em] text-slate-900 uppercase">{t.home.footer.columns.resources}</h2>
            <ul className="mt-4 flex flex-col gap-3">
              <li><ActionLink href={siteLinks.docs} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.docs}</ActionLink></li>
              <li><ActionLink href={resolve(anchor(sectionIds.faq))} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.faq.title}</ActionLink></li>
              <li><ActionLink href={siteLinks.blog} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.blog}</ActionLink></li>
              <li><ActionLink href={resolve(anchor(sectionIds.pipeline))} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.samples}</ActionLink></li>
              <li><ActionLink href={siteLinks.community} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.community}</ActionLink></li>
            </ul>
          </nav>
          <nav aria-label={t.home.footer.columns.legal}>
            <h2 className="text-xs leading-4 font-semibold tracking-[0.06em] text-slate-900 uppercase">{t.home.footer.columns.legal}</h2>
            <ul className="mt-4 flex flex-col gap-3">
              <li><ActionLink href={siteLinks.terms} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.terms}</ActionLink></li>
              <li><ActionLink href={siteLinks.privacy} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.privacy}</ActionLink></li>
              <li><ActionLink href={siteLinks.copyright} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.copyright}</ActionLink></li>
              <li><ActionLink href={siteLinks.partnership} className="text-[13px] leading-5 text-slate-500 transition-colors hover:text-slate-900">{t.home.footer.links.partnership}</ActionLink></li>
            </ul>
          </nav>
        </div>

        <div className="mt-12 flex flex-col gap-3 border-t border-slate-100 pt-6 text-xs leading-4 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-slate-400">{t.home.footer.copyright(year)}</p>
          <p className="flex items-center gap-3 font-medium tracking-[0.06em] text-slate-500 uppercase">
            Cinematic Auteur Engine
            <span aria-hidden="true" className="size-1 rounded-full bg-slate-300" />
            <span className="flex items-center gap-1.5 text-jade-600">
              <span aria-hidden="true" className="size-1.5 rounded-full bg-jade-500" />
              System online
            </span>
          </p>
        </div>
      </Container>
    </footer>
  )
}
