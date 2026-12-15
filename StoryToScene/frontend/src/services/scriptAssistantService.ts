import { api } from '@/lib/api'

export type AssistantChatMessage = {
  id: string
  sender: 'user' | 'assistant'
  text: string
  structured_data?: Record<string, unknown> | null
  created_at: string | null
}

export type OutlineEpisode = {
  id?: string
  episode_number: number
  title: string
  plot_twist: string | null
  cliffhanger: string | null
}

export type StoryOutline = {
  logline: string
  episodes: OutlineEpisode[]
}

export type AdaptationStrategy = {
  target_episode_count: number | null
  episode_min_seconds: number | null
  episode_max_seconds: number | null
  pacing: string | null
  narrative_voice: string | null
  retained_elements: string | null
}

export type AssistantScriptLine = {
  id: string
  line_order: number
  line_type: 'action' | 'dialogue' | 'narration'
  speaker_name: string | null
  delivery: string | null
  content: string
}

export type AssistantScriptScene = {
  id: string
  scene_order: number
  title: string
  description: string | null
  lines: AssistantScriptLine[]
}

export type AssistantEpisodeScript = {
  id: string
  episode: number
  title: string
  plot_twist: string | null
  cliffhanger: string | null
  script_version_id: number | null
  content: string
  scenes: AssistantScriptScene[]
}

export type AiChatQuota = {
  plan_code: string
  plan_name: string
  daily_ai_chats_limit: number
  used_ai_chats: number
  remaining_ai_chats: number
}

export type ScriptAssistantState = {
  conversation: { id: string; assistant_type: string }
  messages: AssistantChatMessage[]
  outline: StoryOutline
  strategy: AdaptationStrategy | null
  scripts: AssistantEpisodeScript[]
  quota: AiChatQuota
  gemini_configured: boolean
}

export type MemoryAction = 'reconnect' | 'clearMessages' | 'clearSummary' | 'clearAll'

export const scriptAssistantService = {
  async getState(projectId: string | number): Promise<ScriptAssistantState> {
    const { data } = await api.get<{ data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant`,
    )
    return data.data
  },

  async sendMessage(projectId: string | number, message: string): Promise<ScriptAssistantState> {
    const { data } = await api.post<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/messages`,
      { message },
      { timeout: 65_000 },
    )
    return data.data
  },

  async updateOutline(projectId: string | number, outline: StoryOutline): Promise<ScriptAssistantState> {
    const { data } = await api.put<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/outline`,
      outline,
    )
    return data.data
  },

  async updateStrategy(projectId: string | number, strategy: AdaptationStrategy): Promise<ScriptAssistantState> {
    const { data } = await api.put<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/strategy`,
      strategy,
    )
    return data.data
  },

  async updateEpisodeScript(
    projectId: string | number,
    episodeId: string | number,
    payload: { title?: string; content?: string },
  ): Promise<ScriptAssistantState> {
    const { data } = await api.put<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/episodes/${encodeURIComponent(String(episodeId))}`,
      payload,
    )
    return data.data
  },

  async deleteEpisode(projectId: string | number, episodeId: string | number): Promise<ScriptAssistantState> {
    const { data } = await api.delete<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/episodes/${encodeURIComponent(String(episodeId))}`,
    )
    return data.data
  },

  async memoryAction(projectId: string | number, action: MemoryAction): Promise<ScriptAssistantState> {
    const { data } = await api.post<{ message: string; data: ScriptAssistantState }>(
      `/projects/${encodeURIComponent(String(projectId))}/script-assistant/memory`,
      { action },
    )
    return data.data
  },
}
