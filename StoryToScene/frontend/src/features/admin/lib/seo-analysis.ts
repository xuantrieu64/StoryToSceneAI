/** Slug giống phía server (App\Support\Slug): bỏ dấu tiếng Việt, chữ thường, nối bằng "-". */
export function slugify(value: string, maxLength = 120): string {
  let slug = value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
  if (slug.length > maxLength) {
    slug = slug.slice(0, maxLength).replace(/-+$/, '')
    const cut = slug.lastIndexOf('-')
    if (cut > maxLength * 0.6) slug = slug.slice(0, cut)
  }
  return slug
}

/** Văn bản thuần từ Markdown (bỏ ảnh, link giữ chữ, bỏ ký hiệu định dạng). */
export function markdownToText(markdown: string): string {
  return markdown
    .replace(/```[\s\S]*?```/g, ' ')
    .replace(/!\[[^\]]*]\([^)]*\)/g, ' ')
    .replace(/\[([^\]]*)]\([^)]*\)/g, '$1')
    .replace(/^#{1,6}\s+/gm, '')
    .replace(/[*_`>|#-]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
}

export const countWords = (text: string) => (text.trim() ? text.trim().split(/\s+/u).length : 0)

const norm = (s: string) => s.normalize('NFC').toLocaleLowerCase('vi')

function countOccurrences(text: string, keyword: string): number {
  if (!keyword) return 0
  const haystack = norm(text)
  const needle = norm(keyword)
  let count = 0
  let index = haystack.indexOf(needle)
  while (index !== -1) {
    count++
    index = haystack.indexOf(needle, index + needle.length)
  }
  return count
}

export type SeoStatus = 'good' | 'warn' | 'bad'
export type SeoCheck = { id: string; status: SeoStatus; message: string }

export type SeoInput = {
  title: string
  slug: string
  excerpt: string
  content: string
  seoTitle: string
  seoDescription: string
  seoKeywords: string
  focusKeyword: string
  thumbnailUrl: string
  thumbnailAlt: string
}

/** Giới hạn hiển thị khuyến nghị trên trang kết quả Google. */
export const SEO_TITLE_RANGE = { min: 30, max: 60 }
export const META_DESCRIPTION_RANGE = { min: 120, max: 160 }

export function analyzeSeo(input: SeoInput): { checks: SeoCheck[]; score: number } {
  const checks: SeoCheck[] = []
  const add = (id: string, status: SeoStatus, message: string) => checks.push({ id, status, message })

  const keyword = input.focusKeyword.trim()
  const effectiveTitle = input.seoTitle.trim() || input.title.trim()
  const effectiveDescription = input.seoDescription.trim() || input.excerpt.trim()
  const text = markdownToText(input.content)
  const words = countWords(text)
  const headings = [...input.content.matchAll(/^(#{1,6})\s+(.+)$/gm)].map((m) => ({ level: m[1].length, text: m[2].trim() }))
  const images = [...input.content.matchAll(/!\[([^\]]*)]\(([^)\s]+)[^)]*\)/g)].map((m) => ({ alt: m[1].trim(), src: m[2] }))
  const firstParagraph = input.content
    .split(/\n\s*\n/)
    .map((p) => p.trim())
    .find((p) => p && !p.startsWith('#') && !p.startsWith('!['))

  // --- Focus keyword ---
  if (!keyword) {
    add('keyword', 'bad', 'Chưa có Focus Keyword – nhập từ khóa chính bài viết muốn lên top.')
  } else {
    add('kw-title', countOccurrences(effectiveTitle, keyword) ? 'good' : 'bad', countOccurrences(effectiveTitle, keyword) ? 'Từ khóa có trong SEO Title.' : 'SEO Title chưa chứa từ khóa chính.')
    add(
      'kw-desc',
      countOccurrences(effectiveDescription, keyword) ? 'good' : 'warn',
      countOccurrences(effectiveDescription, keyword) ? 'Từ khóa có trong Meta Description.' : 'Meta Description chưa chứa từ khóa chính.',
    )
    const kwSlug = slugify(keyword)
    add('kw-slug', kwSlug && input.slug.includes(kwSlug) ? 'good' : 'warn', kwSlug && input.slug.includes(kwSlug) ? 'Từ khóa có trong URL (slug).' : 'URL (slug) chưa chứa từ khóa chính.')
    add(
      'kw-intro',
      firstParagraph && countOccurrences(firstParagraph, keyword) ? 'good' : 'warn',
      firstParagraph && countOccurrences(firstParagraph, keyword) ? 'Từ khóa xuất hiện ở đoạn mở đầu.' : 'Nên đưa từ khóa vào đoạn mở đầu bài viết.',
    )
    const inHeading = headings.some((h) => h.level >= 2 && countOccurrences(h.text, keyword))
    add('kw-heading', inHeading ? 'good' : 'warn', inHeading ? 'Từ khóa có trong ít nhất một tiêu đề H2/H3.' : 'Nên dùng từ khóa trong ít nhất một tiêu đề H2/H3.')
    if (words > 0) {
      const keywordWords = countWords(keyword)
      const density = (countOccurrences(text, keyword) * keywordWords * 100) / words
      const label = `Mật độ từ khóa ${density.toFixed(1)}%`
      add('kw-density', density >= 0.5 && density <= 2.5 ? 'good' : density > 2.5 ? 'warn' : 'warn', density > 2.5 ? `${label} – quá dày, dễ bị coi là nhồi từ khóa.` : density < 0.5 ? `${label} – hơi thấp (nên 0,5–2,5%).` : `${label} – hợp lý.`)
    }
  }

  // --- Title & description ---
  const titleLength = effectiveTitle.length
  add(
    'title-length',
    titleLength >= SEO_TITLE_RANGE.min && titleLength <= SEO_TITLE_RANGE.max ? 'good' : titleLength === 0 ? 'bad' : 'warn',
    titleLength > SEO_TITLE_RANGE.max
      ? `SEO Title dài ${titleLength} ký tự – Google có thể cắt bớt (nên ≤ ${SEO_TITLE_RANGE.max}).`
      : titleLength < SEO_TITLE_RANGE.min
        ? `SEO Title ngắn (${titleLength} ký tự) – nên ${SEO_TITLE_RANGE.min}–${SEO_TITLE_RANGE.max} ký tự.`
        : `SEO Title ${titleLength} ký tự – độ dài tốt.`,
  )

  const descLength = input.seoDescription.trim().length
  if (!descLength) {
    add('desc-missing', 'bad', 'Thiếu Meta Description – đang dùng tạm mô tả ngắn (excerpt).')
  } else {
    add(
      'desc-length',
      descLength >= META_DESCRIPTION_RANGE.min && descLength <= META_DESCRIPTION_RANGE.max ? 'good' : 'warn',
      descLength > META_DESCRIPTION_RANGE.max
        ? `Meta Description dài ${descLength} ký tự – có thể bị cắt (nên ≤ ${META_DESCRIPTION_RANGE.max}).`
        : descLength < META_DESCRIPTION_RANGE.min
          ? `Meta Description ngắn (${descLength} ký tự) – nên ${META_DESCRIPTION_RANGE.min}–${META_DESCRIPTION_RANGE.max}.`
          : `Meta Description ${descLength} ký tự – độ dài tốt.`,
    )
  }
  if (!input.seoKeywords.trim()) add('keywords', 'warn', 'Chưa nhập SEO Keywords (từ khóa phụ).')

  // --- Cấu trúc nội dung ---
  add('words', words >= 600 ? 'good' : words >= 300 ? 'warn' : 'bad', words >= 600 ? `Nội dung ${words} từ – đủ chiều sâu.` : `Nội dung ${words} từ – nên từ 600 từ trở lên.`)
  if (headings.some((h) => h.level === 1)) add('h1', 'warn', 'Nội dung có H1 (#) – hệ thống tự hạ thành H2 vì tiêu đề bài đã là H1 duy nhất.')
  const h2Count = headings.filter((h) => h.level === 2).length
  add('h2', h2Count >= 2 ? 'good' : 'warn', h2Count >= 2 ? `Có ${h2Count} tiêu đề H2 – cấu trúc rõ ràng, có mục lục.` : 'Nên chia bài bằng ít nhất 2 tiêu đề H2 (## ...).')
  const skipped = headings.some((h, i) => i > 0 && h.level > headings[i - 1].level + 1)
  if (skipped) add('heading-order', 'warn', 'Thứ bậc heading bị nhảy cấp (vd. H2 → H4).')

  // --- Hình ảnh ---
  const missingAlt = images.filter((img) => !img.alt).length
  if (images.length === 0) add('images', 'warn', 'Nội dung chưa có hình ảnh minh họa.')
  else add('img-alt', missingAlt ? 'bad' : 'good', missingAlt ? `${missingAlt}/${images.length} ảnh trong nội dung thiếu ALT.` : `Tất cả ${images.length} ảnh đều có ALT.`)
  if (!input.thumbnailUrl.trim()) add('thumb', 'warn', 'Chưa có ảnh đại diện (thumbnail).')
  else if (!input.thumbnailAlt.trim()) add('thumb-alt', 'bad', 'Ảnh đại diện thiếu ALT.')
  else add('thumb-alt', 'good', 'Ảnh đại diện có ALT.')

  // --- Liên kết ---
  const internalLinks = [...input.content.matchAll(/\]\((\/blog\/[^)\s]+)/g)].length
  add(
    'internal-links',
    internalLinks > 0 ? 'good' : 'warn',
    internalLinks > 0 ? `Có ${internalLinks} liên kết nội bộ tới bài khác.` : 'Chưa có liên kết nội bộ thủ công (hệ thống sẽ tự chèn theo focus keyword của bài liên quan).',
  )

  const weights = { good: 1, warn: 0.5, bad: 0 }
  const score = checks.length ? Math.round((checks.reduce((s, c) => s + weights[c.status], 0) / checks.length) * 100) : 0
  return { checks, score }
}
