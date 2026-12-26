import { useCallback, useEffect, useRef, useState, type CSSProperties } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { useAuth } from '@/auth/useAuth'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { isApiError } from '@/lib/api'
import { publishAiChatQuota } from '@/lib/ai-quota-store'
import { characterService, type ApiProjectAsset, type ImageQuotaSummary } from '@/services/characterService'
import {
  mapApiStoryboardToFrontend,
  storyboardService,
  type ApiAiJob,
  type ApiAiJobStatus,
  type ApiChatModel,
  type ApiFinalVideoRender,
  type ApiVideoModel,
  type VoiceQuotaSummary,
  type VoiceWorkspaceData,
} from '@/services/storyboardService'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'
import { saveCharacters } from '@/features/characters/lib/character-storage'
import { generationTierLabel, loadSelectedTier, saveSelectedTier } from '@/features/characters/lib/generation-usage'
import { useNow } from '@/features/characters/lib/use-now'
import { scriptHeading, loadScripts, saveScripts, type Script } from '@/features/script/lib/script-storage'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { hasScriptContent } from '../lib/build-storyboard'
import { parseDirectorCommand } from '../lib/director-commands'
import { hydrateMessages, pushMessage, resetConversation, updateSession, useDirectorSession } from '../lib/director-session'
import { framesDeadline, pendingShots, shotsMissingFrames } from '../lib/frames'
import { allShots, formatDuration, loadStoryboards, replaceStoryboards, saveStoryboard, totalDuration, updateShot, type ExportSettings, type ShotPatch, type Storyboard, type VideoSettings } from '../lib/storyboard-storage'
import {
  clipsDeadline,
  exportDeadline,
  shotsMissingClips,
  sumShotsVideoCredits,
} from '../lib/clips'
import { linesToRead, voiceDeadline, voiceLines, type VoiceLine } from '../lib/voice'
import { loadVoiceSettings, type VoiceSpeed } from '../lib/voice-settings'
import { remainingStoryboardRuns, STORYBOARD_DAILY_LIMIT } from '../lib/storyboard-usage'
import { useChatSplit } from '../lib/use-chat-split'
import { cn } from '@/lib/utils'
import { DirectorChat } from './DirectorChat'
import { StoryboardPanel, type EpisodeStatus } from './StoryboardPanel'
import { StoryboardToolRail } from './StoryboardToolRail'
import { formatNumber, intlLocale, useT } from '@/i18n'

/** Thanh công cụ dọc (60px + viền) và thanh kéo (1px) – phần chiều rộng không thuộc 2 cột. */
const RESERVED_WIDTH = 62

/** Thời gian giả lập cho các bước chưa nối API (video). */
const REPLY_MS = 700
const POLL_INTERVAL_MS = 2500
const CHAT_MODEL_STORAGE_KEY = 'storytoscene.storyboard.chat_model'

const FALLBACK_CHAT_MODELS: ApiChatModel[] = [
  {
    id: 'gemini-3.1-flash-lite',
    model_code: 'gemini-3.1-flash-lite',
    display_name: 'Gemini 3.1 Flash Lite (Nhanh · 500 lượt/ngày)',
    is_default: true,
    description: 'Phản hồi nhanh, ổn định cho lập phân cảnh và đạo diễn.',
  },
  {
    id: 'gemini-3.5-flash-lite',
    model_code: 'gemini-3.5-flash-lite',
    display_name: 'Gemini 3.5 Flash Lite (Dự phòng · 500 lượt/ngày)',
    is_default: false,
    description: 'Model dự phòng khi model chính bận tạm thời.',
  },
  {
    id: 'gemini-3.6-flash',
    model_code: 'gemini-3.6-flash',
    display_name: 'Gemini 3.6 Flash (Chất lượng cao · 20 lượt/ngày)',
    is_default: false,
    description: 'Phân tích sâu hơn; giới hạn Free Tier 20 lượt/ngày.',
  },
]

function loadSavedChatModel(): string {
  try {
    return window.localStorage.getItem(CHAT_MODEL_STORAGE_KEY) || ''
  } catch {
    return ''
  }
}

function saveSelectedChatModel(code: string): void {
  try {
    if (code) window.localStorage.setItem(CHAT_MODEL_STORAGE_KEY, code)
  } catch {
    // Bỏ qua nếu trình duyệt chặn localStorage
  }
}

type StoryboardWorkspaceProps = {
  projectId: string
  /** storyboard = mục 5 Phân cảnh · frames = mục 6 Khung hình. Cùng một màn hình, khác tab kết quả. */
  mode: 'storyboard' | 'frames' | 'voice' | 'video'
  /** Báo ProjectLayout đọc lại dữ liệu (Sidebar cập nhật trạng thái mục 5, 6). */
  onStoryboardsChange: () => void
}

/**
 * Màn hình chung của mục 5 Phân cảnh và mục 6 Khung hình:
 * thanh công cụ dọc · chat Trợ lý đạo diễn · kết quả của tập đang chọn.
 * - Bảng phân cảnh lưu theo dự án + tập (localStorage); khung hình nằm trong từng cú máy của bảng đó.
 * - Hội thoại, tập đang chọn, tập đang lập nằm trong phiên của dự án (director-session) → chuyển giữa
 *   mục 5 và 6 không mất gì. Tiến trình tạo ảnh suy ra từ thời gian nên tải lại trang vẫn giữ.
 * - Không có dữ liệu mẫu – chỉ có bảng sau khi người dùng bấm lập hoặc nhắn trợ lý.
 */
