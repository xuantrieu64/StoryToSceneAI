import { Link } from 'react-router-dom'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Project } from '@/features/Dashboard/types/project'

/** Khung "BƯỚC KẾ TIẾP" dựa trên nội dung dự án đã tải từ API. */
export function NextStepCard({ project }: { project: Project }) {
  const stage = project.chapterCount === 0
    ? { title: 'Đưa truyện vào dự án', description: 'Dán hoặc tải file truyện lên. StoryToScene sẽ giúp bạn chuẩn bị nội dung để chuyển thể.', cta: 'Mở Truyện', href: projectPaths.story(project.id) }
    : project.scriptCount === 0
      ? { title: 'Chuyển chương thành kịch bản', description: 'Trò chuyện với trợ lý để chuyển chương truyện thành tập kịch bản.', cta: 'Mở Trợ lý kịch bản', href: projectPaths.scriptAssistant(project.id) }
      : { title: 'Tiếp tục hoàn thiện nhân vật', description: 'Tạo nhân vật và chuẩn bị tài liệu cho các công đoạn tiếp theo.', cta: 'Mở Nhân vật', href: projectPaths.characters(project.id) }

  return (
    <section
      aria-labelledby="next-step-title"
      className="flex items-center justify-between gap-6 rounded-xl border-2 border-[#39b536] bg-[#f3faf2] px-6 py-5 max-[760px]:flex-col max-[760px]:items-start max-[760px]:gap-4 max-[760px]:px-4"
    >
      <div className="min-w-0">
        <p className="m-0 text-[11px] font-bold uppercase leading-4 tracking-[0.6px] text-[#39b536]">Bước kế tiếp</p>
        <h2 id="next-step-title" className="mb-0 mt-1.5 text-base font-bold leading-6 text-[#111827]">{stage.title}</h2>
        <p className="mb-0 mt-1 text-[13px] leading-5 text-[#4b5563]">{stage.description}</p>
      </div>
      <Link className="inline-flex min-h-10 shrink-0 items-center rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]" to={stage.href}>
        {stage.cta}
      </Link>
    </section>
  )
}
