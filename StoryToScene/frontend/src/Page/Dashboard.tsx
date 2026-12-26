import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { useAuth } from '@/auth/useAuth'
import { getT, useT } from '@/i18n'
import { CreativeCreditsBadge } from '@/components/CreativeCreditsBadge'
import { siteLinks } from '@/config/site-links'
import { apiErrorMessage } from '@/lib/api'
import { projectService } from '@/services/projectService'
import type { ProjectQuota } from '@/types/project'
import { FormCreateStory } from '../features/Dashboard/FormCreateStory/FormCreateStory'
import { createProject, loadProjects, saveProjects, toProjectInput, updateProject } from '../features/Dashboard/lib/project-storage'
import { toCreateProjectPayload, toDashboardProject, toDashboardSetting, toUpdateProjectPayload } from '../features/Dashboard/lib/project-api'
import { ProjectCard } from '../features/Dashboard/ProjectCard/ProjectCard'
import { Sidebar } from '../features/Dashboard/Sidebar/Sidebar'
import { TutorialPanel } from '../features/Dashboard/TutorialPanel/TutorialPanel'
import type { CreateProjectInput, Project } from '../features/Dashboard/types/project'
import { removeStory } from '../features/story/lib/story-storage'

const upgradePath = siteLinks.upgrade ?? '/upgrade'

let pendingProjectsRequest: ReturnType<typeof projectService.list> | null = null

function fetchProjectsDeduped() {
  if (!pendingProjectsRequest) {
    pendingProjectsRequest = projectService.list().finally(() => {
      pendingProjectsRequest = null
    })
  }
  return pendingProjectsRequest
}

