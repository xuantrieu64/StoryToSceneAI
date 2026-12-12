import { getT, intlLocale } from '@/i18n'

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
  const m = getT().admin.seo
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
    add('keyword', 'bad', m.noKeyword)
  } else {
    add('kw-title', countOccurrences(effectiveTitle, keyword) ? 'good' : 'bad', countOccurrences(effectiveTitle, keyword) ? m.kwInTitle : m.kwNotInTitle)
    add(
      'kw-desc',
      countOccurrences(effectiveDescription, keyword) ? 'good' : 'warn',
      countOccurrences(effectiveDescription, keyword) ? m.kwInDesc : m.kwNotInDesc,
    )
    const kwSlug = slugify(keyword)
    add('kw-slug', kwSlug && input.slug.includes(kwSlug) ? 'good' : 'warn', kwSlug && input.slug.includes(kwSlug) ? m.kwInSlug : m.kwNotInSlug)
    add(
      'kw-intro',
      firstParagraph && countOccurrences(firstParagraph, keyword) ? 'good' : 'warn',
      firstParagraph && countOccurrences(firstParagraph, keyword) ? m.kwInIntro : m.kwNotInIntro,
    )
    const inHeading = headings.some((h) => h.level >= 2 && countOccurrences(h.text, keyword))
    add('kw-heading', inHeading ? 'good' : 'warn', inHeading ? m.kwInHeading : m.kwNotInHeading)
    if (words > 0) {
      const keywordWords = countWords(keyword)
      const density = (countOccurrences(text, keyword) * keywordWords * 100) / words
      const label = m.density(density.toLocaleString(intlLocale(), { minimumFractionDigits: 1, maximumFractionDigits: 1 }))
      add('kw-density', density >= 0.5 && density <= 2.5 ? 'good' : density > 2.5 ? 'warn' : 'warn', density > 2.5 ? m.densityHigh(label) : density < 0.5 ? m.densityLow(label) : m.densityOk(label))
    }
  }

  // --- Title & description ---
  const titleLength = effectiveTitle.length
  add(
    'title-length',
    titleLength >= SEO_TITLE_RANGE.min && titleLength <= SEO_TITLE_RANGE.max ? 'good' : titleLength === 0 ? 'bad' : 'warn',
    titleLength > SEO_TITLE_RANGE.max
      ? m.titleLong(titleLength, SEO_TITLE_RANGE.max)
      : titleLength < SEO_TITLE_RANGE.min
        ? m.titleShort(titleLength, SEO_TITLE_RANGE.min, SEO_TITLE_RANGE.max)
        : m.titleOk(titleLength),
  )

  const descLength = input.seoDescription.trim().length
  if (!descLength) {
    add('desc-missing', 'bad', m.descMissing)
  } else {
    add(
      'desc-length',
      descLength >= META_DESCRIPTION_RANGE.min && descLength <= META_DESCRIPTION_RANGE.max ? 'good' : 'warn',
      descLength > META_DESCRIPTION_RANGE.max
        ? m.descLong(descLength, META_DESCRIPTION_RANGE.max)
        : descLength < META_DESCRIPTION_RANGE.min
          ? m.descShort(descLength, META_DESCRIPTION_RANGE.min, META_DESCRIPTION_RANGE.max)
          : m.descOk(descLength),
    )
  }
  if (!input.seoKeywords.trim()) add('keywords', 'warn', m.noKeywords)

  // --- Cấu trúc nội dung ---
  add('words', words >= 600 ? 'good' : words >= 300 ? 'warn' : 'bad', words >= 600 ? m.wordsOk(words) : m.wordsLow(words))
  if (headings.some((h) => h.level === 1)) add('h1', 'warn', m.hasH1)
  const h2Count = headings.filter((h) => h.level === 2).length
  add('h2', h2Count >= 2 ? 'good' : 'warn', h2Count >= 2 ? m.h2Ok(h2Count) : m.h2Low)
  const skipped = headings.some((h, i) => i > 0 && h.level > headings[i - 1].level + 1)
  if (skipped) add('heading-order', 'warn', m.headingSkip)

  // --- Hình ảnh ---
  const missingAlt = images.filter((img) => !img.alt).length
  if (images.length === 0) add('images', 'warn', m.noImages)
  else add('img-alt', missingAlt ? 'bad' : 'good', missingAlt ? m.imagesMissingAlt(missingAlt, images.length) : m.imagesAltOk(images.length))
  if (!input.thumbnailUrl.trim()) add('thumb', 'warn', m.noThumb)
  else if (!input.thumbnailAlt.trim()) add('thumb-alt', 'bad', m.thumbNoAlt)
  else add('thumb-alt', 'good', m.thumbAltOk)

  // --- Liên kết ---
  const internalLinks = [...input.content.matchAll(/\]\((\/blog\/[^)\s]+)/g)].length
  add(
    'internal-links',
    internalLinks > 0 ? 'good' : 'warn',
    internalLinks > 0 ? m.internalLinks(internalLinks) : m.noInternalLinks,
  )

  const weights = { good: 1, warn: 0.5, bad: 0 }
  const score = checks.length ? Math.round((checks.reduce((s, c) => s + weights[c.status], 0) / checks.length) * 100) : 0
  return { checks, score }
}
