import { rootApi as api, setAuthToken } from '@/lib/api'
import type { TocItem } from '@/features/blog/api/blog-api'

/* --------------------------------- Xác thực --------------------------------- */

export type AuthUser = { id: number; name: string; email: string; role: string; is_admin: boolean }

export type AdminLoginResult =
  | { requires2fa: false; user: AuthUser }
  | { requires2fa: true; challengeToken: string }

export async function login(email: string, password: string): Promise<AdminLoginResult> {
  const { data, status } = await api.post<{
    requires_2fa?: boolean
    challenge_token?: string
    token?: string
    user?: AuthUser
  }>('/auth/login', { email, password })

  if (status === 202 || (data.requires_2fa && data.challenge_token)) {
    return {
      requires2fa: true,
      challengeToken: String(data.challenge_token ?? ''),
    }
  }

  if (data.token) {
    setAuthToken(data.token)
  }
  return { requires2fa: false, user: data.user! }
}

export async function verifyAdminTwoFactor(
  challengeToken: string,
  payload: { otp?: string; recovery_code?: string },
): Promise<AuthUser> {
  const { data } = await api.post<{ token: string; user: AuthUser }>('/auth/2fa/verify', payload, {
    headers: { Authorization: `Bearer ${challengeToken}` },
  })
  setAuthToken(data.token)
  return data.user
}

export async function fetchMe(): Promise<AuthUser> {
  const { data } = await api.get<{ user: AuthUser }>('/auth/me')
  return data.user
}

export async function logout(): Promise<void> {
  try {
    await api.post('/auth/logout')
  } finally {
    setAuthToken(null)
  }
}

export async function sendAdminHeartbeat(): Promise<void> {
  await api.post('/auth/heartbeat')
}

/* -------------------------------- Bài viết -------------------------------- */

export type PostStatus = 'draft' | 'published'

export type AdminPost = {
  id: number
  title: string
  slug: string
  excerpt: string
  content?: string
  thumbnail_url: string | null
  thumbnail_alt: string | null
  category_id: number | null
  category: { id: number; name: string; slug: string } | null
  tags: { id: number; name: string; slug: string }[]
  author: { id: number; name: string } | null
  status: PostStatus
  is_live: boolean
  published_at: string | null
  created_at: string
  updated_at: string
  reading_minutes: number
  seo_title: string | null
  seo_description: string | null
  seo_keywords: string | null
  focus_keyword: string | null
  og_image_url: string | null
  canonical_url: string | null
}

export type PostInput = {
  title: string
  slug: string
  excerpt: string
  content: string
  thumbnail_url: string
  thumbnail_alt: string
  category_id: number | null
  tags: string[]
  status: PostStatus
  published_at: string | null
  seo_title: string
  seo_description: string
  seo_keywords: string
  focus_keyword: string
  og_image_url: string
  canonical_url: string
}

export type Paginated<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } }

export async function fetchAdminPosts(params: { q?: string; status?: string; page?: number }): Promise<Paginated<AdminPost>> {
  const { data } = await api.get<Paginated<AdminPost>>('/admin/blog/posts', { params })
  return data
}

export async function fetchAdminPost(id: number): Promise<AdminPost> {
  const { data } = await api.get<{ data: AdminPost }>(`/admin/blog/posts/${id}`)
  return data.data
}

export async function savePost(input: PostInput, id?: number): Promise<AdminPost> {
  const { data } = id
    ? await api.put<{ data: AdminPost }>(`/admin/blog/posts/${id}`, input)
    : await api.post<{ data: AdminPost }>('/admin/blog/posts', input)
  return data.data
}

export async function deletePost(id: number): Promise<void> {
  await api.delete(`/admin/blog/posts/${id}`)
}

export type PreviewResult = { html: string; toc: TocItem[]; images: { src: string; alt: string }[]; reading_minutes: number }

export async function previewContent(content: string, postId?: number): Promise<PreviewResult> {
  const { data } = await api.post<{ data: PreviewResult }>('/admin/blog/posts/preview', { content, post_id: postId })
  return data.data
}

/* ---------------------------- Danh mục & Thẻ ---------------------------- */

export type AdminCategory = { id: number; name: string; slug: string; description: string | null; posts_count: number }
export type AdminTag = { id: number; name: string; slug: string; posts_count: number }

export async function fetchAdminCategories(): Promise<AdminCategory[]> {
  const { data } = await api.get<{ data: AdminCategory[] }>('/admin/blog/categories')
  return data.data
}

export async function saveCategory(input: { name: string; slug?: string; description?: string }, id?: number) {
  return id ? api.put(`/admin/blog/categories/${id}`, input) : api.post('/admin/blog/categories', input)
}

export async function deleteCategory(id: number) {
  return api.delete(`/admin/blog/categories/${id}`)
}

export async function fetchAdminTags(): Promise<AdminTag[]> {
  const { data } = await api.get<{ data: AdminTag[] }>('/admin/blog/tags')
  return data.data
}

export async function saveTag(input: { name: string; slug?: string }, id?: number) {
  return id ? api.put(`/admin/blog/tags/${id}`, input) : api.post('/admin/blog/tags', input)
}

export async function deleteTag(id: number) {
  return api.delete(`/admin/blog/tags/${id}`)
}

/* -------------------------------- Upload ảnh -------------------------------- */

export type UploadedImage = { url: string; width: number; height: number; size: number }

export async function uploadImage(file: File): Promise<UploadedImage> {
  const form = new FormData()
  form.append('image', file)
  const { data } = await api.post<{ data: UploadedImage }>('/admin/blog/uploads', form)
  return data.data
}

export const adminKeys = {
  me: ['admin', 'me'] as const,
  posts: (params: object) => ['admin', 'posts', params] as const,
  post: (id: number) => ['admin', 'post', id] as const,
  categories: ['admin', 'categories'] as const,
  tags: ['admin', 'tags'] as const,
}
