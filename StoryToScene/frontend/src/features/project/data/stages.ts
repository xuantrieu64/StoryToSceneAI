/*
 * 8 công đoạn sản xuất của một dự án (màn hình Tổng quan & Sidebar).
 * Hiện mới có màn hình Truyện, Trợ lý kịch bản, Kịch bản, Nhân vật, Phân cảnh, Khung hình, Lồng tiếng và Video (`path`); các công đoạn khác chưa triển khai
 * nên không có đường dẫn và hiển thị ở trạng thái chờ.
 */
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Project } from '@/features/Dashboard/types/project'
import { isApproved, loadCharacters } from '@/features/characters/lib/character-storage'
import { loadScripts } from '@/features/script/lib/script-storage'
import { episodeClipProgress } from '@/features/storyboard/lib/clips'
import { episodeFrameProgress } from '@/features/storyboard/lib/frames'
import { storyboardProgress } from '@/features/storyboard/lib/storyboard-storage'
import { episodeVoiceProgress } from '@/features/storyboard/lib/voice'
import { getT, type Messages } from '@/i18n'

export type StageId = 'story' | 'scriptAssistant' | 'script' | 'characters' | 'storyboard' | 'frames' | 'voice' | 'video'

export type Stage = {
  id: StageId
  number: number
  title: string
  description: string
  /** Trạng thái hiển thị dựa trên dữ liệu dự án. */
  status: (project: Project) => string
  /** Công đoạn đã hoàn thành chưa (tính tiến độ). */
  isDone: (project: Project) => boolean
  /** Route của màn hình công đoạn; undefined = chưa triển khai. */
  path?: (projectId: string) => string
  /** Nội dung khung "Bước kế tiếp" khi đây là công đoạn tiếp theo. */
  next: { title: string; description: string; cta: string }
}

const never = () => false

const characterList = (p: Project) => loadCharacters(p.id).filter((character) => character.kind === 'character')

/** Phần logic (không phụ thuộc ngôn ngữ) của 8 công đoạn. Chữ hiển thị: `t.project.stages` / `t.project.status`. */
type StageDef = Pick<Stage, 'id' | 'number' | 'isDone' | 'path'> & { status: (project: Project, s: Messages['project']['status']) => string }

const stageDefs: StageDef[] = [
  {
    id: 'story',
    number: 1,
    status: (p, s) => (p.chapterCount > 0 ? s.chapters(p.chapterCount) : s.notImported),
    isDone: (p) => p.chapterCount > 0,
    path: projectPaths.story,
  },
  {
    id: 'scriptAssistant',
    number: 2,
    status: (_p, s) => s.notStarted,
    isDone: never,
    path: projectPaths.scriptAssistant,
  },
  {
    id: 'script',
    number: 3,
    status: (p, s) => (p.scriptCount > 0 ? s.scripts(p.scriptCount) : s.none),
    isDone: (p) => p.scriptCount > 0,
    path: projectPaths.scripts,
  },
  {
    id: 'characters',
    number: 4,
    status: (p, s) => {
      const list = characterList(p)
      return list.length > 0 ? s.approved(list.filter((character) => isApproved(character)).length, list.length) : s.none
    },
    isDone: (p) => {
      const list = characterList(p)
      return list.length > 0 && list.every((character) => isApproved(character))
    },
    path: projectPaths.characters,
  },
  {
    id: 'storyboard',
    number: 5,
    status: (p, s) => {
      const { done, total } = storyboardProgress(p.id, loadScripts(p.id))
      return total > 0 ? s.episodes(done, total) : s.none
    },
    isDone: (p) => {
      const { done, total } = storyboardProgress(p.id, loadScripts(p.id))
      return total > 0 && done === total
    },
    path: projectPaths.storyboard,
  },
  {
    id: 'frames',
    number: 6,
    status: (p, s) => {
      const { ready, total } = episodeFrameProgress(p.id, loadScripts(p.id))
      return total > 0 ? s.shots(ready, total) : s.none
    },
    isDone: (p) => {
      const { ready, total } = episodeFrameProgress(p.id, loadScripts(p.id))
      return total > 0 && ready === total
    },
    path: projectPaths.frames,
  },
  {
    id: 'voice',
    number: 7,
    status: (p, s) => {
      const { ready, total } = episodeVoiceProgress(p.id, loadScripts(p.id))
      return total > 0 ? s.lines(ready, total) : s.none
    },
    isDone: (p) => {
      const { ready, total } = episodeVoiceProgress(p.id, loadScripts(p.id))
      return total > 0 && ready === total
    },
    path: projectPaths.voice,
  },
  {
    id: 'video',
    number: 8,
    status: (p, s) => {
      const { ready, total } = episodeClipProgress(p.id, loadScripts(p.id))
      return total > 0 ? s.clips(ready, total) : s.none
    },
    isDone: (p) => {
      const { ready, total } = episodeClipProgress(p.id, loadScripts(p.id))
      return total > 0 && ready === total
    },
    path: projectPaths.video,
  },
]

export const stageCount = stageDefs.length

export function getStages(t: Messages): Stage[] {
  return stageDefs.map((def) => ({
    ...def,
    ...t.project.stages[def.id],
    status: (project: Project) => def.status(project, t.project.status),
  }))
}

/** Công đoạn tiếp theo = công đoạn đầu tiên chưa xong (null nếu đã xong hết). */
export const nextStage = (project: Project, t: Messages = getT()) => getStages(t).find((stage) => !stage.isDone(project)) ?? null

export const completedStageCount = (project: Project) => stageDefs.filter((stage) => stage.isDone(project)).length
