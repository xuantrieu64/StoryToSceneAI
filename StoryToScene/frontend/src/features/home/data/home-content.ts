import { anchor, sectionIds, siteLinks } from '@/config/site-links'
import type { Messages } from '@/i18n'

/*
 * Dữ liệu cấu trúc của trang chủ (link, ảnh, mã, icon…). Chữ hiển thị nằm trong bộ dịch
 * `src/i18n/locales/{vi,en}/home.ts`; các hàm `get…(t)` ghép hai phần theo ngôn ngữ hiện tại.
 *
 * Ảnh minh họa: Figma MCP đã hết lượt gọi nên chưa tải được ảnh gốc của thiết kế.
 * Tạm dùng ảnh cùng chủ đề đã có trong dự án – thay file tại đây khi có ảnh xuất từ Figma.
 */
import terminalStill from '@/assets/home/hero/trinh-tham.jpg'
import genreHaiHuoc from '@/assets/home/genres/hai-huoc.jpg'
import genreThanhXuan from '@/assets/home/genres/thanh-xuan.jpg'
import genreGiaDinh from '@/assets/home/genres/gia-dinh.jpg'
import genreSuThi from '@/assets/home/genres/su-thi.jpg'
import genreKinhDi from '@/assets/home/genres/kinh-di.jpg'
import genreHanhDong from '@/assets/home/genres/hanh-dong.jpg'
import genreTrinhTham from '@/assets/home/genres/trinh-tham.jpg'
import genreTienHiep from '@/assets/home/genres/tien-hiep.jpg'

export const images = { terminalStill }

/* ------------------------------ Điều hướng ------------------------------ */

/** `page`: trang mà mục menu này đại diện (để đánh dấu đang chọn). */
export type NavItem = { id: string; label: string; href?: string; page?: 'tutorials' | 'blog' }

/** Menu chính (theo thiết kế trang Hướng dẫn). Section "Quy trình sản xuất" không còn trong menu, vẫn nằm trên trang chủ. */
export function getMainNav(t: Messages): NavItem[] {
  const nav = t.home.nav
  return [
    { id: 'pipeline', label: nav.pipeline, href: anchor(sectionIds.pipeline) },
    { id: 'genres', label: nav.genres, href: anchor(sectionIds.genres) },
    { id: 'pricing', label: nav.pricing, href: anchor(sectionIds.pricing) },
    { id: 'faq', label: nav.faq, href: anchor(sectionIds.faq) },
    { id: 'tutorials', label: nav.tutorials, href: siteLinks.tutorials, page: 'tutorials' },
    { id: 'blog', label: nav.blog, href: siteLinks.blog, page: 'blog' },
  ]
}

/* ---------------------------------- Hero ---------------------------------- */

export const terminalDemo = { dramaRatio: 88.4, timecode: '00:01:24' }

/* -------------------------------- Thể loại -------------------------------- */

export type Genre = { code: string; tag: string; title: string; description: string; lens: string; src: string }

const genreImages = [genreHaiHuoc, genreThanhXuan, genreGiaDinh, genreSuThi, genreKinhDi, genreHanhDong, genreTrinhTham, genreTienHiep]

export function getGenres(t: Messages): Genre[] {
  return t.home.genres.items.map((item, i) => ({ ...item, code: `#${String(i + 1).padStart(2, '0')}`, src: genreImages[i] }))
}

/* ------------------------- Quy trình biến đổi (demo) ------------------------- */

export const pipelineDemo = {
  analysisTones: ['ink', 'green', 'red', 'ink'] as const,
  scriptBlockKinds: ['shot', 'action', 'shot', 'action'] as const,
  dialogueFilter: 94,
  exportFormats: ['.FDX', '.PDF', '.DOCX'],
}

/* --------------------------------- 3 bước --------------------------------- */

const stepMeta = [
  { number: '01', icon: 'file' as const },
  { number: '02', icon: 'camera' as const, active: true },
  { number: '03', icon: 'download' as const },
]

export function getSteps(t: Messages) {
  return t.home.steps.items.map((item, i) => ({ ...item, ...stepMeta[i] }))
}

/* -------------------------------- Bảng giá -------------------------------- */

export type PlanFeature = { text: string; strong?: string; included?: boolean }
export type PricingPlan = {
  id: 'free' | 'basic' | 'pro'
  audience: string
  name: string
  price: string
  unit: string
  description: string
  features: PlanFeature[]
  cta: { label: string; href?: string }
  highlighted?: boolean
}

const planIds = ['free', 'basic', 'pro'] as const
const planHrefs: Record<PricingPlan['id'], string | undefined> = {
  free: siteLinks.register,
  basic: siteLinks.checkoutBasic,
  pro: siteLinks.checkoutPro,
}

export function getPricingPlans(t: Messages): PricingPlan[] {
  return planIds.map((id) => {
    const { cta, ...plan } = t.home.pricing.plans[id]
    return { id, ...plan, cta: { label: cta, href: planHrefs[id] }, highlighted: id === 'basic' }
  })
}

/* ------------------------------- Đánh giá ------------------------------- */

const testimonialNames = ['Trần Hoàng Nam', 'Lê Mai Chi', 'Vũ Đức Huy']

export function getTestimonials(t: Messages) {
  return t.home.testimonials.items.map((item, i) => ({ ...item, name: testimonialNames[i] }))
}

/* --------------------------------- Footer --------------------------------- */

export type FooterLink = { label: string; href?: string }

export function getFooterColumns(t: Messages): { title: string; links: FooterLink[] }[] {
  const { columns, links } = t.home.footer
  return [
    {
      title: columns.product,
      links: [
        { label: links.pipeline, href: anchor(sectionIds.pipeline) },
        { label: links.genres, href: anchor(sectionIds.genres) },
        { label: links.pricing, href: anchor(sectionIds.pricing) },
        { label: links.releaseNotes, href: siteLinks.releaseNotes },
      ],
    },
    {
      title: columns.resources,
      links: [
        { label: links.docs, href: siteLinks.docs },
        { label: links.faq, href: anchor(sectionIds.faq) },
        { label: links.blog, href: siteLinks.blog },
        { label: links.samples, href: anchor(sectionIds.pipeline) },
        { label: links.community, href: siteLinks.community },
      ],
    },
    {
      title: columns.legal,
      links: [
        { label: links.terms, href: siteLinks.terms },
        { label: links.privacy, href: siteLinks.privacy },
        { label: links.copyright, href: siteLinks.copyright },
        { label: links.partnership, href: siteLinks.partnership },
      ],
    },
  ]
}
