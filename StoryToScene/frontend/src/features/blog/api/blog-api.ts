import { AxiosError } from 'axios'
import { rootApi } from '@/lib/api'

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

/**
 * Giới hạn thời gian cho request Blog công khai: không để skeleton loading treo vô thời hạn
 * khi máy chủ không phản hồi (rootApi dùng chung với khu quản trị/upload nên không đặt timeout chung).
 */
const PUBLIC_REQUEST_TIMEOUT = 15_000

/**
 * Chính sách thử lại cho query Blog: lỗi 4xx (404, 422, 429…) là kết quả xác định → không thử lại;
 * lỗi mạng / timeout / 5xx chỉ thử lại 1 lần để người dùng sớm thấy trạng thái lỗi và nút "Thử lại".
 */
export function shouldRetryBlogQuery(failureCount: number, error: unknown): boolean {
  if (error instanceof AxiosError) {
    const status = error.response?.status
    if (status !== undefined && status >= 400 && status < 500) return false
  }
  return failureCount < 1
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

export async function fetchBlogPosts(params: BlogListParams = {}, signal?: AbortSignal): Promise<BlogListResponse> {
  const { data } = await rootApi.get<BlogListResponse>('/blog/posts', { params, signal, timeout: PUBLIC_REQUEST_TIMEOUT })
  return data
}

export async function fetchBlogPost(slug: string, signal?: AbortSignal): Promise<BlogPostDetail> {
  const { data } = await rootApi.get<{ data: BlogPostDetail }>(`/blog/posts/${encodeURIComponent(slug)}`, { signal, timeout: PUBLIC_REQUEST_TIMEOUT })
  return data.data
}

export async function fetchBlogCategories(): Promise<BlogCategoryWithCount[]> {
  const { data } = await rootApi.get<{ data: BlogCategoryWithCount[] }>('/blog/categories', { timeout: PUBLIC_REQUEST_TIMEOUT })
  return data.data
}

export const blogKeys = {
  all: ['blog'] as const,
  list: (params: BlogListParams) => ['blog', 'list', params] as const,
  post: (slug: string) => ['blog', 'post', slug] as const,
  categories: ['blog', 'categories'] as const,
}
