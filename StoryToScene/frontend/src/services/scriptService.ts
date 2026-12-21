import { api } from '@/lib/api'
import type { Script } from '@/features/script/lib/script-storage'
import type { ScriptBlock } from '@/features/script/lib/script-blocks'

export const scriptService = {
  async list(projectId: string | number): Promise<Script[]> {
    const { data } = await api.get<{ data: Script[] }>(
      `/projects/${encodeURIComponent(String(projectId))}/scripts`,
    )
    return data.data
  },

  async get(projectId: string | number, episodeId: string | number): Promise<Script> {
    const { data } = await api.get<{ data: Script }>(
      `/projects/${encodeURIComponent(String(projectId))}/scripts/${encodeURIComponent(String(episodeId))}`,
    )
    return data.data
  },

  async update(
    projectId: string | number,
    episodeId: string | number,
    payload: { title?: string; content?: string; blocks?: ScriptBlock[] },
  ): Promise<Script> {
    const { data } = await api.put<{ message: string; data: Script }>(
      `/projects/${encodeURIComponent(String(projectId))}/scripts/${encodeURIComponent(String(episodeId))}`,
      payload,
    )
    return data.data
  },

  async create(
    projectId: string | number,
    payload: { episode_number: number; title: string; content?: string },
  ): Promise<Script> {
    const { data } = await api.post<{ message: string; data: Script }>(
      `/projects/${encodeURIComponent(String(projectId))}/scripts`,
      payload,
    )
    return data.data
  },

  async bulkCreate(projectId: string | number, titles: string[]): Promise<Script[]> {
    const { data } = await api.post<{ message: string; data: Script[] }>(
      `/projects/${encodeURIComponent(String(projectId))}/scripts/bulk`,
      { titles },
    )
    return data.data
  },

  async delete(projectId: string | number, episodeId: string | number): Promise<void> {
    await api.delete(
      `/projects/${encodeURIComponent(String(projectId))}/scripts/${encodeURIComponent(String(episodeId))}`,
    )
  },

  async bulkDelete(projectId: string | number, episodeIds: Array<string | number>): Promise<void> {
    const numericIds = episodeIds.map((id) => Number(id)).filter((id) => Number.isInteger(id) && id > 0)
    if (numericIds.length === 0) return
    await api.post(
      `/projects/${encodeURIComponent(String(projectId))}/scripts/bulk-delete`,
      { episode_ids: numericIds },
    )
  },
}
