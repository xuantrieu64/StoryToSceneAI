import { useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { CreativeCreditsBadge } from '@/components/CreativeCreditsBadge'
import { siteLinks } from '@/config/site-links'
import { projectCover, projectPaths } from '@/features/Dashboard/lib/project-display'
import { Sidebar, type OpenProjectNav } from '@/features/Dashboard/Sidebar/Sidebar'
import { TutorialPanel } from '@/features/Dashboard/TutorialPanel/TutorialPanel'
import type { Project } from '@/features/Dashboard/types/project'
import { useProject } from '@/hooks/useProject'
import { useT } from '@/i18n'

type StageId = 'story' | 'scriptAssistant' | 'script' | 'characters' | 'storyboard' | 'frames' | 'voice' | 'video'

type ProjectLayoutProps = {
  /** ID dự án lấy từ URL – tải lại trang vẫn mở đúng dự án. */
  projectId: string | undefined
  active: 'overview' | StageId
  title: string
  /** Dòng phụ dưới tiêu đề (vd. "0 nhân vật · 0 đã duyệt"). Không truyền = tiêu đề như cũ. */
  subtitle?: (project: Project) => ReactNode
  /** Cụm điều khiển nằm cùng hàng, bên phải tiêu đề (xuống dòng trên màn hình hẹp). */
  actions?: (project: Project) => ReactNode
  /** `reloadProject`: đọc lại dự án đã lưu sau khi màn hình con thay đổi dữ liệu. */
  children: (project: Project, actions: { reloadProject: () => void }) => ReactNode
}

const dashboardPath = siteLinks.studio ?? '/dashboard'

const PROJECT_PAGE_SPACING = 'pl-4 pr-10 pb-10 pt-7 max-[1000px]:pr-7 max-[760px]:pl-3 max-[760px]:pr-5 max-[760px]:pt-5'

/** Khung chung cho các màn hình của một dự án: Sidebar (khối "Đang mở"), breadcrumb, tiêu đề. */
export function ProjectLayout({ projectId, active, title, subtitle, actions, children }: ProjectLayoutProps) {
  const t = useT()
  const [guideOpen, setGuideOpen] = useState(false)
  const { project, isLoading, isError, error, reloadProject } = useProject(projectId)

  const openProject: OpenProjectNav | undefined = project
    ? {
        name: project.name,
        cover: projectCover(project),
        items: [
          { key: 'overview', label: t.project.overview, href: projectPaths.overview(project.id), active: active === 'overview' },
          { key: 'story', number: 1, label: t.project.stages.story.title, status: project.chapterCount > 0 ? t.project.status.chapters(project.chapterCount) : t.project.status.notImported, href: projectPaths.story(project.id), active: active === 'story' },
          { key: 'scriptAssistant', number: 2, label: t.project.stages.scriptAssistant.title, status: t.project.status.notStarted, href: projectPaths.scriptAssistant(project.id), active: active === 'scriptAssistant' },
          { key: 'script', number: 3, label: t.project.stages.script.title, status: project.scriptCount > 0 ? t.project.status.scripts(project.scriptCount) : t.project.status.none, href: projectPaths.scripts(project.id), active: active === 'script' },
          { key: 'characters', number: 4, label: t.project.stages.characters.title, status: (project.characterCount ?? 0) > 0 ? t.project.characterCount(project.characterCount ?? 0) : t.project.status.none, href: projectPaths.characters(project.id), active: active === 'characters' },
          { key: 'storyboard', number: 5, label: t.project.stages.storyboard.title, status: (project.storyboardCount ?? 0) > 0 ? t.project.boardCount(project.storyboardCount ?? 0) : t.project.status.none, href: projectPaths.storyboard(project.id), active: active === 'storyboard' },
          { key: 'frames', number: 6, label: t.project.stages.frames.title, status: t.project.status.none, href: projectPaths.frames(project.id), active: active === 'frames' },
          { key: 'voice', number: 7, label: t.project.stages.voice.title, status: t.project.status.none, href: projectPaths.voice(project.id), active: active === 'voice' },
          { key: 'video', number: 8, label: 'Video', status: t.project.status.none, href: projectPaths.video(project.id), active: active === 'video' },
        ],
      }
    : undefined

  return (
    <div className="flex min-h-screen bg-[#f8f9fa] font-sans text-[#111827]">
      <Sidebar activeItem={null} guideOpen={guideOpen} onOpenGuide={() => setGuideOpen(true)} openProject={openProject} />

      <main className={`min-w-0 flex-1 ${PROJECT_PAGE_SPACING}`}>
        <div className="w-full min-w-0">
          {isLoading ? (
            <p className="mt-10 rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600" role="status">{t.project.loading}</p>
          ) : isError ? (
            <div className="mt-10 rounded-xl border border-red-200 bg-red-50 p-6 text-sm text-red-700" role="alert">
              <p className="m-0">{t.project.loadFailed(error instanceof Error ? error.message : t.project.unknownError)}</p>
              <button className="mt-3 rounded-md bg-white px-3 py-1.5 font-semibold text-red-700 ring-1 ring-red-200" onClick={() => void reloadProject()} type="button">{t.common.retry}</button>
            </div>
          ) : project ? (
            <>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <nav aria-label={t.project.breadcrumb} className="min-w-0 text-xs leading-5 text-[#6b7280]">
                  <ol className="m-0 flex list-none flex-wrap items-center gap-1.5 p-0">
                    <li>
                      <Link className="hover:text-[#39b536] hover:underline" to={dashboardPath}>
                        {t.project.myProjects}
                      </Link>
                    </li>
                    <Chevron />
                    {active === 'overview' ? (
                      <li aria-current="page" className="max-w-[320px] truncate text-[#374151]">
                        {project.name}
                      </li>
                    ) : (
                      <>
                        <li className="max-w-[240px] truncate">
                          <Link className="hover:text-[#39b536] hover:underline" to={projectPaths.overview(project.id)}>
                            {project.name}
                          </Link>
                        </li>
                        <Chevron />
                        <li aria-current="page" className="text-[#374151]">
                          {title}
                        </li>
                      </>
                    )}
                  </ol>
                </nav>
                <CreativeCreditsBadge />
              </div>
              {subtitle || actions ? (
                <div className="mb-5 mt-1.5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                  <div className="min-w-0">
                    <h1 className="m-0 text-2xl font-bold leading-8 tracking-[-0.6px] text-[#111827] max-[760px]:text-[22px]">{title}</h1>
                    {subtitle && <p className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">{subtitle(project)}</p>}
                  </div>
                  {actions && <div className="flex min-w-0 flex-wrap items-center gap-2.5">{actions(project)}</div>}
                </div>
              ) : (
                <h1 className="mb-5 mt-1.5 text-2xl font-bold leading-8 tracking-[-0.6px] text-[#111827] max-[760px]:text-[22px]">{title}</h1>
              )}
              {children(project, { reloadProject: () => void reloadProject() })}
            </>
          ) : (
            <ProjectNotFound />
          )}
        </div>
      </main>

      <TutorialPanel open={guideOpen} onClose={() => setGuideOpen(false)} />
    </div>
  )
}

function ProjectNotFound() {
  const t = useT()
  return (
    <div className="mt-10 grid min-h-[360px] place-items-center rounded-xl border border-dashed border-[#d1d5db] bg-white/40 p-8 text-center">
      <div>
        <h1 className="m-0 text-base font-bold leading-6 text-[#111827]">{t.project.notFoundTitle}</h1>
        <p className="mb-4 mt-1.5 text-xs leading-5 text-[#6b7280]">{t.project.notFoundBody}</p>
        <Link
          className="inline-flex min-h-[38px] items-center rounded-lg bg-[#39b536] px-4 text-xs text-white shadow-sm hover:bg-[#32a92f]"
          to={dashboardPath}
        >
          {t.project.backToProjects}
        </Link>
      </div>
    </div>
  )
}

function Chevron() {
  return (
    <li aria-hidden="true" className="text-[#9ca3af]">
      <svg className="size-3" fill="none" viewBox="0 0 12 12">
        <path d="m4.5 2.5 3 3.5-3 3.5" stroke="currentColor" strokeLinecap="round" strokeLinejoin="round" strokeWidth="1.4" />
      </svg>
    </li>
  )
}
