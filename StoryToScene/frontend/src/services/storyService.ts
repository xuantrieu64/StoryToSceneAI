import { api } from '@/lib/api'
import type { ParsedChapter } from '@/features/story/lib/chapter-parser'
import type { StoryChapter } from '@/features/story/lib/story-storage'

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
