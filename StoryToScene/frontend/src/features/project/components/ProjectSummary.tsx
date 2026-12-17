import type { Project } from '@/features/Dashboard/types/project'
import { useT } from '@/i18n'

/** Thẻ thông tin dự án: tên + các nhãn loại truyện, khung hình, trạng thái chương & kịch bản. */
export function ProjectSummary({ project }: { project: Project }) {
  const t = useT()
  return (
    <section aria-label={t.project.summary.label} className="rounded-xl border border-[#e5e7eb] bg-white px-6 py-5 max-[760px]:px-4">
      <h2 className="m-0 break-words text-xl font-bold leading-7 text-[#111827]">{project.name}</h2>
      <ul className="m-0 mt-3 flex list-none flex-wrap gap-2 p-0">
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.genre}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{t.dashboard.projectType[project.type]}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.aspectRatio}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{t.project.summary.chapters(project.chapterCount)}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{t.project.summary.scripts(project.scriptCount)}</li>
      </ul>
      {project.summary && <p className="mb-0 mt-4 whitespace-pre-wrap text-sm leading-6 text-[#4b5563]">{project.summary}</p>}
    </section>
  )
}
