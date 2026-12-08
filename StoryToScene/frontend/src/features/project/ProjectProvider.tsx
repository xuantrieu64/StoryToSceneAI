import { isApiError } from "@/lib/api"
import { projectService } from "@/services/projectService"
import type { Project, ProjectQuota } from "@/types/project"
import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react"


type ProjectContextValue = {
    projects: Project[]
    quota: ProjectQuota | null
    loading: boolean
    error: string | null
    reload: () => Promise<void>
    upsertLocal: (p: Project) => void
    removeLocal: (id: number) => void
}

const ProjectContext = createContext<ProjectContextValue | null>(null)

export function ProjectProvider({ children }: { children: ReactNode }) {
    const [projects, setProjects] = useState<Project[]>([])
    const [quota, setQuota] = useState<ProjectQuota | null>(null)
    const [loading, setLoading] = useState(true)
    const [error, setError] = useState<string | null>(null)

    const reload = useCallback(async () => {
        setLoading(true)
        setError(null)

        try {
            const result = await projectService.list()
            setProjects(result.projects)
            setQuota(result.quota)
        } catch (err) {
            setError(isApiError(err) ? err.message : 'Không tải được danh sách dự án.')
        } finally {
            setLoading(false)
        }
    }, [])

    useEffect(() => { void reload() }, [reload])

    const upsertLocal = useCallback((p: Project) => {
        setProjects((prev) => {
            const idx = prev.findIndex((x) => x.id === p.id)
            if (idx === -1) return [p, ...prev]
            const next = [...prev]; next[idx] = p; return next
        })
    }, [])

    const removeLocal = useCallback((id: number) => {
        setProjects((prev) => prev.filter((p) => p.id !== id))
        setQuota((q) => q ? {
            ...q, used_active_projects: Math.max(0, q.used_active_projects - 1),
            remaining_active_projects: q.max_active_projects === null ? null : q.remaining_active_projects! + 1
        } : q)
    }, [])

    return (
        <ProjectContext.Provider value={{ projects, quota, loading, error, reload, upsertLocal, removeLocal }}>
            {children}
        </ProjectContext.Provider>
    )
}

export function useProjects(): ProjectContextValue {
    const ctx = useContext(ProjectContext)
    if (!ctx) throw new Error('useProjects phải dùng trong ProjectProvider.')
    return ctx
}
