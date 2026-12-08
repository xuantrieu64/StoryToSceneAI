import { findOptionName, storyGenres, visualStyles } from '../data/project-catalog'
import type { CreateProjectInput, Project as DashboardProject, ProjectSetting } from '../types/project'
import type {
  CreateProjectPayload,
  Project as ApiProject,
  ProjectContextPayload,
  UpdateProjectPayload,
} from '@/types/project'

const VISUAL_STYLE_ID = 1
const STORYTELLING_STYLE_ID = 1

function normalized(value: string | null | undefined): string {
  return value?.trim().toLocaleLowerCase('vi') ?? ''
}

function genreValue(input: Pick<CreateProjectInput, 'genreNote' | 'storyGenreId'>): string {
  return input.genreNote?.trim() || findOptionName(storyGenres, input.storyGenreId) || ''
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
    genre: genreValue(input),
    visual_style_id: VISUAL_STYLE_ID,
    storytelling_style_id: STORYTELLING_STYLE_ID,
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

function dashboardSetting(context: ApiProject['context']): ProjectSetting | null {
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
  const matchedGenre = storyGenres.find((option) => normalized(option.name) === normalized(project.genre))
  const cachedGenre = cached ? genreValue(cached) : ''
  const keepCachedGenre = cached !== undefined && normalized(cachedGenre) === normalized(project.genre)
  const matchedVisualStyle = visualStyles.find(
    (option) => normalized(option.name) === normalized(project.visual_style?.name),
  )
  const keepCachedVisualStyle = cached !== undefined && project.visual_style?.id === VISUAL_STYLE_ID
  const createdAt = project.created_at ?? cached?.createdAt ?? new Date().toISOString()

  return {
    id: String(project.id),
    name: project.title,
    type: project.project_type === 'Script' ? 'script' : 'novel',
    genreNote: keepCachedGenre ? cached.genreNote : matchedGenre ? null : project.genre,
    storyGenreId: keepCachedGenre ? cached.storyGenreId : matchedGenre?.id ?? null,
    visualStyleId: keepCachedVisualStyle ? cached.visualStyleId : matchedVisualStyle?.id ?? null,
    aspectRatio: project.aspect_ratio,
    aiLanguage: project.target_language,
    setting: dashboardSetting(project.context),
    chapterCount: cached?.chapterCount ?? 0,
    scriptCount: cached?.scriptCount ?? 0,
    createdAt,
    updatedAt: project.updated_at ?? cached?.updatedAt ?? createdAt,
  }
}
