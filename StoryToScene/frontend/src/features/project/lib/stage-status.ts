import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Project } from '@/features/Dashboard/types/project'
import type { Messages } from '@/i18n'

export type StageKey = 'story' | 'scriptAssistant' | 'script' | 'characters' | 'storyboard' | 'frames' | 'voice' | 'video'

export type ProjectStageInfo = {
  key: StageKey
  number: number
  title: string
  description: string
  status: string
  done: boolean
  href: string
}

/** Tính trạng thái hiển thị thống nhất cho Sidebar và Lưới 8 công đoạn từ số liệu backend. */
export function getProjectStageInfos(project: Project, t: Messages): ProjectStageInfo[] {
  const charCount = project.characterCount ?? 0
  const boardCount = project.storyboardCount ?? 0
  const totalShots = project.totalShotsCount ?? 0
  const framesReady = project.framesReadyCount ?? 0
  const voiceLines = project.voiceLinesCount ?? 0
  const voicesReady = project.voicesReadyCount ?? 0
  const videosReady = project.videosReadyCount ?? 0
  const finalExports = project.finalExportsCount ?? 0

  return [
    {
      key: 'story',
      number: 1,
      title: t.project.stages.story.title,
      description: t.project.stages.story.description,
      status: project.chapterCount > 0 ? t.project.status.chapters(project.chapterCount) : t.project.status.notImported,
      done: project.chapterCount > 0,
      href: projectPaths.story(project.id),
    },
    {
      key: 'scriptAssistant',
      number: 2,
      title: t.project.stages.scriptAssistant.title,
      description: t.project.stages.scriptAssistant.description,
      status:
        project.scriptCount > 0
          ? t.project.status.scripts(project.scriptCount)
          : project.scriptAssistantStarted
            ? t.project.status.inProgress
            : t.project.status.notStarted,
      done: project.scriptCount > 0 || Boolean(project.scriptAssistantStarted),
      href: projectPaths.scriptAssistant(project.id),
    },
    {
      key: 'script',
      number: 3,
      title: t.project.stages.script.title,
      description: t.project.stages.script.description,
      status: project.scriptCount > 0 ? t.project.status.scripts(project.scriptCount) : t.project.status.none,
      done: project.scriptCount > 0,
      href: projectPaths.scripts(project.id),
    },
    {
      key: 'characters',
      number: 4,
      title: t.project.stages.characters.title,
      description: t.project.stages.characters.description,
      status: charCount > 0 ? t.project.characterCount(charCount) : t.project.status.none,
      done: charCount > 0,
      href: projectPaths.characters(project.id),
    },
    {
      key: 'storyboard',
      number: 5,
      title: t.project.stages.storyboard.title,
      description: t.project.stages.storyboard.description,
      status: boardCount > 0 ? t.project.boardCount(boardCount) : t.project.status.none,
      done: boardCount > 0,
      href: projectPaths.storyboard(project.id),
    },
    {
      key: 'frames',
      number: 6,
      title: t.project.stages.frames.title,
      description: t.project.stages.frames.description,
      status: framesReady > 0 && totalShots > 0 ? t.project.status.shots(framesReady, totalShots) : t.project.status.none,
      done: framesReady > 0,
      href: projectPaths.frames(project.id),
    },
    {
      key: 'voice',
      number: 7,
      title: t.project.stages.voice.title,
      description: t.project.stages.voice.description,
      status: voicesReady > 0 && voiceLines > 0 ? t.project.status.lines(voicesReady, voiceLines) : t.project.status.none,
      done: voicesReady > 0,
      href: projectPaths.voice(project.id),
    },
    {
      key: 'video',
      number: 8,
      title: t.project.stages.video.title,
      description: t.project.stages.video.description,
      status:
        videosReady > 0 && totalShots > 0
          ? t.project.status.clips(videosReady, totalShots)
          : finalExports > 0
            ? t.project.status.exported
            : t.project.status.none,
      done: videosReady > 0 || finalExports > 0,
      href: projectPaths.video(project.id),
    },
  ]
}
