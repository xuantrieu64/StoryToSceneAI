import type { Project } from '@/features/Dashboard/types/project'

/** Thẻ thông tin dự án: tên + các nhãn loại truyện, khung hình, trạng thái chương & kịch bản. */
export function ProjectSummary({ project }: { project: Project }) {
  return (
    <section aria-label="Thông tin dự án" className="rounded-xl border border-[#e5e7eb] bg-white px-6 py-5 max-[760px]:px-4">
      <h2 className="m-0 break-words text-xl font-bold leading-7 text-[#111827]">{project.name}</h2>
      <ul className="m-0 mt-3 flex list-none flex-wrap gap-2 p-0">
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.genre}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.type === 'novel' ? 'Tiểu thuyết' : 'Kịch bản'}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.aspectRatio}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.chapterCount > 0 ? `${project.chapterCount} chương` : 'Chưa có chương'}</li>
        <li className="rounded-full bg-[#f3f4f6] px-3 py-1 text-xs leading-4 text-[#4b5563]">{project.scriptCount > 0 ? `${project.scriptCount} kịch bản` : 'Chưa có kịch bản'}</li>
      </ul>
      {project.summary && <p className="mb-0 mt-4 whitespace-pre-wrap text-sm leading-6 text-[#4b5563]">{project.summary}</p>}
    </section>
  )
}
