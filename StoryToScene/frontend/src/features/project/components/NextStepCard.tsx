import { Link } from 'react-router-dom'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Project } from '@/features/Dashboard/types/project'
import { loadScripts } from '@/features/script/lib/script-storage'
import { episodeClipProgress } from '@/features/storyboard/lib/clips'
import { episodeFrameProgress } from '@/features/storyboard/lib/frames'
import { storyboardProgress } from '@/features/storyboard/lib/storyboard-storage'
import { episodeVoiceProgress } from '@/features/storyboard/lib/voice'
import { useT } from '@/i18n'

/** Khung "BƯỚC KẾ TIẾP" dựa trên tiến độ thực tế của các công đoạn trong dự án. */
export function NextStepCard({ project }: { project: Project }) {
  const t = useT()
  const scripts = loadScripts(project.id)
  const boards = storyboardProgress(project.id, scripts)
  const frames = boards.done > 0 ? episodeFrameProgress(project.id, scripts) : { ready: 0, total: 0 }
  const voices = boards.done > 0 ? episodeVoiceProgress(project.id, scripts) : { ready: 0, total: 0 }
  const clips = boards.done > 0 ? episodeClipProgress(project.id, scripts) : { ready: 0, total: 0 }

  let stage: { title: string; description: string; cta: string; href: string }

  if (project.chapterCount === 0) {
    stage = { title: t.project.stages.story.next.title, description: t.project.storyNextDescription, cta: t.project.stages.story.next.cta, href: projectPaths.story(project.id) }
  } else if (project.scriptCount === 0) {
    stage = { title: t.project.stages.scriptAssistant.next.title, description: t.project.stages.scriptAssistant.next.description, cta: t.project.stages.scriptAssistant.next.cta, href: projectPaths.scriptAssistant(project.id) }
  } else if (boards.done === 0) {
    stage = { title: t.project.charactersNextTitle, description: t.project.charactersNextDescription, cta: t.project.stages.characters.next.cta, href: projectPaths.characters(project.id) }
  } else if (frames.total > 0 && frames.ready < frames.total) {
    stage = { ...t.project.stages.frames.next, href: projectPaths.frames(project.id) }
  } else if (voices.total > 0 && voices.ready < voices.total) {
    stage = { ...t.project.stages.voice.next, href: projectPaths.voice(project.id) }
  } else if (clips.total > 0 && clips.ready < clips.total) {
    stage = { ...t.project.stages.video.next, href: projectPaths.video(project.id) }
  } else {
    stage = { ...t.project.stages.video.next, href: projectPaths.video(project.id) }
  }

  return (
    <section
      aria-labelledby="next-step-title"
      className="flex items-center justify-between gap-6 rounded-xl border-2 border-[#39b536] bg-[#f3faf2] px-6 py-5 max-[760px]:flex-col max-[760px]:items-start max-[760px]:gap-4 max-[760px]:px-4"
    >
      <div className="min-w-0">
        <p className="m-0 text-[11px] font-bold uppercase leading-4 tracking-[0.6px] text-[#39b536]">{t.project.nextStep.eyebrow}</p>
        <h2 id="next-step-title" className="mb-0 mt-1.5 text-base font-bold leading-6 text-[#111827]">{stage.title}</h2>
        <p className="mb-0 mt-1 text-[13px] leading-5 text-[#4b5563]">{stage.description}</p>
      </div>
      <Link className="inline-flex min-h-10 shrink-0 items-center rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]" to={stage.href}>
        {stage.cta}
      </Link>
    </section>
  )
}
