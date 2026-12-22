import { getT } from '@/i18n'
import type { CreateProjectInput, Project as DashboardProject, ProjectSetting } from '../types/project'
import type {
  CreateProjectPayload,
  Project as ApiProject,
  ProjectContextPayload,
  UpdateProjectPayload,
} from '@/types/project'

function requiredStyleId(id: number | null, label: string): number {
  if (id === null || !Number.isInteger(id) || id <= 0) {
    throw new Error(getT().dashboard.form.styleRequired(label))
  }

  return id
}

function contextPayload(setting: ProjectSetting | null, includeEmpty: boolean): ProjectContextPayload | undefined {
  const payload: ProjectContextPayload = {
    era: setting?.era?.trim() ?? '',
    people: setting?.people?.trim() ?? '',
    place: setting?.location?.trim() ?? '',
    costume: setting?.costume?.trim() ?? '',
    architecture: setting?.architecture?.trim() ?? '',
    signage_text: setting?.signage?.trim() ?? '',
    life_details: setting?.dailyLife?.trim() ?? '',
    negative_prompt: setting?.forbidden?.trim() ?? '',
  }

  return includeEmpty || Object.values(payload).some(Boolean) ? payload : undefined
}

export function toCreateProjectPayload(input: CreateProjectInput): CreateProjectPayload {
  return {
    project_type: input.type === 'novel' ? 'Novel' : 'Script',
    title: input.name.trim(),
    genre: input.genre.trim(),
    summary: input.summary.trim() || null,
    visual_style_id: requiredStyleId(input.visualStyleId, getT().dashboard.form.visualStyleLabel),
    storytelling_style_id: requiredStyleId(input.storytellingStyleId, getT().dashboard.form.storytellingStyleLabel),
    target_language: input.aiLanguage,
    aspect_ratio: input.aspectRatio,
    context: contextPayload(input.setting, false),
  }
}

export function toUpdateProjectPayload(input: CreateProjectInput): UpdateProjectPayload {
  return {
    ...toCreateProjectPayload(input),
    context: contextPayload(input.setting, true),
  }
}

export function toDashboardSetting(context: ApiProject['context']): ProjectSetting | null {
  if (!context) return null

  const setting: ProjectSetting = {
    era: context.era ?? undefined,
    people: context.people ?? undefined,
    location: context.place ?? undefined,
    costume: context.costume ?? undefined,
    architecture: context.architecture ?? undefined,
    signage: context.signage_text ?? undefined,
    dailyLife: context.life_details ?? undefined,
    forbidden: context.negative_prompt ?? undefined,
  }

  for (const [key, value] of Object.entries(setting)) {
    if (typeof value !== 'string' || value.trim() === '') {
      delete setting[key as keyof ProjectSetting]
    } else {
      setting[key as keyof ProjectSetting] = value.trim()
    }
  }

  return Object.keys(setting).length > 0 ? setting : null
}

export function toDashboardProject(
  project: ApiProject,
  cached?: DashboardProject,
): DashboardProject {
  const createdAt = project.created_at ?? cached?.createdAt ?? new Date().toISOString()

  return {
    id: String(project.id),
    name: project.title,
    type: project.project_type === 'Script' ? 'script' : 'novel',
    genre: project.genre,
    summary: project.summary ?? cached?.summary ?? '',
    visualStyleId: project.visual_style?.id ?? cached?.visualStyleId ?? null,
    storytellingStyleId: project.storytelling_style?.id ?? cached?.storytellingStyleId ?? null,
    visualStyle: project.visual_style ?? cached?.visualStyle ?? null,
    storytellingStyle: project.storytelling_style ?? cached?.storytellingStyle ?? null,
    aspectRatio: project.aspect_ratio,
    aiLanguage: project.target_language,
    setting: toDashboardSetting(project.context),
    chapterCount: project.chapter_count ?? cached?.chapterCount ?? 0,
    scriptCount: project.script_count ?? cached?.scriptCount ?? 0,
    characterCount: project.character_count ?? cached?.characterCount ?? 0,
    storyboardCount: project.storyboard_count ?? cached?.storyboardCount ?? 0,
    scriptAssistantStarted: project.script_assistant_started ?? cached?.scriptAssistantStarted ?? false,
    totalShotsCount: project.total_shots_count ?? cached?.totalShotsCount ?? 0,
    framesReadyCount: project.frames_ready_count ?? cached?.framesReadyCount ?? 0,
    voiceLinesCount: project.voice_lines_count ?? cached?.voiceLinesCount ?? 0,
    voicesReadyCount: project.voices_ready_count ?? cached?.voicesReadyCount ?? 0,
    videosReadyCount: project.videos_ready_count ?? cached?.videosReadyCount ?? 0,
    finalExportsCount: project.final_exports_count ?? cached?.finalExportsCount ?? 0,
    createdAt,
    updatedAt: project.updated_at ?? cached?.updatedAt ?? createdAt,
  }
}