export function StoryboardWorkspace({ projectId, mode, onStoryboardsChange }: StoryboardWorkspaceProps) {
  const t = useT()
  const dir = t.storyboard.director
  const navigate = useNavigate()
  const { user, refreshCurrentUser } = useAuth()
  const session = useDirectorSession(projectId)
  const [replying, setReplying] = useState(false)
  const [highlight] = useState<{ scriptId: string; shot: number } | null>(null)
  const [confirmRegenerate, setConfirmRegenerate] = useState<string | null>(null)
  const [tier, setTier] = useState<GenerationTierId>(loadSelectedTier)
  const [backendRemainingChats, setBackendRemainingChats] = useState<number | null>(null)
  const [backendDailyAiLimit, setBackendDailyAiLimit] = useState<number | null>(null)
  const [imageQuota, setImageQuota] = useState<ImageQuotaSummary | null>(null)
  const [characterAssets, setCharacterAssets] = useState<ApiProjectAsset[]>([])
  const [charactersLoading, setCharactersLoading] = useState(true)
  const [generatingFrames, setGeneratingFrames] = useState(false)
  const [framesProgress, setFramesProgress] = useState<number | null>(null)
  const [voiceWorkspace, setVoiceWorkspace] = useState<VoiceWorkspaceData | null>(null)
  const [generatingVoices, setGeneratingVoices] = useState(false)
  const [generatingVoiceShots, setGeneratingVoiceShots] = useState<number[]>([])
  const [voicesProgress, setVoicesProgress] = useState<number | null>(null)
  const [activeVoiceJobId, setActiveVoiceJobId] = useState<string | null>(null)
  const [generatingVideos, setGeneratingVideos] = useState(false)
  const [generatingVideoShots, setGeneratingVideoShots] = useState<number[]>([])
  const [videosProgress, setVideosProgress] = useState<number | null>(null)
  const [videoModels, setVideoModels] = useState<ApiVideoModel[]>([])
  const [chatModels, setChatModels] = useState<ApiChatModel[]>(FALLBACK_CHAT_MODELS)
  const [selectedChatModel, setSelectedChatModel] = useState<string>(loadSavedChatModel)
  const [generationErrors, setGenerationErrors] = useState<Record<string, string>>({})
  const [lastFailedAction, setLastFailedAction] = useState<
    { type: 'generate'; scriptId: string } | { type: 'chat'; scriptId: string; text: string } | null
  >(null)
  const [activeFinalExport, setActiveFinalExport] = useState<ApiFinalVideoRender | null>(null)
  const unmountedRef = useRef(false)
  const pollTimersRef = useRef<Set<number>>(new Set())
  const { containerRef: splitRef, width: chatWidth, resizing: chatResizing, handleProps: splitHandleProps } = useChatSplit(RESERVED_WIDTH)
  /** Tăng sau mỗi lần lưu để đọc lại bảng phân cảnh từ bộ nhớ. */
  const [, setVersion] = useState(0)

  useEffect(() => {
    unmountedRef.current = false
    const timers = pollTimersRef.current
    return () => {
      unmountedRef.current = true
      for (const timer of timers) {
        window.clearTimeout(timer)
      }
      timers.clear()
    }
  }, [projectId])

  useEffect(() => {
    let cancelled = false
    storyboardService
      .getWorkspace(projectId)
      .then((data) => {
        if (cancelled) return
        setBackendRemainingChats(data.quota.remaining_ai_chats)
        setBackendDailyAiLimit(data.quota.daily_ai_chats_limit)
        publishAiChatQuota(data.quota)
        if (data.chat_models && data.chat_models.length > 0) {
          setChatModels(data.chat_models)
          const saved = loadSavedChatModel()
          const validSaved = data.chat_models.find((m) => m.model_code === saved)?.model_code
          const defaultModel = data.chat_models.find((m) => m.is_default)?.model_code ?? data.chat_models[0].model_code
          setSelectedChatModel(validSaved || defaultModel)
        } else {
          setSelectedChatModel((prev) => prev || FALLBACK_CHAT_MODELS[0].model_code)
        }
        const existingBoards = loadStoryboards(projectId)
        const existingScripts = loadScripts(projectId)
        const existingScriptsById = new Map(existingScripts.map((s) => [s.id, s]))

        // Đồng bộ danh sách tập & bảng phân cảnh chuẩn theo database (loại bỏ dữ liệu cũ chỉ nằm ở localStorage)
        const projectAspectRatio = data.project_aspect_ratio ?? '16:9'
        const nextBoards: Record<string, Storyboard> = {}
        const syncedScripts: Script[] = data.episodes.map((ep) => {
          const prev = existingScriptsById.get(ep.id)
          if (ep.storyboard) {
            nextBoards[ep.id] = mapApiStoryboardToFrontend(ep.storyboard, projectAspectRatio, existingBoards[ep.id])
          }
          const scenesFromBoard = ep.storyboard?.shots
            ? [...new Map(
                ep.storyboard.shots
                  .filter((s) => s.scene)
                  .map((s) => [
                    s.scene_id,
                    {
                      id: s.scene_id,
                      location: s.scene?.title.split('·')[0]?.trim() || s.scene?.title || '',
                      time: s.scene?.title.split('·')[1]?.trim() || '',
                      summary: s.scene?.description || '',
                    },
                  ]),
              ).values()]
            : []

          return {
            id: ep.id,
            episode: ep.episode_number,
            title: ep.title,
            content: prev?.content ?? (ep.has_script_content ? 'Cảnh 1. Nội dung kịch bản' : ''),
            scenes: prev?.scenes?.length ? prev.scenes : scenesFromBoard,
            createdAt: prev?.createdAt ?? new Date().toISOString(),
            updatedAt: prev?.updatedAt ?? new Date().toISOString(),
          }
        })

        replaceStoryboards(projectId, nextBoards)
        saveScripts(projectId, syncedScripts)
        hydrateMessages(projectId, data.messages)
        setVersion((v) => v + 1)
        onStoryboardsChange()
      })
      .catch(() => {
        // Fallback giữ nguyên dữ liệu local nếu chưa kết nối
      })
    return () => {
      cancelled = true
    }
  }, [projectId])

  const refreshVoiceWorkspace = useCallback((isCancelled?: () => boolean) => {
    storyboardService
      .getVoiceWorkspace(projectId)
      .then((data) => {
        if (!isCancelled?.()) setVoiceWorkspace(data)
      })
      .catch(() => {
        // Bỏ qua nếu chưa tải được voice workspace
      })
  }, [projectId])

  useEffect(() => {
    let cancelled = false
    characterService
      .list(projectId)
      .then((res) => {
        if (cancelled) return
        setCharacterAssets(res.rawAssets)
        setImageQuota(res.quota)
        saveCharacters(projectId, res.characters)
      })
      .catch(() => {
        // Bỏ qua nếu chưa có quota từ backend
      })
      .finally(() => {
        if (!cancelled) setCharactersLoading(false)
      })
    refreshVoiceWorkspace(() => cancelled)
    return () => {
      cancelled = true
    }
  }, [projectId, mode, refreshVoiceWorkspace])

  useEffect(() => {
    let cancelled = false
    storyboardService
      .getVideoModels()
      .then((models) => {
        if (!cancelled) setVideoModels(models)
      })
      .catch(() => {
        // Fallback giữ danh sách mặc định nếu chưa tải được video models
      })
    return () => {
      cancelled = true
    }
  }, [projectId])

  // Đọc trực tiếp từ bộ nhớ mỗi lần render (đúng dự án trên URL)
  const scripts = loadScripts(projectId)
  const storyboards = loadStoryboards(projectId)
  const episode = scripts.find((script) => script.id === session.episodeId) ?? scripts[0]
  const activeEpisodeId = episode?.id ?? null

  useEffect(() => {
    if (!activeEpisodeId) {
      return
    }
    let cancelled = false
    storyboardService
      .getFinalVideoExports(projectId, activeEpisodeId)
      .then((renders) => {
        if (!cancelled) {
          setActiveFinalExport(renders[0] ?? null)
        }
      })
      .catch(() => {
        if (!cancelled) setActiveFinalExport(null)
      })
    return () => {
      cancelled = true
    }
  }, [projectId, activeEpisodeId])

  const resolvedFinalExport = activeEpisodeId ? activeFinalExport : null
  const storyboard = episode ? storyboards[episode.id] : undefined
  const generating = session.generating
  const statusOf = (scriptId: string): EpisodeStatus => (generating[scriptId] ? 'generating' : storyboards[scriptId] ? 'ready' : 'none')
  const status: EpisodeStatus = episode ? statusOf(episode.id) : 'none'
  const remainingRuns = backendRemainingChats ?? user?.ai_quota?.remaining_ai_chats ?? remainingStoryboardRuns()
  const dailyAiLimit = backendDailyAiLimit ?? user?.ai_quota?.daily_ai_chats_limit ?? STORYBOARD_DAILY_LIMIT
  // Đồng hồ chỉ chạy khi có ảnh đang tạo → thẻ chuyển Chờ tạo → Đang tạo → Có ảnh
  const now = useNow(
    Math.max(framesDeadline(storyboard), voiceDeadline(storyboard), clipsDeadline(storyboard), exportDeadline(storyboard)),
  )
  const framesBusy = storyboard ? pendingShots(storyboard, now).length > 0 : false

  // Hẹn giờ KHÔNG hủy khi rời màn hình: kết quả ghi vào bộ nhớ + phiên, màn hình dựng lại vẫn thấy.
  const later = (fn: () => void, ms: number) => window.setTimeout(fn, ms)
  const say = (text: string, tone?: 'error') => pushMessage(projectId, 'assistant', text, tone)
  const selectEpisode = (scriptId: string) => updateSession(projectId, () => ({ episodeId: scriptId }))

  function persistChange() {
    setVersion((value) => value + 1)
    onStoryboardsChange()
  }

  function waitPollInterval(ms = POLL_INTERVAL_MS): Promise<void> {
    return new Promise((resolve) => {
      const timer = window.setTimeout(() => {
        pollTimersRef.current.delete(timer)
        resolve()
      }, ms)
      pollTimersRef.current.add(timer)
    })
  }

  async function pollAiJob<TQuota>(
    jobId: string,
    initialStatus: ApiAiJobStatus,
    onTick: (job: ApiAiJob<TQuota>) => void,
  ): Promise<ApiAiJob<TQuota>> {
    if (initialStatus === 'QUEUED' || initialStatus === 'RUNNING') {
      await waitPollInterval(POLL_INTERVAL_MS)
    }

    while (!unmountedRef.current) {
      const job = await storyboardService.getAiJob<TQuota>(projectId, jobId)
      if (unmountedRef.current) {
        throw new Error('POLL_CANCELLED')
      }
      onTick(job)
      if (job.status === 'COMPLETED' || job.status === 'FAILED') {
        return job
      }
      await waitPollInterval(POLL_INTERVAL_MS)
    }

    throw new Error('POLL_CANCELLED')
  }

  /* ------------------------------ Lập bảng phân cảnh ------------------------------ */

  async function runGeneration(script: Script, modelOverride?: string) {
    const modelToUse = modelOverride || selectedChatModel || undefined
    setGenerationErrors((prev) => {
      if (!(script.id in prev)) return prev
      const next = { ...prev }
      delete next[script.id]
      return next
    })
    setLastFailedAction(null)
    updateSession(projectId, (current) => ({ generating: { ...current.generating, [script.id]: true } }))
    try {
      const res = await storyboardService.generate(projectId, script.id, modelToUse)
      const existing = loadStoryboards(projectId)[script.id]
      const board = mapApiStoryboardToFrontend(res.storyboard, existing?.aspectRatio ?? '16:9', existing)
      saveStoryboard(projectId, board)
      setBackendRemainingChats(res.quota.remaining_ai_chats)
      setBackendDailyAiLimit(res.quota.daily_ai_chats_limit)
      publishAiChatQuota(res.quota)
      persistChange()
      if (res.used_model && modelToUse && res.used_model !== modelToUse) {
        const usedMeta = chatModels.find((m) => m.model_code === res.used_model)
        toast.info(`Đã tự động chuyển sang model dự phòng ${usedMeta?.display_name ?? res.used_model}.`)
      }
      say(
        dir.boardDone(scriptHeading(script), board.scenes.length, allShots(board).length, formatDuration(totalDuration(board))),
      )
      toast.success(dir.boardDoneToast(scriptHeading(script)))
    } catch (error) {
      const msg = isApiError(error) ? error.message : dir.boardFailed
      setGenerationErrors((prev) => ({ ...prev, [script.id]: msg }))
      setLastFailedAction({ type: 'generate', scriptId: script.id })
      say(msg, 'error')
      toast.error(msg)
    } finally {
      updateSession(projectId, (current) => {
        const { [script.id]: _done, ...rest } = current.generating
        return { generating: rest }
      })
    }
  }

  function requestGeneration(script: Script | undefined) {
    if (!script) {
      say(t.storyboard.director.noScripts, 'error')
      return
    }
    if (generating[script.id]) {
      toast.info(dir.boardInProgress(scriptHeading(script)))
      return
    }
    if (!hasScriptContent(script)) {
      say(dir.noContent(scriptHeading(script)), 'error')
      return
    }
    const existing = loadStoryboards(projectId)[script.id]
    if (existing) {
      if (pendingShots(existing).length > 0) {
        toast.info(t.storyboard.director.framesInProgress, { description: t.storyboard.director.framesInProgressHint })
        return
      }
      setConfirmRegenerate(script.id)
      return
    }
    runGeneration(script)
  }

  /* ---------------------------------- Sửa cú máy ---------------------------------- */

  /** Lưu thay đổi từ hộp sửa cú máy / sửa trên dòng. */
  function saveShotFromEditor(shotNumber: number, patch: ShotPatch) {
    if (!episode) return false
    const board = loadStoryboards(projectId)[episode.id]
    const updated = board ? updateShot(board, shotNumber, patch) : null
    if (!updated) {
      toast.error(dir.shotNotFound(shotNumber))
      return false
    }
    if (!saveStoryboard(projectId, updated)) {
      toast.error(t.storyboard.director.shotSaveFailed, { description: t.storyboard.director.shotSaveFailedHint })
      return false
    }
    persistChange()
    void storyboardService
      .updateShot(projectId, episode.id, shotNumber, patch)
      .then((apiBoard) => {
        const latest = loadStoryboards(projectId)[episode.id] ?? updated
        saveStoryboard(projectId, mapApiStoryboardToFrontend(apiBoard, latest.aspectRatio, latest))
        persistChange()
      })
      .catch((error) => {
        if (isApiError(error)) {
          toast.error(error.message)
        }
      })
    toast.success(dir.shotSaved(shotNumber))
    return true
  }

  /* --------------------------------- Khung hình (mục 6) --------------------------------- */

  async function generateFrames(script: Script | undefined, shotNumbers: number[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(dir.noBoardForFrames(scriptHeading(script)))
      return
    }
    if (generatingFrames) {
      toast.info(dir.framesGeneratingToast)
      return
    }
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(dir.noSuchShots(unknown.join(', '), scriptHeading(script), shots.length), 'error')
      return
    }
    if (shotNumbers.length === 0) {
      toast.info(dir.allFramesReady)
      return
    }

    const label = generationTierLabel(tier).toLocaleLowerCase(intlLocale())
    setGeneratingFrames(true)
    setFramesProgress(0)
    say(
      shotNumbers.length === 1
        ? dir.framesStartOne(label, shotNumbers[0])
        : dir.framesStartMany(shotNumbers.length, label, scriptHeading(script)),
    )

    try {
      const dispatched = await storyboardService.generateFrames(projectId, script.id, shotNumbers, tier)
      setFramesProgress(dispatched.progress)

      const finalJob = await pollAiJob<ImageQuotaSummary>(dispatched.job_id, dispatched.status, (job) => {
        setFramesProgress(job.progress)
        if (job.storyboard) {
          const latestBoard = loadStoryboards(projectId)[script.id] ?? board
          const updatedBoard = mapApiStoryboardToFrontend(job.storyboard, latestBoard.aspectRatio, latestBoard)
          saveStoryboard(projectId, updatedBoard)
          persistChange()
        }
        if (job.quota) {
          setImageQuota(job.quota)
        }
      })

      if (finalJob.status === 'FAILED') {
        const msg = finalJob.error_message || dir.framesFailed
        say(msg, 'error')
        toast.error(msg)
        return
      }

      const createdCount = finalJob.result_json?.generated_count ?? 0
      const skippedDueToQuota = finalJob.result_json?.skipped_due_to_quota ?? 0
      const failedCount = finalJob.result_json?.failed_shots?.length ?? 0
      const notes: string[] = []
      if (skippedDueToQuota > 0) {
        notes.push(dir.skippedShotsQuota(skippedDueToQuota))
      }
      if (failedCount > 0) {
        notes.push(dir.failedShots(failedCount))
      }
      const noteText = notes.length > 0 ? ` (${notes.join(', ')})` : ''
      say(dir.framesCreated(createdCount, scriptHeading(script), noteText))
      toast.success(dir.framesCreatedToast(createdCount))
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      const msg = isApiError(error) ? error.message : dir.framesFailed
      say(msg, 'error')
      toast.error(msg)
    } finally {
      setGeneratingFrames(false)
      setFramesProgress(null)
    }
  }

  /** Chọn nhân vật trong khung của một cú máy (từ chi tiết nhân vật ở Khung hình). */
  function saveShotCharacters(shotNumber: number, names: string[]) {
    if (!episode) return false
    const board = loadStoryboards(projectId)[episode.id]
    const updated = board ? updateShot(board, shotNumber, { characters: names }) : null
    if (!updated || !saveStoryboard(projectId, updated)) return false
    persistChange()
    void storyboardService.updateShot(projectId, episode.id, shotNumber, { characters: names })
      .then((apiBoard) => {
        const latest = loadStoryboards(projectId)[episode.id] ?? updated
        saveStoryboard(projectId, mapApiStoryboardToFrontend(apiBoard, latest.aspectRatio, latest))
        persistChange()
      })
      .catch((error) => {
        if (isApiError(error)) toast.error(error.message)
      })
    return true
  }

  /** Chọn lại biến thể khung hình đã tạo cho 1 cú máy (Bước 6). */
  async function selectFrameVariantFor(script: Script | undefined, shotNumber: number, variantId: string) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    try {
      const updatedApiBoard = await storyboardService.selectFrameVariant(projectId, script.id, shotNumber, variantId)
      const mapped = mapApiStoryboardToFrontend(updatedApiBoard, board?.aspectRatio ?? '16:9', board)
      saveStoryboard(projectId, mapped)
      persistChange()
      const targetShot = allShots(mapped).find((s) => s.number === shotNumber)
      const versionIdx = (targetShot?.imageVariants?.findIndex((v) => v.id === variantId) ?? -1) + 1
      toast.success(t.storyboard.frames.variantSelected(shotNumber, versionIdx > 0 ? versionIdx : 1))
    } catch (error) {
      const msg = isApiError(error) ? error.message : t.storyboard.frames.variantSelectFailed
      toast.error(msg)
    }
  }

  /* --------------------------------- Lồng tiếng (mục 7) --------------------------------- */

  async function updateVoiceSetting(payload: {
    speaker_type: 'narrator' | 'character'
    asset_id?: string | null
    speaker_name?: string | null
    tts_voice_id: number
    speed_rate: VoiceSpeed
  }) {
    try {
      const updated = await storyboardService.updateVoiceSetting(projectId, payload)
      setVoiceWorkspace(updated)
      persistChange()
      toast.success(dir.voiceSettingsSaved)
    } catch (error) {
      const msg = isApiError(error) ? error.message : dir.voiceSettingsSaveFailed
      toast.error(msg)
    }
  }

  async function readVoices(script: Script | undefined, lines: VoiceLine[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(dir.noBoardForVoice(scriptHeading(script)))
      return
    }
    if (generatingVoices) {
      toast.info(dir.voiceGeneratingToast)
      return
    }

    const shotNumbers = [...new Set(lines.map((line) => line.shot.number))]
    if (shotNumbers.length === 0) {
      toast.info(dir.noLinesToRead)
      return
    }

    setGeneratingVoices(true)
    setGeneratingVoiceShots(shotNumbers)
    setVoicesProgress(0)
    const totalChars = lines.reduce((sum, line) => sum + line.chars, 0)
    say(
      shotNumbers.length === 1
        ? dir.voiceStartOne(shotNumbers[0], formatNumber(totalChars))
        : dir.voiceStartMany(lines.length, formatNumber(totalChars), scriptHeading(script)),
    )

    try {
      const dispatched = await storyboardService.generateVoices(projectId, script.id, shotNumbers)
      setVoicesProgress(dispatched.progress)
      setActiveVoiceJobId(dispatched.job_id)

      const finalJob = await pollAiJob<VoiceQuotaSummary>(dispatched.job_id, dispatched.status, (job) => {
        setVoicesProgress(job.progress)
        if (job.storyboard) {
          const latestBoard = loadStoryboards(projectId)[script.id] ?? board
          const updatedBoard = mapApiStoryboardToFrontend(job.storyboard, latestBoard.aspectRatio, latestBoard)
          saveStoryboard(projectId, updatedBoard)
          persistChange()
        }
        if (job.quota) {
          setVoiceWorkspace((prev) => (prev ? { ...prev, quota: job.quota! } : prev))
        }
      })

      if (finalJob.status === 'FAILED') {
        const msg = finalJob.error_message || dir.voiceFailed
        say(msg, 'error')
        toast.error(msg)
        return
      }

      const createdCount = finalJob.result_json?.generated_count ?? 0
      const skippedDueToQuota = finalJob.result_json?.skipped_due_to_quota ?? 0
      const skippedUpToDate = finalJob.result_json?.skipped_up_to_date ?? 0
      const failedCount = finalJob.result_json?.failed_shots?.length ?? 0

      if (createdCount === 0 && skippedUpToDate > 0 && failedCount === 0 && skippedDueToQuota === 0) {
        say(dir.allVoicesFresh)
        toast.info(dir.allVoicesFresh)
        return
      }

      const notes: string[] = []
      if (skippedDueToQuota > 0) {
        notes.push(dir.skippedLinesQuota(skippedDueToQuota))
      }
      if (failedCount > 0) {
        notes.push(dir.failedLines(failedCount))
      }
      const noteText = notes.length > 0 ? ` (${notes.join(', ')})` : ''
      say(dir.voiceCreated(createdCount, scriptHeading(script), noteText))
      toast.success(dir.voiceCreatedToast(createdCount))
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      const msg = isApiError(error) ? error.message : dir.voiceFailed
      say(msg, 'error')
      toast.error(msg)
    } finally {
      setGeneratingVoices(false)
      setGeneratingVoiceShots([])
      setVoicesProgress(null)
      setActiveVoiceJobId(null)
    }
  }

  /** Sửa lời đọc → ghi vào cú máy (thoại / lời dẫn) của bảng phân cảnh; giọng cũ tự thành "cần đọc lại". */
  function saveLineText(line: VoiceLine, text: string) {
    if (!episode) return false
    const board = loadStoryboards(projectId)[episode.id]
    const patch = line.kind === 'dialogue' ? { dialogue: text } : { narration: text }
    const updated = board ? updateShot(board, line.shot.number, patch) : null
    if (!updated || !saveStoryboard(projectId, updated)) {
      toast.error(t.storyboard.director.lineSaveFailed)
      return false
    }
    persistChange()
    void storyboardService.updateShot(projectId, episode.id, line.shot.number, patch).catch((error) => {
      if (isApiError(error)) toast.error(error.message)
    })
    toast.success(dir.lineEdited(line.shot.number), line.shot.voice?.[line.kind] ? { description: t.storyboard.director.lineEditedHint } : undefined)
    return true
  }

  /** Đổi người nói của một câu thoại → cập nhật speaker_name & speaker_asset_id ở backend. */
  function saveLineSpeaker(line: VoiceLine, speakerName: string) {
    if (!episode || line.kind !== 'dialogue') return false
    const nextName = speakerName.trim()
    if (!nextName) return false
    const board = loadStoryboards(projectId)[episode.id]
    const updated = board ? updateShot(board, line.shot.number, { character: nextName }) : null
    if (!updated || !saveStoryboard(projectId, updated)) {
      toast.error(t.storyboard.director.lineSaveFailed)
      return false
    }
    persistChange()
    void storyboardService
      .updateShot(projectId, episode.id, line.shot.number, { character: nextName })
      .then(() => refreshVoiceWorkspace())
      .catch((error) => {
        if (isApiError(error)) toast.error(error.message)
      })
    toast.success(dir.lineEdited(line.shot.number))
    return true
  }

  /* ------------------------------------ Video (mục 8) ------------------------------------ */

  async function generateClips(script: Script | undefined, shotNumbers: number[], modelCodeOverride?: string) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(dir.noBoardForVideo(scriptHeading(script)))
      return
    }
    if (generatingVideos) {
      toast.info(dir.videoGeneratingToast)
      return
    }
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(dir.noSuchShots(unknown.join(', '), scriptHeading(script), shots.length), 'error')
      return
    }

    const chosenModelCode =
      modelCodeOverride
      || board.videoSettings?.model
      || videoModels.find((m) => m.is_configured)?.model_code
      || videoModels[0]?.model_code

    const chosenModel =
      videoModels.find((m) => m.model_code === chosenModelCode)
      ?? videoModels.find((m) => m.is_configured)
      ?? videoModels[0]
      ?? null
    const requestedShots = shots.filter((shot) => shotNumbers.includes(shot.number))
    const totalRequiredCredits = sumShotsVideoCredits(
      requestedShots,
      chosenModel,
      user?.wallet?.video_credits_per_shot || 10,
    )
    if (user?.wallet && totalRequiredCredits > 0) {
      const availableCredits =
        user.wallet.available_credits ??
        ((user.wallet.plan_credits ?? 0) + (user.wallet.usable_credits ?? 0))
      if (availableCredits < totalRequiredCredits) {
        const msg = t.storyboard.video.batchCreditsShortage(
          requestedShots.length,
          totalRequiredCredits,
          availableCredits,
          totalRequiredCredits - availableCredits,
        )
        say(msg, 'error')
        toast.error(msg)
        return
      }
    }

    setGeneratingVideos(true)
    setGeneratingVideoShots(shotNumbers)
    setVideosProgress(0)

    try {
      const response = await storyboardService.generateVideos(projectId, script.id, shotNumbers, chosenModelCode)
      const dispatched = response.data
      void refreshCurrentUser().catch(() => undefined)

      if (dispatched.warnings.length > 0) {
        toast.warning(dispatched.warnings[0])
      }

      if (dispatched.already_up_to_date || !dispatched.job_id) {
        say(response.message || dir.allVideosFresh)
        toast.info(dir.allVideosFresh)
        return
      }

      setVideosProgress(dispatched.progress)
      say(response.message)

      const finalJob = await pollAiJob<null>(dispatched.job_id, dispatched.status, (job) => {
        setVideosProgress(job.progress)
        if (job.storyboard) {
          const latestBoard = loadStoryboards(projectId)[script.id] ?? board
          const updatedBoard = mapApiStoryboardToFrontend(job.storyboard, latestBoard.aspectRatio, latestBoard)
          saveStoryboard(projectId, updatedBoard)
          persistChange()
        }
      })

      void refreshCurrentUser().catch(() => undefined)

      if (finalJob.status === 'FAILED') {
        const msg = finalJob.error_message || dir.videoFailed
        say(msg, 'error')
        toast.error(msg)
        return
      }

      const createdCount = finalJob.result_json?.generated_count ?? 0
      const committed = finalJob.result_json?.credits_committed ?? 0
      const refunded = finalJob.result_json?.credits_refunded ?? 0
      const failedCount = finalJob.result_json?.failed_shots?.length ?? 0

      const notes: string[] = []
      if (committed > 0) notes.push(dir.creditsUsed(committed))
      if (refunded > 0) notes.push(dir.creditsRefunded(refunded))
      if (failedCount > 0) notes.push(dir.failedShots(failedCount))
      const noteText = notes.length > 0 ? ` (${notes.join(', ')})` : ''

      say(dir.videosCreated(createdCount, scriptHeading(script), noteText))
      toast.success(dir.videosCreatedToast(createdCount))
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      void refreshCurrentUser().catch(() => undefined)
      const msg = isApiError(error) ? error.message : dir.videoRequestError
      say(msg, 'error')
      toast.error(msg)
    } finally {
      setGeneratingVideos(false)
      setGeneratingVideoShots([])
      setVideosProgress(null)
    }
  }

  /** Chọn lại biến thể video đã tạo cho 1 cú máy. */
  async function selectVideoVariantFor(script: Script | undefined, shotNumber: number, variantId: string) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    try {
      const updatedApiBoard = await storyboardService.selectVideoVariant(projectId, script.id, shotNumber, variantId)
      const mapped = mapApiStoryboardToFrontend(updatedApiBoard, board?.aspectRatio ?? '16:9', board)
      saveStoryboard(projectId, mapped)
      persistChange()
      toast.success(`Đã chọn biến thể video cho cú máy ${shotNumber}.`)
    } catch (error) {
      const msg = isApiError(error) ? error.message : 'Không thể chọn biến thể video.'
      toast.error(msg)
    }
  }

  /** Lưu model / độ dài clip của tập (clip đã tạo giữ nguyên; tạo lại để áp dụng). */
  function saveVideoSettings(settings: VideoSettings) {
    if (!episode) return
    const board = loadStoryboards(projectId)[episode.id]
    if (!board || !saveStoryboard(projectId, { ...board, videoSettings: settings })) {
      toast.error(t.storyboard.director.videoSettingsSaveFailed)
      return
    }
    persistChange()
  }

  async function startExportFor(script: Script | undefined, settings: ExportSettings) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) return
    if (activeFinalExport && (activeFinalExport.render_status === 'PENDING' || activeFinalExport.render_status === 'RENDERING')) {
      toast.info(t.storyboard.director.exportBusy)
      return
    }

    const qualityCode =
      settings.quality === 'Tối đa' ? 'high' : settings.quality === 'Cao' ? 'high' : 'standard'
    const resolutionCode = settings.resolution === '1080p' ? '1080p' : '720p'

    try {
      const res = await storyboardService.startFinalVideoExport(projectId, script.id, {
        aspect: settings.aspect,
        resolution: resolutionCode,
        quality: qualityCode,
      })
      let current = res.data
      setActiveFinalExport(current)
      const totalShots = allShots(board).length
      const readyShots = allShots(board).filter((s) => Boolean(s.clip?.videoUrl)).length
      say(dir.exporting(scriptHeading(script), resolutionCode, settings.aspect, settings.quality, readyShots, totalShots))

      while (!unmountedRef.current && (current.render_status === 'PENDING' || current.render_status === 'RENDERING')) {
        await waitPollInterval(3000)
        if (unmountedRef.current) return
        current = await storyboardService.getFinalVideoExportStatus(projectId, script.id, current.id)
        setActiveFinalExport(current)
      }

      if (current.render_status === 'COMPLETED') {
        persistChange()
        say(dir.exported(scriptHeading(script)))
        toast.success(t.storyboard.director.exportedToast)
      } else if (current.render_status === 'FAILED') {
        const errMsg = current.error_message || t.storyboard.director.exportRequestFailed
        say(errMsg, 'error')
        toast.error(errMsg)
      }
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      const msg = isApiError(error) ? error.message : t.storyboard.director.exportRequestFailed
      say(msg, 'error')
      toast.error(msg)
    }
  }

  /* ------------------------------------- Chat ------------------------------------- */

  function handleSelectChatModel(code: string) {
    setSelectedChatModel(code)
    saveSelectedChatModel(code)
  }

  function cycleNextChatModel(): string | undefined {
    if (chatModels.length < 2) return selectedChatModel || undefined
    const idx = chatModels.findIndex((m) => m.model_code === selectedChatModel)
    const next = chatModels[(idx + 1) % chatModels.length]
    if (!next) return undefined
    handleSelectChatModel(next.model_code)
    toast.info(`Đã chuyển sang model ${next.display_name}`)
    return next.model_code
  }

  async function send(text: string, modelOverride?: string) {
    pushMessage(projectId, 'user', text)
    // Lệnh áp dụng cho tập đang chọn lúc gửi
    const target = episode
    const command = parseDirectorCommand(text)

    if (command.kind === 'generate') {
      requestGeneration(target)
      return
    }
    if (command.kind === 'frames' || command.kind === 'clips' || command.kind === 'export' || command.kind === 'voice') {
      setReplying(true)
      later(() => {
        setReplying(false)
        if (command.kind === 'frames') {
          const board = target ? loadStoryboards(projectId)[target.id] : undefined
          if (command.shotNumber !== undefined) generateFrames(target, [command.shotNumber])
          else if (!board) generateFrames(target, [])
          else {
            const missing = shotsMissingFrames(board)
            if (missing.length > 0) generateFrames(target, missing)
            else say(t.storyboard.director.allFramesBusy)
          }
        } else if (command.kind === 'clips') {
          const board = target ? loadStoryboards(projectId)[target.id] : undefined
          if (command.shotNumber !== undefined) void generateClips(target, [command.shotNumber])
          else if (!board) void generateClips(target, [])
          else {
            const missing = shotsMissingClips(board)
            if (missing.length > 0) void generateClips(target, missing)
            else say(t.storyboard.director.allClipsBusy)
          }
        } else if (command.kind === 'export') {
          say(t.storyboard.director.exportHint)
          if (target && loadStoryboards(projectId)[target.id] && mode !== 'video') navigate(projectPaths.video(projectId))
        } else if (command.kind === 'voice') {
          const board = target ? loadStoryboards(projectId)[target.id] : undefined
          if (!board) readVoices(target, [])
          else {
            const pending = linesToRead(board, loadVoiceSettings(projectId))
            if (pending.length > 0) readVoices(target, pending)
            else say(voiceLines(board).length === 0 ? t.storyboard.director.noVoiceLines : t.storyboard.director.allVoiceBusy)
          }
        }
      }, REPLY_MS)
      return
    }

    if (!target) {
      say(dir.noScriptsToChat, 'error')
      return
    }

    setReplying(true)
    setLastFailedAction(null)
    try {
      const res = await storyboardService.chat(projectId, target.id, text, modelOverride || selectedChatModel || undefined)
      setBackendRemainingChats(res.quota.remaining_ai_chats)
      setBackendDailyAiLimit(res.quota.daily_ai_chats_limit)
      publishAiChatQuota(res.quota)
      const existingBoards = loadStoryboards(projectId)
      for (const ep of res.episodes) {
        if (ep.storyboard) {
          saveStoryboard(projectId, mapApiStoryboardToFrontend(ep.storyboard, existingBoards[ep.id]?.aspectRatio ?? '16:9', existingBoards[ep.id]))
        }
      }
      persistChange()
      if (res.messages.length > 0) {
        hydrateMessages(projectId, res.messages)
      } else {
        say(dir.boardUpdated)
      }
    } catch (error) {
      const msg = isApiError(error) ? error.message : dir.connectFailed
      setLastFailedAction({ type: 'chat', scriptId: target.id, text })
      say(msg, 'error')
      toast.error(msg)
    } finally {
      setReplying(false)
    }
  }

  function retryLastAction(switchModel = false) {
    const nextModel = switchModel ? cycleNextChatModel() : selectedChatModel || undefined
    if (lastFailedAction?.type === 'chat') {
      const targetScript = scripts.find((s) => s.id === lastFailedAction.scriptId) ?? episode
      if (targetScript) {
        void send(lastFailedAction.text, nextModel)
      }
      return
    }
    if (episode) {
      void runGeneration(episode, nextModel)
    }
  }

  const processingLabel = replying
    ? t.storyboard.director.typing
    : episode && generating[episode.id]
      ? dir.listening(scriptHeading(episode))
      : framesBusy
        ? t.storyboard.director.waitFrames
        : null

  const canGenerate = !!episode && status !== 'generating' && hasScriptContent(episode) && remainingRuns > 0
  const regenerateScript = scripts.find((script) => script.id === confirmRegenerate)

  return (
    <div
      className="flex h-[calc(100vh-152px)] min-h-[560px] overflow-hidden rounded-xl border border-[#eceef1] bg-white max-[900px]:h-auto max-[900px]:flex-col"
      ref={splitRef}
      style={{ '--chat-width': `${chatWidth}px` } as CSSProperties}
    >
      <StoryboardToolRail
        activeId={episode?.id ?? null}
        canGenerate={canGenerate}
        onGenerate={() => requestGeneration(episode)}
        onNewChat={() => {
          resetConversation(projectId)
          toast.success(t.storyboard.director.newChatStarted)
        }}
        onSelect={selectEpisode}
        scripts={scripts}
        statusOf={statusOf}
      />

      {/* Cột chat: rộng theo thanh kéo (280–600px); màn hẹp xếp dọc, chiếm hết hàng */}
      <div className="flex w-(--chat-width) min-w-0 shrink-0 max-[900px]:h-[560px] max-[900px]:w-full max-[900px]:border-b max-[900px]:border-[#eceef1] [&>section]:flex-1">
        <DirectorChat
          chatModels={chatModels}
          messages={session.messages}
          onRetryLast={lastFailedAction ? () => retryLastAction(false) : undefined}
          onSelectModel={handleSelectChatModel}
          onSend={(text) => void send(text)}
          onSwitchModelAndRetry={lastFailedAction ? () => retryLastAction(true) : undefined}
          processingLabel={processingLabel}
          selectedModelCode={selectedChatModel || chatModels[0]?.model_code || ''}
        />
      </div>

      {/* Thanh kéo đổi chiều rộng chat ↔ kết quả. Vùng bắt chuột rộng 12px, vạch hiển thị 1px; ẩn khi xếp dọc. */}
      <div
        aria-label={t.storyboard.director.resizeHandle}
        aria-orientation="vertical"
        className="group relative z-10 w-px shrink-0 cursor-col-resize touch-none bg-[#eceef1] outline-none max-[900px]:hidden"
        role="separator"
        tabIndex={0}
        title={t.storyboard.director.resizeHint}
        {...splitHandleProps}
      >
        <span aria-hidden="true" className="absolute inset-y-0 -left-1.5 -right-1.5" />
        <span
          aria-hidden="true"
          className={cn(
            'absolute inset-y-0 left-1/2 w-0.5 -translate-x-1/2 transition-colors duration-150',
            chatResizing ? 'bg-[#39b536]' : 'bg-transparent group-hover:bg-[#39b536]/50 group-focus-visible:bg-[#39b536]',
          )}
        />
        <span
          aria-hidden="true"
          className={cn(
            'absolute left-1/2 top-1/2 h-9 w-1.5 -translate-x-1/2 -translate-y-1/2 rounded-full border border-[#d1d5db] bg-white shadow-sm transition-opacity duration-150',
            chatResizing ? 'opacity-100' : 'opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100',
          )}
        />
      </div>

      <div className="flex min-w-0 flex-1 max-[900px]:min-h-[520px] [&>section]:flex-1">
        <StoryboardPanel
          dailyLimit={dailyAiLimit}
          episode={episode}
          frames={{
            now,
            tier,
            quota: imageQuota,
            characterAssets,
            charactersLoading,
            generating: generatingFrames,
            progress: framesProgress,
            onTierChange: (next) => {
              setTier(next)
              saveSelectedTier(next)
            },
            onCharacterAssetsChange: (nextAssets) => {
              setCharacterAssets(nextAssets)
              refreshVoiceWorkspace()
            },
            onQuotaChange: setImageQuota,
            onGenerateFrames: (shotNumbers) => void generateFrames(episode, shotNumbers),
            onSelectVariant: (shotNumber, variantId) => selectFrameVariantFor(episode, shotNumber, variantId),
            onCharactersChanged: () => {
              persistChange()
              refreshVoiceWorkspace()
            },
            onShotCharactersChange: saveShotCharacters,
          }}
          routeTab={mode === 'storyboard' ? null : mode}
          chatModels={chatModels}
          generationError={episode ? (generationErrors[episode.id] ?? null) : null}
          hasContent={episode ? hasScriptContent(episode) : false}
          highlightedShot={highlight && highlight.scriptId === episode?.id ? highlight.shot : null}
          onEpisodeChange={selectEpisode}
          onGenerate={() => requestGeneration(episode)}
          onSelectChatModel={handleSelectChatModel}
          onSwitchModelAndGenerate={() => {
            if (!episode) return
            const nextCode = cycleNextChatModel()
            void runGeneration(episode, nextCode)
          }}
          selectedChatModel={selectedChatModel || chatModels[0]?.model_code || ''}
          onLeaveRouteTab={() => navigate(projectPaths.storyboard(projectId))}
          onOpenRouteTab={(tab) => navigate(projectPaths[tab](projectId))}
          onSaveShot={saveShotFromEditor}
          projectId={projectId}
          remainingRuns={remainingRuns}
          video={{
            generating: generatingVideos,
            progress: videosProgress,
            generatingShotNumbers: generatingVideoShots,
            videoModels,
            activeExport: resolvedFinalExport,
            onGenerateClips: (shotNumbers, modelCodeOverride) => void generateClips(episode, shotNumbers, modelCodeOverride),
            onSelectVideoVariant: (shotNumber, variantId) => void selectVideoVariantFor(episode, shotNumber, variantId),
            onStartExport: (settings) => void startExportFor(episode, settings),
            onVideoSettingsChange: saveVideoSettings,
          }}
          voice={{
            workspace: voiceWorkspace,
            generating: generatingVoices,
            generatingShotNumbers: generatingVoiceShots,
            progress: voicesProgress,
            activeJobId: activeVoiceJobId,
            onRead: (lines) => void readVoices(episode, lines),
            onSaveLineText: saveLineText,
            onChangeLineSpeaker: saveLineSpeaker,
            onUpdateSetting: updateVoiceSetting,
          }}
          scripts={scripts}
          status={status}
          storyboard={storyboard}
        />
      </div>

      <ConfirmDeleteDialog
        confirmLabel={t.storyboard.director.regenerate}
        description={t.storyboard.director.regenerateBody}
        onCancel={() => setConfirmRegenerate(null)}
        onConfirm={() => {
          setConfirmRegenerate(null)
          if (regenerateScript) runGeneration(regenerateScript)
        }}
        open={regenerateScript !== undefined}
        title={regenerateScript ? dir.regenerateTitle(scriptHeading(regenerateScript)) : dir.regenerateTitleGeneric}
      />
    </div>
  )
}
