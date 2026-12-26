import { api } from '@/lib/api'
import type { AiChatQuota } from '@/types/auth'
import type { ParsedChapter } from '@/features/story/lib/chapter-parser'
import type { StoryChapter } from '@/features/story/lib/story-storage'

export type StoryEventCinematicMeta = {
  arc_phase?: 'opening_hook' | 'context_setup' | 'climax_turn' | 'lingering_echo' | string | null
  emotion?: string | null
  visual_action?: string | null
  inner_voice_hook?: string | null
  suggested_shot_size?: string | null
  suggested_camera_movement?: string | null
  sound_ambience?: string | null
  key_objects?: string[]
}

export type StoryEvent = {
  id: string
  chapter_id: string
  event_order: number
  description: string
  location_setting: string | null
  characters: string[]
  hook_level: 'low' | 'medium' | 'high' | string | null
  hook_note: string | null
  pacing: 'slow' | 'medium' | 'fast' | string | null
  estimated_seconds: number | null
  tags: string[]
  cinematic_meta?: StoryEventCinematicMeta | null
}

export type StoryDetailResponse = {
  data: {
    source: string
    source_type: string
    file_name: string | null
    source_word_count: number
    source_saved_at: string | null
    imported_at: string | null
    chapters: StoryChapter[]
  }
}

export type ChapterEventsResponse = {
  data: {
    chapter: StoryChapter
    events: StoryEvent[]
  }
}

export const storyService = {
  async getStory(projectId: string | number) {
    const { data } = await api.get<StoryDetailResponse>(`/projects/${encodeURIComponent(String(projectId))}/story`)
    return data.data
  },

  async saveSource(projectId: string | number, payload: { source: string; source_type?: 'text' | 'txt' | 'docx'; file_name?: string | null }) {
    const { data } = await api.put<{
      message: string
      data: { source: string; source_type: string; file_name: string | null; word_count: number; source_saved_at: string | null }
    }>(`/projects/${encodeURIComponent(String(projectId))}/story/source`, payload)
    return data.data
  },

  async generateFromIdea(projectId: string | number, payload: { idea: string; target_seconds?: number }) {
    const { data } = await api.post<{
      message: string
      data: {
        generated_text: string
        chapter_title: string
        context_saved: boolean
        quota: AiChatQuota
      }
    }>(`/projects/${encodeURIComponent(String(projectId))}/story/generate-from-idea`, payload)
    return data.data
  },

  async importChapters(
    projectId: string | number,
    payload: { source?: string; chapters: Array<Pick<ParsedChapter, 'index' | 'title' | 'content'> & { volume?: string }> },
  ) {
    const { data } = await api.post<{
      message: string
      data: { imported_at: string | null; chapters: StoryChapter[] }
    }>(`/projects/${encodeURIComponent(String(projectId))}/story/import`, payload)
    return data.data
  },

  async updateChapter(
    projectId: string | number,
    chapterId: string | number,
    payload: { index?: number; volume?: string; title?: string; content?: string },
  ) {
    const { data } = await api.patch<{ message: string; data: StoryChapter }>(
      `/projects/${encodeURIComponent(String(projectId))}/chapters/${encodeURIComponent(String(chapterId))}`,
      payload,
    )
    return data.data
  },

  async deleteChapter(projectId: string | number, chapterId: string | number) {
    await api.delete(`/projects/${encodeURIComponent(String(projectId))}/chapters/${encodeURIComponent(String(chapterId))}`)
  },

  async bulkDeleteChapters(projectId: string | number, chapterIds: Array<string | number>) {
    const numericIds = chapterIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0)
    const { data } = await api.post<{ message: string; deleted_count: number }>(
      `/projects/${encodeURIComponent(String(projectId))}/chapters/bulk-delete`,
      { chapter_ids: numericIds },
    )
    return data
  },

  async analyzeEvents(projectId: string | number, chapterIds?: Array<string | number>) {
    const numericIds = (chapterIds ?? [])
      .map((id) => Number(id))
      .filter((id) => Number.isInteger(id) && id > 0)

    const { data } = await api.post<{
      message: string
      data: { chapters: StoryChapter[] }
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/story/analyze`,
      numericIds.length > 0 ? { chapter_ids: numericIds } : {},
    )
    return data.data.chapters
  },

  async getChapterEvents(projectId: string | number, chapterId: string | number) {
    const { data } = await api.get<ChapterEventsResponse>(
      `/projects/${encodeURIComponent(String(projectId))}/chapters/${encodeURIComponent(String(chapterId))}/events`,
    )
    return data.data
  },
}
