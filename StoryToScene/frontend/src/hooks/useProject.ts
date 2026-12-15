import { projectService } from "@/services/projectService"
import { useQuery } from "@tanstack/react-query"
import { findProject } from "@/features/Dashboard/lib/project-storage"
import { toDashboardProject } from "@/features/Dashboard/lib/project-api"

export const projectKeys = {
  all: ['projects'] as const,

  detail: (id: string | undefined) =>
    [...projectKeys.all, 'detail', id] as const,
}

export function useProject(id: string | undefined) {
  const query = useQuery({
    queryKey: projectKeys.detail(id),
    queryFn: async () => {
      const { project } = await projectService.getProjectById(id!)
      return toDashboardProject(project, findProject(String(id)) ?? undefined)
    },
    enabled: Boolean(id),
  })

  return {
    project: query.data,
    isLoading: query.isLoading,
    isError: query.isError,
    error: query.error,
    reloadProject: query.refetch,
  }
}