function Dashboard() {
  const navigate = useNavigate()
  const { user } = useAuth()
  const p = useT().dashboard.page
  const [createFormOpen, setCreateFormOpen] = useState(false)
  /** Dự án đang chỉnh sửa; null = form ở chế độ tạo mới. */
  const [editingProject, setEditingProject] = useState<Project | null>(null)
  // Keep the API-backed project list cached for existing project detail pages.
  const [projects, setProjects] = useState<Project[]>(loadProjects)
  const [loadingProjects, setLoadingProjects] = useState<boolean>(() => loadProjects().length === 0)
  const [projectQuota, setProjectQuota] = useState<ProjectQuota | null>(() => user?.project_quota ?? null)
  const [guideOpen, setGuideOpen] = useState(false)

  const resolvedQuota = projectQuota ?? user?.project_quota ?? null
  const projectLimit = resolvedQuota?.max_active_projects ?? null
  const usedProjectsCount = resolvedQuota?.used_active_projects ?? projects.length
  const limitReached = projectLimit !== null && usedProjectsCount >= projectLimit
  const planName = resolvedQuota?.plan_name ?? user?.ai_quota?.plan_name ?? p.currentPlan
  const limitMessage = projectLimit !== null ? p.planLimitMessage(planName, projectLimit) : ''

  useEffect(() => {
    saveProjects(projects)
  }, [projects])

  useEffect(() => {
    let active = true

    void fetchProjectsDeduped()
      .then(({ projects: serverProjects, quota }) => {
        if (!active) return

        const cachedProjects = loadProjects()
        setProjects(serverProjects.map((project) => (
          toDashboardProject(
            project,
            cachedProjects.find((cached) => cached.id === String(project.id)),
          )
        )))
        if (quota) {
          setProjectQuota(quota)
        }
      })
      .catch((error: unknown) => {
        if (!active) return
        toast.error(getT().dashboard.page.loadFailed, {
          description: apiErrorMessage(error),
        })
      })
      .finally(() => {
        if (active) setLoadingProjects(false)
      })

    return () => {
      active = false
    }
  }, [])

  function showLimitToast() {
    toast.error(p.limitTitle, {
      description: limitMessage,
      action: { label: p.upgrade, onClick: () => navigate(upgradePath) },
    })
  }

  function openCreateForm() {
    if (limitReached) {
      showLimitToast()
      return
    }
    setEditingProject(null)
    setCreateFormOpen(true)
  }

  /** Chỉnh sửa không tạo dự án mới nên không kiểm tra hạn mức. */
  function openEditForm(project: Project) {
    setEditingProject(project)
    setCreateFormOpen(true)
  }

  function closeForm() {
    setCreateFormOpen(false)
    setEditingProject(null)
  }

  async function handleSubmit(input: CreateProjectInput) {
    if (editingProject) {
      await handleEdit(editingProject, input)
    } else {
      await handleCreate(input)
    }
  }

  async function handleEdit(target: Project, input: CreateProjectInput): Promise<void> {
    const exists = projects.some((item) => item.id === target.id)
    if (!exists) {
      toast.error(p.projectGone)
      closeForm()
      return
    }

    try {
      const saved = await projectService.update(target.id, toUpdateProjectPayload(input))
      const updatedProject = toDashboardProject(saved, updateProject(target, input))
      setProjects((current) => current.map((item) => (
        item.id === target.id ? updatedProject : item
      )))
      closeForm()
      toast.success(p.saved(updatedProject.name))
    } catch (error) {
      toast.error(p.updateFailed, {
        description: apiErrorMessage(error),
      })
    }
  }

  async function handleCreate(input: CreateProjectInput): Promise<void> {
    if (limitReached) {
      showLimitToast()
      closeForm()
      return
    }

    try {
      const saved = await projectService.create(toCreateProjectPayload(input))
      const project = toDashboardProject(saved, createProject(input))
      setProjects((current) => [project, ...current.filter((item) => item.id !== project.id)])
      setProjectQuota((current) => {
        const base = current ?? user?.project_quota ?? null
        if (!base) return current
        const nextUsed = base.used_active_projects + 1
        return {
          ...base,
          used_active_projects: nextUsed,
          remaining_active_projects: base.max_active_projects !== null
            ? Math.max(0, base.max_active_projects - nextUsed)
            : null,
        }
      })
      closeForm()
      toast.success(p.created(project.name))
    } catch (error) {
      toast.error(p.createFailed, {
        description: apiErrorMessage(error),
      })
    }
  }

  async function handleDelete(project: Project): Promise<boolean> {
    try {
      const result = await projectService.delete(project.id)
      setProjects((current) => current.filter((item) => item.id !== project.id))
      if (result.quota) {
        setProjectQuota(result.quota)
      } else {
        setProjectQuota((current) => {
          const base = current ?? user?.project_quota ?? null
          if (!base) return current
          const nextUsed = Math.max(0, base.used_active_projects - 1)
          return {
            ...base,
            used_active_projects: nextUsed,
            remaining_active_projects: base.max_active_projects !== null
              ? Math.max(0, base.max_active_projects - nextUsed)
              : null,
          }
        })
      }
      removeStory(project.id)
      toast.success(p.deleted(project.name))
      return true
    } catch (error) {
      toast.error(p.deleteFailed, {
        description: apiErrorMessage(error),
      })
      return false
    }
  }

  return (
    <div className="flex h-dvh w-full overflow-hidden bg-[#f8f9fa] font-sans text-[#111827]">
      <Sidebar activeItem="projects" guideOpen={guideOpen} onOpenGuide={() => setGuideOpen(true)} />

      <main className="app-scrollbar flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto overscroll-y-contain">
        <header className="flex items-start justify-between gap-6 px-10 pb-6 pt-8 max-[1000px]:px-7 max-[760px]:flex-col max-[760px]:gap-4 max-[760px]:px-5 max-[760px]:pb-[18px] max-[760px]:pt-6">
          <div>
            <h1 className="m-0 text-2xl font-bold leading-8 tracking-[-0.6px] text-[#111827] max-[760px]:text-[22px]">
              {p.title}
            </h1>
            <p className="mb-0 mt-1 text-[13px] leading-5 text-[#6b7280] max-[760px]:max-w-[330px]">
              {p.description}
            </p>
          </div>

          <div className="flex shrink-0 flex-wrap items-center gap-3 pt-1 max-[760px]:w-full max-[760px]:justify-between">
            <CreativeCreditsBadge />
            <span className="whitespace-nowrap text-xs leading-4 text-[#4b5563]">
              {projectLimit !== null ? p.count(usedProjectsCount, projectLimit) : p.countUnlimited(usedProjectsCount)}
            </span>
            <button
              aria-disabled={limitReached}
              className="min-h-8 rounded-lg bg-[#39b536] px-[14px] py-1.5 text-xs leading-4 text-white shadow-sm transition-colors hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]"
              onClick={openCreateForm}
              type="button"
            >
              {p.newProject}
            </button>
          </div>
        </header>

        <section
          aria-label={p.listLabel}
          className="flex min-h-0 flex-1 flex-col px-10 pb-10 max-[1000px]:px-7 max-[760px]:px-5 max-[760px]:pb-5"
        >
          {projects.length === 0 ? (
            loadingProjects ? (
              <div className="grid min-h-[320px] flex-1 place-items-center text-xs text-[#6b7280]" role="status">
                <div className="h-24 w-full max-w-[340px] animate-pulse rounded-xl bg-white/70 ring-1 ring-[#e5e7eb]/70" />
              </div>
            ) : (
              <div className="grid min-h-[460px] flex-1 place-items-center rounded-xl border border-dashed border-[#d1d5db] bg-white/40 p-8 text-center max-[760px]:min-h-[360px] max-[760px]:p-6">
              <div className="flex flex-col items-center">
                <span className="mb-4 grid size-10 place-items-center rounded-lg bg-[#f3f4f6] text-[#9ca3af]">
                  <CalendarIcon />
                </span>
                <h2 className="mb-2 mt-0 text-base font-bold leading-6 text-[#111827]">
                  {p.emptyTitle}
                </h2>
                <p className="mb-4 mt-0 text-xs leading-[19.5px] text-[#6b7280]">
                  {p.emptyLine1}
                  <br className="max-[760px]:hidden" /> {p.emptyLine2}
                </p>
                <button
                  className="min-h-[38px] rounded-lg bg-[#39b536] px-4 py-2 text-xs leading-4 text-white shadow-sm transition-colors hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]"
                  onClick={openCreateForm}
                  type="button"
                >
                  {p.createFirst}
                </button>
              </div>
            </div>
            )
          ) : (
            <>
              {limitReached && (
                <p
                  className="mb-4 mt-0 rounded-lg border border-[#b9e3b6] bg-[#f3faf2] px-4 py-2.5 text-xs leading-5 text-[#374151]"
                  role="status"
                >
                  {limitMessage}{' '}
                  <Link className="ml-1 font-bold text-[#39b536] hover:underline" to={upgradePath}>
                    {p.upgrade}
                  </Link>
                </p>
              )}
              <div className="grid grid-cols-[repeat(auto-fill,minmax(230px,1fr))] gap-4">
                {projects.map((project) => (
                  <ProjectCard key={project.id} onDelete={handleDelete} onEdit={openEditForm} project={project} />
                ))}
              </div>
            </>
          )}
        </section>
      </main>
      <FormCreateStory
        isOpen={createFormOpen}
        // key: mỗi dự án / chế độ là một phiên form riêng, điền lại từ dữ liệu đã lưu
        key={editingProject?.id ?? 'create'}
        initialValues={editingProject ? toProjectInput(editingProject) : undefined}
        mode={editingProject ? 'edit' : 'create'}
        onClose={closeForm}
        onContextSuggested={(projectId, context) => {
          const nextSetting = toDashboardSetting(context)
          setProjects((current) => current.map((item) => (
            item.id === projectId ? { ...item, setting: nextSetting } : item
          )))
          setEditingProject((current) => (
            current && current.id === projectId ? { ...current, setting: nextSetting } : current
          ))
        }}
        onSubmit={handleSubmit}
        projectId={editingProject?.id}
      />
      <TutorialPanel open={guideOpen} onClose={() => setGuideOpen(false)} />
    </div>
  )
}

function CalendarIcon() {
  return (
    <svg aria-hidden="true" className="size-5" fill="none" viewBox="0 0 24 24">
      <rect x="4" y="5" width="16" height="15" rx="2" stroke="currentColor" strokeWidth="1.7" />
      <path d="M8 3.5v3M16 3.5v3M4.5 9h15M8 12.5h2M13 12.5h2" stroke="currentColor" strokeLinecap="round" strokeWidth="1.7" />
    </svg>
  )
}

export default Dashboard
