import { useEffect, useRef, useState } from 'react'
import { Sparkles } from 'lucide-react'
import { toast } from 'sonner'
import { patchProject } from '@/features/Dashboard/lib/project-storage'
import type { Project } from '@/features/Dashboard/types/project'
import { saveScripts, type Script } from '@/features/script/lib/script-storage'
import { isApiError } from '@/lib/api'
import {
  scriptAssistantService,
  type AdaptationStrategy,
  type ScriptAssistantState,
  type StoryOutline,
} from '@/services/scriptAssistantService'
import { AssistantMessage } from './AssistantMessage'
import { ChatComposer } from './ChatComposer'
import { MemoryMenu, type MemoryAction } from './MemoryMenu'
import { OutputPanel } from './OutputPanel'
import { UserMessage } from './UserMessage'

type ScriptAssistantWorkspaceProps = {
  project: Project
  onProjectChange: () => void
}

function syncProjectScriptsCache(projectId: string, state: ScriptAssistantState, onProjectChange: () => void) {
  const now = new Date().toISOString()
  const mapped: Script[] = state.scripts.map((ep) => ({
    id: ep.id,
    episode: ep.episode,
    title: ep.title,
    content: ep.content,
    scenes: ep.scenes.map((scene) => ({
      id: scene.id,
      location: scene.title.split('·')[0]?.trim() || scene.title,
      time: scene.title.split('·')[1]?.trim() || '',
      summary: scene.description || scene.lines.map((l) => l.content).slice(0, 2).join(' '),
    })),
    createdAt: now,
    updatedAt: now,
  }))

  saveScripts(projectId, mapped)
  patchProject(projectId, { scriptCount: mapped.length })
  onProjectChange()
}

