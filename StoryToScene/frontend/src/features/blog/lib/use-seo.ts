import { useEffect } from 'react'
import type { BlogSeo } from '../api/blog-api'

/** Giá trị mặc định – trùng với index.html, khôi phục khi rời trang Blog. */
const DEFAULT_TITLE = 'StoryToScene – Biến truyện thành kịch bản phim ngắn'
const DEFAULT_DESCRIPTION =
  'StoryToScene – Dán một chương truyện, AI tự động bóc tách sự kiện và tạo kịch bản phân cảnh chuẩn điện ảnh cho phim ngắn.'

const MANAGED = 'data-seo'

function upsertMeta(attr: 'name' | 'property', key: string, content: string | null | undefined) {
  const selector = `meta[${attr}="${key}"]`
  let el = document.head.querySelector<HTMLMetaElement>(selector)
  if (!content) {
    if (el?.hasAttribute(MANAGED)) el.remove()
    return
  }
  if (!el) {
    el = document.createElement('meta')
    el.setAttribute(attr, key)
    el.setAttribute(MANAGED, 'client')
    document.head.appendChild(el)
  }
  el.setAttribute('content', content)
}

/**
 * Đồng bộ thẻ SEO của trang vào <head> khi điều hướng trong SPA.
 * Trang tải trực tiếp đã có thẻ do Laravel chèn (data-seo="server"): hook cập nhật đúng các thẻ đó
 * (không tạo bản trùng). Khi rời trang, xóa thẻ quản lý và khôi phục title/description mặc định.
 */
export function useSeo(seo: BlogSeo | null | undefined) {
  useEffect(() => {
    if (!seo) return

    // Xóa thẻ server chèn không còn khớp (vd. bài trước) – sẽ được tạo lại bên dưới.
    document.head.querySelectorAll(`[${MANAGED}]`).forEach((el) => {
      if (el.tagName === 'TITLE' || el.getAttribute('type') === 'application/ld+json' || el.getAttribute('property') === 'article:tag') el.remove()
    })

    document.title = seo.title
    upsertMeta('name', 'description', seo.description)
    upsertMeta('name', 'keywords', seo.keywords)
    upsertMeta('name', 'robots', seo.robots)

    let canonical = document.head.querySelector<HTMLLinkElement>('link[rel="canonical"]')
    if (!canonical) {
      canonical = document.createElement('link')
      canonical.rel = 'canonical'
      canonical.setAttribute(MANAGED, 'client')
      document.head.appendChild(canonical)
    }
    canonical.href = seo.canonical

    for (const [key, value] of Object.entries(seo.og)) {
      if (key === 'tags') {
        for (const tag of (value as string[] | undefined) ?? []) {
          const el = document.createElement('meta')
          el.setAttribute('property', 'article:tag')
          el.setAttribute('content', tag)
          el.setAttribute(MANAGED, 'client')
          document.head.appendChild(el)
        }
        continue
      }
      const property = ['published_time', 'modified_time', 'section'].includes(key)
        ? `article:${key}`
        : key === 'image_alt'
          ? 'og:image:alt'
          : `og:${key}`
      upsertMeta('property', property, typeof value === 'string' ? value : null)
    }

    for (const [key, value] of Object.entries(seo.twitter)) {
      upsertMeta('name', `twitter:${key === 'image_alt' ? 'image:alt' : key}`, value)
    }

    for (const schema of seo.json_ld) {
      const script = document.createElement('script')
      script.type = 'application/ld+json'
      script.setAttribute(MANAGED, 'client')
      script.textContent = JSON.stringify(schema)
      document.head.appendChild(script)
    }

    return () => {
      document.head.querySelectorAll(`[${MANAGED}]`).forEach((el) => el.remove())
      document.title = DEFAULT_TITLE
      upsertMeta('name', 'description', DEFAULT_DESCRIPTION)
    }
  }, [seo])
}
