import { api } from "@/lib/api";
import type { CreateProjectPayload, DeleteProjectResponse, ProjectListResponse, ProjectResponse, UpdateProjectPayload } from "@/types/project";


export const projectService = {
    list(): Promise<ProjectListResponse> {
        return api.get<ProjectListResponse>('/projects').then((response) => response.data)
    },

    create(payload: CreateProjectPayload): Promise<ProjectResponse> {
        return api.post<ProjectResponse>('/projects', payload).then((response) => response.data)
    },

    update(id: number, payload: UpdateProjectPayload): Promise<ProjectResponse> {
        return api.patch<ProjectResponse>(`/projects/${id}`, payload).then((response) => response.data)
    },

    delete(id: number): Promise<DeleteProjectResponse> {
        return api.delete<DeleteProjectResponse>(`/projects/${id}`).then((response) => response.data)
    }
}