export function ScriptAssistantWorkspace({ project, onProjectChange }: ScriptAssistantWorkspaceProps) {
  const [state, setState] = useState<ScriptAssistantState | null>(null)
  const [loading, setLoading] = useState(true)
  const [sending, setSending] = useState(false)
  const [savingOutput, setSavingOutput] = useState(false)
  const [connecting, setConnecting] = useState(false)
  const scrollRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    scriptAssistantService
      .getState(project.id)
      .then((data) => {
        if (cancelled) return
        setState(data)
      })
      .catch((error) => {
        if (cancelled) return
        toast.error(isApiError(error) ? error.message : 'Không tải được Trợ lý kịch bản.')
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [project.id])

  useEffect(() => {
    if (scrollRef.current) {
      scrollRef.current.scrollTop = scrollRef.current.scrollHeight
    }
  }, [state?.messages.length, sending])

  async function handleSend(text: string) {
    if (sending) return
    setSending(true)
    try {
      const next = await scriptAssistantService.sendMessage(project.id, text)
      setState(next)
      syncProjectScriptsCache(project.id, next, onProjectChange)
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không gửi được tin nhắn tới Gemini.')
    } finally {
      setSending(false)
    }
  }

  async function handleMemoryAction(action: MemoryAction) {
    if (action === 'reconnect') {
      setConnecting(true)
    }
    try {
      const next = await scriptAssistantService.memoryAction(project.id, action)
      setState(next)
      if (action === 'clearAll') {
        syncProjectScriptsCache(project.id, next, onProjectChange)
      }
      toast.success(
        action === 'reconnect'
          ? 'Đã kết nối lại Trợ lý kịch bản'
          : action === 'clearMessages'
            ? 'Đã xóa lịch sử tin nhắn'
            : action === 'clearSummary'
              ? 'Đã xóa khung tóm tắt và chiến lược'
              : 'Đã đặt lại toàn bộ bộ nhớ trợ lý',
      )
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không thực hiện được thao tác bộ nhớ.')
    } finally {
      setConnecting(false)
    }
  }

  async function handleSaveOutline(outline: StoryOutline) {
    setSavingOutput(true)
    try {
      const next = await scriptAssistantService.updateOutline(project.id, outline)
      setState(next)
      toast.success('Đã lưu khung truyện')
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không lưu được khung truyện.')
    } finally {
      setSavingOutput(false)
    }
  }

  async function handleSaveStrategy(strategy: AdaptationStrategy) {
    setSavingOutput(true)
    try {
      const next = await scriptAssistantService.updateStrategy(project.id, strategy)
      setState(next)
      toast.success('Đã lưu chiến lược chuyển thể')
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không lưu được chiến lược.')
    } finally {
      setSavingOutput(false)
    }
  }

  async function handleSaveEpisodeScript(episodeId: string, payload: { title: string; content: string }) {
    setSavingOutput(true)
    try {
      const next = await scriptAssistantService.updateEpisodeScript(project.id, episodeId, payload)
      setState(next)
      syncProjectScriptsCache(project.id, next, onProjectChange)
      toast.success('Đã lưu kịch bản tập')
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không lưu được kịch bản.')
    } finally {
      setSavingOutput(false)
    }
  }

  async function handleDeleteEpisode(episodeId: string) {
    setSavingOutput(true)
    try {
      const next = await scriptAssistantService.deleteEpisode(project.id, episodeId)
      setState(next)
      syncProjectScriptsCache(project.id, next, onProjectChange)
      toast.success('Đã xóa tập kịch bản')
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không xóa được tập kịch bản.')
    } finally {
      setSavingOutput(false)
    }
  }

  const quota = state?.quota

  return (
    <div className="flex h-[calc(100vh-152px)] min-h-[560px] rounded-xl border border-[#eceef1] bg-white max-[900px]:h-auto max-[900px]:flex-col">
      <section
        aria-label="Trò chuyện với trợ lý"
        className="flex w-[40%] min-w-[380px] flex-col p-6 pr-8 max-[1100px]:min-w-0 max-[900px]:min-h-[520px] max-[900px]:w-full max-[760px]:p-4"
      >
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-[#6b7280]">
          <span className="inline-flex items-center gap-1.5 font-medium text-[#111827]">
            <Sparkles aria-hidden="true" className="size-3.5 text-[#39b536]" />
            Gemini Trợ lý kịch bản
          </span>
          {quota && (
            <span
              className={`rounded-full px-2.5 py-0.5 font-semibold ${
                quota.remaining_ai_chats > 0 ? 'bg-[#eaf7e9] text-[#198c22]' : 'bg-red-50 text-red-600'
              }`}
            >
              Lượt AI Chat: {quota.remaining_ai_chats}/{quota.daily_ai_chats_limit} hôm nay
            </span>
          )}
        </div>

        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto pr-1" ref={scrollRef}>
          {loading ? (
            <p className="py-8 text-center text-sm text-[#9ca3af]">Đang tải hội thoại…</p>
          ) : (
            <>
              <AssistantMessage
                connecting={connecting}
                onStart={
                  (state?.messages.length ?? 0) === 0
                    ? () =>
                        void handleSend(
                          'Hãy đọc truyện và các sự kiện của dự án, sau đó đề xuất Khung truyện, Chiến lược chuyển thể và viết Kịch bản Tập 1 thật cuốn hút.',
                        )
                    : undefined
                }
                text="Xin chào! Tôi là Trợ lý kịch bản Gemini. Hãy bấm Bắt đầu hoặc nhập yêu cầu để tôi xây dựng Khung truyện, Chiến lược chuyển thể và Kịch bản chi tiết cho dự án của bạn."
              />

              {state?.messages.map((msg) =>
                msg.sender === 'user' ? (
                  <UserMessage key={msg.id} text={msg.text} />
                ) : (
                  <AssistantMessage connecting={connecting} key={msg.id} text={msg.text} />
                ),
              )}

              {sending && (
                <AssistantMessage connecting text="Đang phân tích truyện và soạn kịch bản với Gemini…" />
              )}
            </>
          )}
        </div>

        <div className="mt-4">
          <ChatComposer
            disabled={loading || sending}
            onSend={(text) => void handleSend(text)}
            placeholder="Ví dụ: Chia làm 3 tập, mỗi tập 60-75 giây, viết kịch bản tập 1…"
            tools={<MemoryMenu connecting={connecting} onAction={(action) => void handleMemoryAction(action)} />}
          />
          {state && !state.gemini_configured && (
            <p className="mb-0 mt-2 text-[11px] text-amber-600">
              Lưu ý: Backend chưa cấu hình <code>GEMINI_API_KEY</code> trong file <code>.env</code>.
            </p>
          )}
        </div>
      </section>

      <div className="my-6 flex min-w-0 flex-1 flex-col border-l border-[#eceef1] px-10 max-[1100px]:px-6 max-[900px]:my-0 max-[900px]:border-l-0 max-[900px]:border-t max-[900px]:py-6 max-[760px]:px-4">
        <OutputPanel
          onDeleteEpisode={handleDeleteEpisode}
          onSaveEpisodeScript={handleSaveEpisodeScript}
          onSaveOutline={handleSaveOutline}
          onSaveStrategy={handleSaveStrategy}
          outline={state?.outline ?? { logline: '', episodes: [] }}
          project={project}
          saving={savingOutput}
          scripts={state?.scripts ?? []}
          strategy={state?.strategy ?? null}
        />
      </div>
    </div>
  )
}
