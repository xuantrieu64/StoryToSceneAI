import { rootApi as api } from '@/lib/api'

export type StyleKind = 'visual' | 'storytelling'

export type AdminStyle = {
  id: number
  kind: StyleKind
  name: string
  image_url: string | null
  description: string | null
  prompt: string
  sort_order: number
  is_active: boolean
  projects_count: number
  created_at: string | null
  updated_at: string | null
}

export type StyleStats = {
  total: number
  active: number
  inactive: number
  projects_using: number
  next_sort_order: number
}

export type StyleFormPayload = {
  name: string
  description: string
  prompt: string
  sort_order: number
  is_active: boolean
  image?: File | null
  remove_image?: boolean
}

type RawVisualStyle = {
  id: number
  name: string
  image_url: string | null
  description: string | null
  style_prompt: string
  sort_order: number
  is_active: boolean
  projects_count?: number
  created_at: string | null
  updated_at: string | null
}

type RawStorytellingStyle = {
  id: number
  name: string
  image_url: string | null
  description: string | null
  narration_prompt: string
  sort_order: number
  is_active: boolean
  projects_count?: number
  created_at: string | null
  updated_at: string | null
}

type RawStyle = RawVisualStyle | RawStorytellingStyle

function endpointBase(kind: StyleKind): string {
  return kind === 'visual' ? '/admin/visual-styles' : '/admin/storytelling-styles'
}

function promptFieldName(kind: StyleKind): 'style_prompt' | 'narration_prompt' {
  return kind === 'visual' ? 'style_prompt' : 'narration_prompt'
}

function normalizeStyle(kind: StyleKind, raw: RawStyle): AdminStyle {
  const prompt =
    kind === 'visual'
      ? (raw as RawVisualStyle).style_prompt
      : (raw as RawStorytellingStyle).narration_prompt

  return {
    id: Number(raw.id),
    kind,
    name: raw.name,
    image_url: raw.image_url,
    description: raw.description,
    prompt: prompt ?? '',
    sort_order: Number(raw.sort_order) || 0,
    is_active: Boolean(raw.is_active),
    projects_count: Number(raw.projects_count ?? 0),
    created_at: raw.created_at ?? null,
    updated_at: raw.updated_at ?? null,
  }
}

function buildStyleFormData(kind: StyleKind, payload: StyleFormPayload, isUpdate = false): FormData {
  const formData = new FormData()
  if (isUpdate) {
    formData.append('_method', 'PUT')
  }

  formData.append('name', payload.name.trim())
  formData.append('description', payload.description.trim())
  formData.append(promptFieldName(kind), payload.prompt.trim())
  formData.append('sort_order', String(Math.max(0, Math.trunc(payload.sort_order))))
  formData.append('is_active', payload.is_active ? '1' : '0')

  if (payload.image) {
    formData.append('image', payload.image)
  } else if (isUpdate && payload.remove_image) {
    formData.append('remove_image', '1')
  }

  return formData
}

export const adminStyleKeys = {
  all: ['admin', 'styles'] as const,
  stats: (kind: StyleKind) => ['admin', 'styles', kind, 'stats'] as const,
  list: (kind: StyleKind, filters?: { q?: string; status?: string }) =>
    ['admin', 'styles', kind, 'list', filters ?? {}] as const,
}

export async function fetchAdminStyleStats(kind: StyleKind): Promise<StyleStats> {
  const { data } = await api.get<{ data: StyleStats }>(`${endpointBase(kind)}/stats`)
  return data.data
}

export async function fetchAdminStyles(
  kind: StyleKind,
  params?: { q?: string; status?: '' | 'active' | 'inactive' },
): Promise<AdminStyle[]> {
  const query: Record<string, string> = {}
  if (params?.q?.trim()) query.q = params.q.trim()
  if (params?.status) query.status = params.status

  const { data } = await api.get<{ data: RawStyle[] }>(endpointBase(kind), { params: query })
  return (data.data ?? []).map((item) => normalizeStyle(kind, item))
}

export async function createAdminStyle(kind: StyleKind, payload: StyleFormPayload): Promise<AdminStyle> {
  const formData = buildStyleFormData(kind, payload, false)
  const { data } = await api.post<{ data: RawStyle }>(endpointBase(kind), formData)
  return normalizeStyle(kind, data.data)
}

export async function updateAdminStyle(
  kind: StyleKind,
  id: number,
  payload: StyleFormPayload,
): Promise<AdminStyle> {
  const formData = buildStyleFormData(kind, payload, true)
  const { data } = await api.post<{ data: RawStyle }>(`${endpointBase(kind)}/${id}`, formData)
  return normalizeStyle(kind, data.data)
}

export async function toggleAdminStyle(kind: StyleKind, id: number, isActive?: boolean): Promise<AdminStyle> {
  const { data } = await api.patch<{ data: RawStyle }>(
    `${endpointBase(kind)}/${id}/toggle`,
    isActive === undefined ? {} : { is_active: isActive },
  )
  return normalizeStyle(kind, data.data)
}

export async function reorderAdminStyles(kind: StyleKind, orderedIds: number[]): Promise<void> {
  await api.post(`${endpointBase(kind)}/reorder`, { ordered_ids: orderedIds })
}

export async function deleteAdminStyle(kind: StyleKind, id: number): Promise<void> {
  await api.delete(`${endpointBase(kind)}/${id}`)
}
