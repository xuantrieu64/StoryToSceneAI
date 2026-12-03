export type ProjectType = 'novel' | 'script'
export type AspectRatio = '16:9' | '9:16'
export type ProjectLanguage = 'vi' | 'en'
export type ProjectStatus = 'draft' | 'in_progress' | 'completed' | string

// ── Response

//Phong cach hinh anh
export type ProjectVisualStyle = {
    id: number
    name: string
    sample_image_url: string | null
    description: string | null
}

//The loai ke chuyen
export type ProjectStorytellingStyle = {
    id: number
    name: string
    sample_image_url: string | null
    description: string | null
}

//Context response
export type ProjectContext = {
    area: string | null
    people: string | null
    place: string | null
    costume: string | null
    architecture: string | null
    signage_text: string | null
    life_details: string | null
    negative_prompt: string | null
}

//Table Project
export type Project = {
    id: number
    project_type: ProjectType
    title: string
    genre: string
    visual_style_id: number
    storytelling_style_id: number
    target_language: ProjectLanguage
    aspect_ratio: AspectRatio
    original_story_text: string | null
    summary: string | null
    word_count: number
    status: ProjectStatus
    visual_style?: ProjectVisualStyle
    storytelling_style?: ProjectStorytellingStyle
    context?: ProjectContext | null
    created_at: string | null
    updated_at: string | null
}

export type ProjectQuota = {
    plan_code: string
    plan_name: string
    max_active_projects: number | null
    used_active_projects: number
    remaining_active_projects: number | null
}

export type ProjectListResponse = {
    projects: Project[]
    quota: ProjectQuota
}

export type ProjectResponse = {
    project: Project
}

export type DeleteProjectResponse = {
  message: string
}


// ── Payload GỬI ĐI — dùng tên input backend ──────────────────
/** Context GỬI ĐI — khác tên với ProjectContext nhận về! */
export type ProjectSettingPayload = {
  era?: string | null
  location?: string | null        // → DB place
  people?: string | null
  costume?: string | null
  architecture?: string | null
  signage?: string | null         // → DB signage_text
  dailyLife?: string | null       // → DB life_details
  forbidden?: string | null       // → DB negative_prompt
}

export type CreateProjectPayload = {
  title: string
  project_type: ProjectType
  aspect_ratio: AspectRatio
  target_language?: ProjectLanguage
  genre?: string | null
  visual_style_id?: string | number | null
  storytelling_style_id?: string | number | null
  setting?: ProjectSettingPayload
}

export type UpdateProjectPayload = Partial<CreateProjectPayload> & {
  original_story_text?: string | null
  summary?: string | null
  word_count?: number
  status?: ProjectStatus
}