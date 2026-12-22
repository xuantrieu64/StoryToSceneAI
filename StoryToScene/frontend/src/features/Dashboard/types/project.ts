/*
 * Cấu trúc dữ liệu dự án (phía frontend).
 */

import type { ProjectCatalogItem } from '@/types/project'

export type ProjectType = 'novel' | 'script'
export type AspectRatio = '16:9' | '9:16'
export type AiLanguage = 'vi' | 'en'

/** 8 trường bối cảnh. Trường để trống thì không lưu. */
export type ProjectSetting = {
  era?: string
  location?: string
  people?: string
  costume?: string
  architecture?: string
  signage?: string
  dailyLife?: string
  forbidden?: string
}

export type ProjectSettingKey = keyof ProjectSetting

/** Dữ liệu thu thập từ form "Dự án mới" (payload dự kiến cho POST /api/projects). */
export type CreateProjectInput = {
  name: string
  type: ProjectType
  genre: string
  visualStyleId: number | null
  storytellingStyleId: number | null
  aspectRatio: AspectRatio
  aiLanguage: AiLanguage
  summary: string
  /** null = AI tự theo truyện. */
  setting: ProjectSetting | null
}

export type Project = CreateProjectInput & {
  id: string
  visualStyle?: ProjectCatalogItem | null
  storytellingStyle?: ProjectCatalogItem | null
  chapterCount: number
  scriptCount: number
  characterCount?: number
  storyboardCount?: number
  scriptAssistantStarted?: boolean
  totalShotsCount?: number
  framesReadyCount?: number
  voiceLinesCount?: number
  voicesReadyCount?: number
  videosReadyCount?: number
  finalExportsCount?: number
  createdAt: string
  updatedAt: string
}

export const PROJECT_NAME_MAX_LENGTH = 120
