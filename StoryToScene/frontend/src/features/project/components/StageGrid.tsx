import { Link } from 'react-router-dom'
import type { Project } from '@/features/Dashboard/types/project'
import { getProjectStageInfos } from '@/features/project/lib/stage-status'
import { useT } from '@/i18n'

/** Các công đoạn của dự án; trạng thái lấy thống nhất từ dữ liệu dự án trên backend. */
export function StageGrid({ project }: { project: Project }) {
  const t = useT()
  const stages = getProjectStageInfos(project, t)
  const completed = stages.filter((stage) => stage.done).length
  const next = stages.find((stage) => !stage.done)?.number ?? 8

  return (
    <section aria-labelledby="stages-title">
      <div className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
        <h2 id="stages-title" className="m-0 text-base font-bold leading-6 text-[#111827]">{t.project.stagesTitle}</h2>
        <p className="m-0 text-xs leading-5 text-[#6b7280]">{t.project.stagesHint}</p>
      </div>
      <div className="mt-2.5 flex items-center gap-3">
        <span className="shrink-0 text-xs font-semibold leading-4 text-[#374151]">{t.project.stagesWithData(completed, stages.length)}</span>
        <div aria-label={t.project.stagesWithDataLabel} aria-valuemax={stages.length} aria-valuemin={0} aria-valuenow={completed} className="h-1.5 w-full max-w-[280px] overflow-hidden rounded-full bg-[#e5e7eb]" role="progressbar">
          <div className="h-full rounded-full bg-[#39b536] transition-[width]" style={{ width: `${(completed / stages.length) * 100}%` }} />
        </div>
      </div>
      <ol className="m-0 mt-4 grid auto-rows-fr list-none grid-cols-4 gap-3.5 p-0 max-[1180px]:grid-cols-2 max-[560px]:grid-cols-1">
        {stages.map((stage) => (
          <li className="flex min-w-0" key={stage.key}>
            <StageCard
              description={stage.description}
              done={stage.done}
              href={stage.href}
              isNext={next === stage.number}
              number={String(stage.number)}
              status={stage.status}
              title={stage.title}
            />
          </li>
        ))}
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
  const className = `flex h-full w-full gap-3.5 rounded-xl border bg-white p-4 text-left transition-colors ${isNext ? 'border-2 border-[#39b536] p-[15px]' : 'border-[#e5e7eb]'} hover:border-[#39b536] hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]`

  return (
    <Link aria-label={t.project.stageLabel(Number(number), title, status)} className={className} to={href}>
      <span aria-hidden="true" className={`grid size-9 shrink-0 place-items-center rounded-lg text-base font-bold ${done ? 'bg-[#39b536] text-white' : isNext ? 'bg-[#eaf7e9] text-[#39b536]' : 'bg-[#f3f4f6] text-[#4b5563]'}`}>{number}</span>
      <span className="flex min-w-0 flex-1 flex-col">
        <strong className="truncate text-[15px] font-bold leading-[22px] text-[#111827]" title={title}>{title}</strong>
        <span className="mt-0.5 line-clamp-2 min-h-10 text-[13px] leading-5 text-[#6b7280]" title={description}>{description}</span>
        <span className={`mt-auto truncate pt-2 text-xs font-semibold leading-4 ${done ? 'text-[#39b536]' : 'text-[#374151]'}`} title={status}>{status}</span>
      </span>
    </Link>
  )
}
