import { getT } from "@/i18n";
import { api } from "@/lib/api";
import { getToken } from "@/lib/auth-token";
import type {
    CreateProjectPayload,
    CreateStorytellingStylePayload,
    CreateVisualStylePayload,
    DeleteProjectResponse,
    Project,
    ProjectDetailResponse,
    ProjectEnvelope,
    ProjectListEnvelope,
    ProjectListResponse,
    StorytellingStyle,
    StorytellingStyleResponse,
    SuggestContextResponse,
    UpdateProjectPayload,
    VisualStyle,
    VisualStyleResponse,
} from "@/types/project";

function requireAccessToken(): void {
    if (!getToken()) {
        throw new Error(getT().dashboard.page.loginRequired);
    }
}

export const projectService = {
    async getVisualStyles(): Promise<VisualStyle[]> {
        requireAccessToken();
        const { data } = await api.get<VisualStyleResponse>('/visual-styles');
        const styles = data.visual_styles ?? data.visual_style;

        if (!styles) {
            throw new Error(getT().dashboard.page.visualStylesMissing);
        }

        return styles;
    },

    async getStorytellingStyles(): Promise<StorytellingStyle[]> {
        requireAccessToken();
        const { data } = await api.get<StorytellingStyleResponse>('/storytelling-styles');

        if (!Array.isArray(data.storytelling_styles)) {
            throw new Error(getT().dashboard.page.storytellingStylesMissing);
        }

        return data.storytelling_styles;
    },

    async list(): Promise<ProjectListResponse> {
        requireAccessToken();
        const { data } = await api.get<ProjectListEnvelope>('/projects', {
            params: { per_page: 100 },
        });

        return {
            projects: data.data,
            meta: data.meta,
            quota: data.quota ?? null,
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
    },

    async getProjectById(id: number | string): Promise<ProjectDetailResponse> {
        const { data } = await api.get<ProjectDetailResponse>(`/projects/${encodeURIComponent(String(id))}`);
        return data;
    },

    async suggestContext(id: number | string): Promise<SuggestContextResponse> {
        requireAccessToken();
        const { data } = await api.post<SuggestContextResponse>(
            `/projects/${encodeURIComponent(String(id))}/context/suggest`
        );
        return data;
    },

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
export async function createStorytellingStyle(payload: CreateStorytellingStylePayload) {
    const formData = new FormData()

    formData.append('name', payload.name)
    formData.append('description', payload.description ?? '')
    formData.append('narration_prompt', payload.narration_prompt)
    formData.append('image', payload.image)

    const response = await api.post('/storytelling-styles', formData)

    return response.data
}
