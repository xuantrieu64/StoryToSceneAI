import { api } from "@/lib/api";
import { getToken } from "@/lib/auth-token";
import type {
    CreateProjectPayload,
    CreateVisualStylePayload,
    DeleteProjectResponse,
    Project,
    ProjectEnvelope,
    ProjectListEnvelope,
    ProjectListResponse,
    UpdateProjectPayload,
} from "@/types/project";

function requireAccessToken(): void {
    if (!getToken()) {
        throw new Error("Vui lòng đăng nhập để quản lý dự án.");
    }
}

export const projectService = {
    async list(): Promise<ProjectListResponse> {
        requireAccessToken();
        const { data } = await api.get<ProjectListEnvelope>('/projects', {
            params: { per_page: 100 },
        });

        return {
            projects: data.data,
            meta: data.meta,
            quota: null,
        };
    },

    async create(payload: CreateProjectPayload): Promise<Project> {
        requireAccessToken();
        const { data } = await api.post<ProjectEnvelope>('/projects', payload);
        return data.data;
    },

    async update(id: number | string, payload: UpdateProjectPayload): Promise<Project> {
        requireAccessToken();
        const { data } = await api.patch<ProjectEnvelope>(`/projects/${encodeURIComponent(String(id))}`, payload);
        return data.data;
    },

    async delete(id: number | string): Promise<DeleteProjectResponse> {
        requireAccessToken();
        const { data } = await api.delete<DeleteProjectResponse>(`/projects/${encodeURIComponent(String(id))}`);
        return data;
    }
}

export async function createVisualStyle(
    payload: CreateVisualStylePayload,
) {
    const formData = new FormData()

    formData.append('name', payload.name)
    formData.append('description', payload.description ?? '')
    formData.append('image', payload.image)

    const response = await api.post('/visual-styles', formData)

    return response.data
}

