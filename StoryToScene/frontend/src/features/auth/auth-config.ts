import { sectionIds, siteLinks } from '@/config/site-links'

/** Đường dẫn dùng trong các trang xác thực (khớp với route khai báo trong App.tsx). */
export const authRoutes = {
  home: '/',
  login: '/login',
  register: '/register',
  dashboard: '/dashboard',
} as const

/** Link tới một section trên trang chủ (tải trang chủ rồi cuộn tới section). */
const homeSection = (id: string) => `/#${id}`

/** Menu header trang Đăng nhập / Đăng ký – trỏ tới các section đã có trên trang chủ. */
/** Nhãn hiển thị: `t.auth.header.nav[id]`. */
export const authNav: {
  features: { id: 'pipeline' | 'genres' | 'steps'; href: string }[]
  links: { id: 'pricing' | 'tutorials' | 'blog'; href: string | undefined }[]
} = {
  /** Dropdown "Tính năng" */
  features: [
    { id: 'pipeline', href: homeSection(sectionIds.pipeline) },
    { id: 'genres', href: homeSection(sectionIds.genres) },
    { id: 'steps', href: homeSection(sectionIds.steps) },
  ],
  links: [
    { id: 'pricing', href: homeSection(sectionIds.pricing) },
    { id: 'tutorials', href: homeSection(sectionIds.faq) },
    { id: 'blog', href: siteLinks.blog },
  ],
}

