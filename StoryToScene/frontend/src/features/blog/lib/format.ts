import { getT } from '@/i18n'

/** "2025-05-05T…" → "05 Tháng 5, 2025" / "May 5, 2025" (theo giờ Việt Nam, giống thiết kế khối Blog). */
export function formatBlogDate(iso: string | null | undefined): string {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return ''
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', day: '2-digit', month: 'numeric', year: 'numeric' }).formatToParts(date)
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? ''
  return getT().blog.date(get('day'), Number(get('month')), get('year'))
}

/** Nhãn trên ảnh thẻ: "Đạo diễn & Visual • 8 phút đọc". */
export function cardLabel(categoryName: string | undefined | null, readingMinutes: number): string {
  return [categoryName, getT().blog.readingMinutes(readingMinutes)].filter(Boolean).join(' • ')
}

/** Đường dẫn danh sách có bộ lọc (giữ đúng tham số server dùng cho canonical). */
export function blogListPath(params: { category?: string | null; tag?: string | null; page?: number } = {}): string {
  const search = new URLSearchParams()
  if (params.category) search.set('danh-muc', params.category)
  if (params.tag) search.set('the', params.tag)
  if (params.page && params.page > 1) search.set('trang', String(params.page))
  const query = search.toString()
  return query ? `/blog?${query}` : '/blog'
}
