import { AxiosError } from 'axios'
import { rootApi as api } from '@/lib/api'

/**
 * 404 "thật" từ API Laravel (JSON có message) – khác với 404 do không tới được backend
 * (vd. dev server không proxy /api), vốn phải hiển thị là lỗi kết nối chứ không phải "không tìm thấy".
 */
export function isApiNotFound(error: unknown): boolean {
  if (!(error instanceof AxiosError) || error.response?.status !== 404) return false
  const contentType = String(error.response.headers?.['content-type'] ?? '')
  const data = error.response.data as { message?: unknown } | undefined
  return contentType.includes('application/json') && typeof data?.message === 'string'
}

/* ---------------------------------- Kiểu dữ liệu ---------------------------------- */

export type BlogCategoryRef = { id: number; name: string; slug: string }
export type BlogTagRef = { id: number; name: string; slug: string }

export type BlogPostCard = {
  id: number
  title: string
  slug: string
  url: string
  excerpt: string
  thumbnail_url: string | null
  thumbnail_alt: string
  reading_minutes: number
  published_at: string
  updated_at: string
  category: BlogCategoryRef | null
  author: { name: string } | null
}

export type TocItem = { id: string; text: string; level: number }

export type BlogSeo = {
  title: string
  description: string
  keywords?: string
  canonical: string
  robots: string
  og: Record<string, string | string[] | null | undefined>
  twitter: Record<string, string | null | undefined>
  json_ld: Record<string, unknown>[]
  breadcrumbs: { name: string; url: string }[]
}

export type BlogPostDetail = BlogPostCard & {
  content_html: string
  toc: TocItem[]
  tags: BlogTagRef[]
  canonical_url: string
  related: BlogPostCard[]
  seo: BlogSeo
}

export type BlogListResponse = {
  data: BlogPostCard[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
  category: (BlogCategoryRef & { description: string | null }) | null
  tag: BlogTagRef | null
  seo: BlogSeo
}

export type BlogCategoryWithCount = BlogCategoryRef & { description: string | null; posts_count: number }

/* ---------------------------------- API công khai ---------------------------------- */

export type BlogListParams = { category?: string; tag?: string; q?: string; page?: number; per_page?: number }

export async function fetchBlogPosts(params: BlogListParams = {}): Promise<BlogListResponse> {
  const { data } = await api.get<BlogListResponse>('/blog/posts', { params })
  return data
}

export async function fetchBlogPost(slug: string): Promise<BlogPostDetail> {
  const { data } = await api.get<{ data: BlogPostDetail }>(`/blog/posts/${encodeURIComponent(slug)}`)
  return data.data
}

export async function fetchBlogCategories(): Promise<BlogCategoryWithCount[]> {
  const { data } = await api.get<{ data: BlogCategoryWithCount[] }>('/blog/categories')
  return data.data
}

export const blogKeys = {
  all: ['blog'] as const,
  list: (params: BlogListParams) => ['blog', 'list', params] as const,
  post: (slug: string) => ['blog', 'post', slug] as const,
  categories: ['blog', 'categories'] as const,
}
