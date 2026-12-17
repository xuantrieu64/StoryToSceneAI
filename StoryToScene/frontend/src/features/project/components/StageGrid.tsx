import { Link } from 'react-router-dom'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Project } from '@/features/Dashboard/types/project'
import { useT } from '@/i18n'

/** Các công đoạn của dự án; trạng thái truyện và kịch bản lấy từ dữ liệu dự án. */
export function StageGrid({ project }: { project: Project }) {
  const t = useT()
  const charCount = project.characterCount ?? 0
  const boardCount = project.storyboardCount ?? 0
  const completed = Number(project.chapterCount > 0) + Number(project.scriptCount > 0) + Number(charCount > 0) + Number(boardCount > 0)
  const next: number = project.chapterCount === 0 ? 1 : project.scriptCount === 0 ? 3 : charCount === 0 ? 4 : boardCount === 0 ? 5 : 6

  return (
    <section aria-labelledby="stages-title">
      <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <h2 id="stages-title" className="m-0 text-base font-bold leading-6 text-[#111827]">{t.project.stagesTitle}</h2>
        <p className="m-0 text-xs leading-5 text-[#6b7280]">{t.project.stagesHint}</p>
      </div>
      <div className="mt-2.5 flex items-center gap-3">
        <span className="shrink-0 text-xs font-semibold leading-4 text-[#374151]">{t.project.stagesWithData(completed, 8)}</span>
        <div aria-label={t.project.stagesWithDataLabel} aria-valuemax={8} aria-valuemin={0} aria-valuenow={completed} className="h-1.5 w-full max-w-[280px] overflow-hidden rounded-full bg-[#e5e7eb]" role="progressbar">
          <div className="h-full rounded-full bg-[#39b536] transition-[width]" style={{ width: `${(completed / 8) * 100}%` }} />
        </div>
      </div>
      <ol className="m-0 mt-4 grid list-none grid-cols-4 gap-3.5 p-0 max-[1180px]:grid-cols-2 max-[560px]:grid-cols-1">
        <li><StageCard number="1" title={t.project.stages.story.title} description={t.project.stages.story.description} status={project.chapterCount > 0 ? t.project.status.chapters(project.chapterCount) : t.project.status.notImported} done={project.chapterCount > 0} isNext={next === 1} href={projectPaths.story(project.id)} /></li>
        <li><StageCard number="2" title={t.project.stages.scriptAssistant.title} description={t.project.stages.scriptAssistant.description} status={t.project.status.notStarted} isNext={next === 2} href={projectPaths.scriptAssistant(project.id)} /></li>
        <li><StageCard number="3" title={t.project.stages.script.title} description={t.project.stages.script.description} status={project.scriptCount > 0 ? t.project.status.scripts(project.scriptCount) : t.project.status.none} done={project.scriptCount > 0} isNext={next === 3} href={projectPaths.scripts(project.id)} /></li>
        <li><StageCard number="4" title={t.project.stages.characters.title} description={t.project.stages.characters.description} status={charCount > 0 ? t.project.characterCount(charCount) : t.project.status.none} done={charCount > 0} isNext={next === 4} href={projectPaths.characters(project.id)} /></li>
        <li><StageCard number="5" title={t.project.stages.storyboard.title} description={t.project.stages.storyboard.description} status={boardCount > 0 ? t.project.boardCount(boardCount) : t.project.status.none} done={boardCount > 0} isNext={next === 5} href={projectPaths.storyboard(project.id)} /></li>
        <li><StageCard number="6" title={t.project.stages.frames.title} description={t.project.stages.frames.description} status={t.project.status.none} isNext={next === 6} href={projectPaths.frames(project.id)} /></li>
        <li><StageCard number="7" title={t.project.stages.voice.title} description={t.project.stages.voice.description} status={t.project.status.none} isNext={next === 7} href={projectPaths.voice(project.id)} /></li>
        <li><StageCard number="8" title={t.project.stages.video.title} description={t.project.stages.video.description} status={t.project.status.none} isNext={next === 8} href={projectPaths.video(project.id)} /></li>
      </ol>
    </section>
  )
}

function StageCard({
  number,
  title,
  description,
  status,
  done = false,
  isNext,
  href,
}: {
  number: string
  title: string
  description: string
  status: string
  done?: boolean
  isNext: boolean
  href: string
}) {
  const t = useT()
  const className = `flex w-full gap-3.5 rounded-xl border bg-white p-4 text-left transition-colors ${isNext ? 'border-2 border-[#39b536] p-[15px]' : 'border-[#e5e7eb]'} hover:border-[#39b536] hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]`

  return (
    <Link aria-label={t.project.stageLabel(Number(number), title, status)} className={className} to={href}>
      <span aria-hidden="true" className={`grid size-9 shrink-0 place-items-center rounded-lg text-base font-bold ${done ? 'bg-[#39b536] text-white' : isNext ? 'bg-[#eaf7e9] text-[#39b536]' : 'bg-[#f3f4f6] text-[#4b5563]'}`}>{number}</span>
      <span className="flex min-w-0 flex-col">
        <strong className="text-[15px] font-bold leading-[22px] text-[#111827]">{title}</strong>
        <span className="mt-0.5 text-[13px] leading-5 text-[#6b7280]">{description}</span>
        <span className={`mt-2 text-xs font-semibold leading-4 ${done ? 'text-[#39b536]' : 'text-[#374151]'}`}>{status}</span>
      </span>
    </Link>
  )
}
