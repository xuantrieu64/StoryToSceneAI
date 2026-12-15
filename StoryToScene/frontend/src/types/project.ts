import type { AiChatQuota } from '@/types/auth'

export type ProjectType = 'Novel' | 'Script'
export type AspectRatio = '16:9' | '9:16'
export type ProjectLanguage = 'vi' | 'en'

export type ProjectCatalogItem = {
  id: number
  name: string
  image_url: string | null
  description: string | null
}

export type ProjectContext = {
  id?: number
  era: string | null
  people: string | null
  place: string | null
  costume: string | null
  architecture: string | null
  signage_text: string | null
  life_details: string | null
  negative_prompt: string | null
  source?: string
}

export type Project = {
  id: number
  project_type: ProjectType
  title: string
  genre: string
  visual_style?: VisualStyle | null
  storytelling_style?: StorytellingStyle | null
  target_language: ProjectLanguage
  aspect_ratio: AspectRatio
  summary: string | null
  word_count?: number
  chapter_count?: number
  script_count?: number
  character_count?: number
  storyboard_count?: number
  status: string
  context?: ProjectContext | null
  created_at: string | null
  updated_at: string | null
  deleted_at?: string | null
}

export type ProjectQuota = {
  plan_code: string
  plan_name: string
  max_active_projects: number | null
  used_active_projects: number
  remaining_active_projects: number | null
}

export type ProjectListMeta = {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export type ProjectListResponse = {
  projects: Project[]
  meta: ProjectListMeta
  quota: ProjectQuota | null
}

export type ProjectResponse = {
  project: Project
}

export interface ProjectDetailResponse {
  project: Project
  message: string
}

export type DeleteProjectResponse = {
  message: string
  quota?: ProjectQuota | null
}

export type ProjectContextPayload = {
  era: string
  people: string
  place: string
  costume: string
  architecture: string
  signage_text: string
  life_details: string
  negative_prompt: string
}

export type CreateProjectPayload = {
  project_type: ProjectType
  title: string
  genre: string
  visual_style_id: number
  storytelling_style_id: number
  target_language: ProjectLanguage
  aspect_ratio: AspectRatio
  summary?: string | null
  context?: ProjectContextPayload
}

export type UpdateProjectPayload = Partial<CreateProjectPayload>

export type ProjectListEnvelope = {
  data: Project[]
  meta: ProjectListMeta
  quota?: ProjectQuota | null
}

export type ProjectEnvelope = {
  message?: string
  data: Project
  quota?: ProjectQuota | null
}

export type SuggestContextResponse = {
  message?: string
  data: ProjectContext
  quota?: AiChatQuota | null
}

// Visual Style
export interface VisualStyle {
  id: number
  name: string
  image_url: string | null
  description: string | null
  style_prompt: string
  sort_order: number
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export type CreateVisualStylePayload = {
  name: string
  description?: string
  image: File
}

export interface VisualStyleResponse {
  visual_styles?: VisualStyle[]
  visual_style?: VisualStyle[]
  message?: string
}

// Story telling style
export interface StorytellingStyle {
  id: number
  name: string
  image_url: string | null
  description: string | null
  narration_prompt: string
  sort_order: number
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export type CreateStorytellingStylePayload = {
  name: string
  description?: string
  narration_prompt: string
  image: File
}

export interface StorytellingStyleResponse {
  storytelling_styles: StorytellingStyle[]
  message?: string
}