/*
 * Local cache for project display metadata used by existing project detail
 * pages. The authenticated API is the source of truth for project CRUD.
 */
import { settingFields } from '../data/project-setting-fields'
import type {
  AiLanguage,
  AspectRatio,
  CreateProjectInput,
  Project,
  ProjectSetting,
  ProjectType,
} from '../types/project'
import type { ProjectCatalogItem } from '@/types/project'
import { getActiveCacheOwnerId } from '@/lib/clear-user-caches'

const storageKey = () => `storytoscene.projects.v1.${getActiveCacheOwnerId()}`

export function createProject(input: CreateProjectInput): Project {
  const now = new Date().toISOString()
  return { ...input, id: crypto.randomUUID(), chapterCount: 0, scriptCount: 0, createdAt: now, updatedAt: now }
}

/**
 * Áp dữ liệu form vào dự án có sẵn. Giữ nguyên `id`, `createdAt`,
 * số chương / kịch bản; chỉ cập nhật `updatedAt`.
 */
export function updateProject(project: Project, input: CreateProjectInput): Project {
  return {
    ...project,
    ...input,
    id: project.id,
    createdAt: project.createdAt,
    chapterCount: project.chapterCount,
    scriptCount: project.scriptCount,
    updatedAt: new Date().toISOString(),
  }
}

/** Lấy phần dữ liệu form từ dự án đã lưu (để điền sẵn khi chỉnh sửa). */
export function toProjectInput(project: Project): CreateProjectInput {
  const {
    name,
    type,
    genre,
    summary,
    visualStyleId,
    storytellingStyleId,
    aspectRatio,
    aiLanguage,
    setting,
  } = project
  return {
    name,
    type,
    genre,
    summary,
    visualStyleId,
    storytellingStyleId,
    aspectRatio,
    aiLanguage,
    setting,
  }
}

export function loadProjects(): Project[] {
  try {
    const raw = window.localStorage.getItem(storageKey())
    if (!raw) return []
    const parsed: unknown = JSON.parse(raw)
    if (!Array.isArray(parsed)) return []
    return parsed.map(normalizeProject).filter((project): project is Project => project !== null)
  } catch {
    return []
  }
}

/** Tìm một dự án đã lưu theo ID (dùng cho các màn hình mở theo URL). */
export function findProject(projectId: string | undefined): Project | null {
  if (!projectId) return null
  return loadProjects().find((project) => project.id === projectId) ?? null
}

/** Cập nhật một vài trường của dự án đã lưu (vd. số chương sau khi nhập truyện). */
export function patchProject(projectId: string, patch: Partial<Pick<Project, 'chapterCount' | 'scriptCount'>>) {
  const projects = loadProjects()
  saveProjects(projects.map((project) => (project.id === projectId ? { ...project, ...patch, updatedAt: new Date().toISOString() } : project)))
}

export function saveProjects(projects: Project[]) {
  try {
    window.localStorage.removeItem('storytoscene.projects.v1')
    window.localStorage.setItem(storageKey(), JSON.stringify(projects))
  } catch {
    /* localStorage bị chặn hoặc đầy: vẫn chạy được, chỉ không giữ lại khi tải lại trang */
  }
}

/* ---------------- Kiểm tra dữ liệu đọc từ localStorage (có thể bị sửa tay / cũ) ---------------- */

const isString = (value: unknown): value is string => typeof value === 'string'
const isStyleSummary = (value: unknown): value is ProjectCatalogItem => {
  if (!value || typeof value !== 'object') return false
  const style = value as Record<string, unknown>
  return typeof style.id === 'number'
    && typeof style.name === 'string'
    && (typeof style.image_url === 'string' || style.image_url === null)
    && (typeof style.description === 'string' || style.description === null)
}
const oneOf = <T extends string>(value: unknown, options: readonly T[], fallback: T): T =>
  options.includes(value as T) ? (value as T) : fallback
const numberOrNull = (value: unknown): number | null =>
  typeof value === 'number' && Number.isInteger(value) && value > 0 ? value : null
const count = (value: unknown) => (typeof value === 'number' && value >= 0 ? Math.floor(value) : 0)

function normalizeSetting(value: unknown): ProjectSetting | null {
  if (!value || typeof value !== 'object') return null
  const source = value as Record<string, unknown>
  const setting: ProjectSetting = {}
  for (const { key } of settingFields) {
    const field = source[key]
    if (isString(field) && field.trim()) setting[key] = field.trim()
  }
  return Object.keys(setting).length > 0 ? setting : null
}

function normalizeProject(value: unknown): Project | null {
  if (!value || typeof value !== 'object') return null
  const item = value as Record<string, unknown>
  if (!isString(item.id) || !isString(item.name) || !item.name.trim()) return null

  const createdAt = isString(item.createdAt) && !Number.isNaN(Date.parse(item.createdAt)) ? item.createdAt : new Date().toISOString()

  return {
    id: item.id,
    name: item.name.trim(),
    type: oneOf<ProjectType>(item.type, ['novel', 'script'], 'novel'),
    genre: isString(item.genre) ? item.genre.trim() : '',
    summary: isString(item.summary) ? item.summary : '',
    visualStyleId: numberOrNull(item.visualStyleId),
    storytellingStyleId: numberOrNull(item.storytellingStyleId),
    visualStyle: isStyleSummary(item.visualStyle) ? item.visualStyle : null,
    storytellingStyle: isStyleSummary(item.storytellingStyle) ? item.storytellingStyle : null,
    aspectRatio: oneOf<AspectRatio>(item.aspectRatio, ['16:9', '9:16'], '16:9'),
    aiLanguage: oneOf<AiLanguage>(item.aiLanguage, ['vi', 'en'], 'vi'),
    setting: normalizeSetting(item.setting),
    chapterCount: count(item.chapterCount),
    scriptCount: count(item.scriptCount),
    createdAt,
    updatedAt: isString(item.updatedAt) ? item.updatedAt : createdAt,
  }
}
