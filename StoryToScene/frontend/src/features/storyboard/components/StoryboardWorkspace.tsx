import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { isApiError } from '@/lib/api'
import { publishAiChatQuota } from '@/lib/ai-quota-store'
import { characterService, type ApiProjectAsset, type ImageQuotaSummary } from '@/services/characterService'
import {
  mapApiStoryboardToFrontend,
  storyboardService,
  type ApiAiJob,
  type ApiAiJobStatus,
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
import { pushMessage, resetConversation, updateSession, useDirectorSession } from '../lib/director-session'
import { framesDeadline, hasFrameImage, pendingShots, shotsMissingFrames } from '../lib/frames'
import { allShots, formatDuration, loadStoryboards, replaceStoryboards, saveStoryboard, totalDuration, updateShot, type ExportSettings, type ShotPatch, type Storyboard, type VideoSettings } from '../lib/storyboard-storage'
import {
  clipStats,
  clipStatus,
  clipsDeadline,
  consumeVideoCredits,
  defaultExportSettings,
  defaultVideoSettings,
  exportDeadline,
  exportStatus,
  queueClips,
  shotsMissingClips,
  startExport,
  VIDEO_DAILY_LIMIT,
  videoModelById,
} from '../lib/clips'
import { linesToRead, voiceDeadline, voiceLines, type VoiceLine } from '../lib/voice'
import { loadVoiceSettings, type VoiceSpeed } from '../lib/voice-settings'
import { remainingStoryboardRuns } from '../lib/storyboard-usage'
import { useChatSplit } from '../lib/use-chat-split'
import { cn } from '@/lib/utils'
import { DirectorChat } from './DirectorChat'
import { StoryboardPanel, type EpisodeStatus } from './StoryboardPanel'
import { StoryboardToolRail } from './StoryboardToolRail'

/** Thanh công cụ dọc (60px + viền) và thanh kéo (1px) – phần chiều rộng không thuộc 2 cột. */
const RESERVED_WIDTH = 62

/** Thời gian giả lập cho các bước chưa nối API (video). */
const REPLY_MS = 700
const POLL_INTERVAL_MS = 2500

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
  const navigate = useNavigate()
  const session = useDirectorSession(projectId)
  const [replying, setReplying] = useState(false)
  const [highlight] = useState<{ scriptId: string; shot: number } | null>(null)
  const [confirmRegenerate, setConfirmRegenerate] = useState<string | null>(null)
  const [tier, setTier] = useState<GenerationTierId>(loadSelectedTier)
  const [backendRemainingChats, setBackendRemainingChats] = useState<number | null>(null)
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
        publishAiChatQuota(data.quota)
        const existingBoards = loadStoryboards(projectId)
        const existingScripts = loadScripts(projectId)
        const existingScriptsById = new Map(existingScripts.map((s) => [s.id, s]))

        // Đồng bộ danh sách tập & bảng phân cảnh chuẩn theo database (loại bỏ dữ liệu cũ chỉ nằm ở localStorage)
        const nextBoards: Record<string, Storyboard> = {}
        const syncedScripts: Script[] = data.episodes.map((ep) => {
          const prev = existingScriptsById.get(ep.id)
          if (ep.storyboard) {
            nextBoards[ep.id] = mapApiStoryboardToFrontend(ep.storyboard, prev?.scenes ? '16:9' : '16:9', existingBoards[ep.id])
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
        setVersion((v) => v + 1)
      })
      .catch(() => {
        // Fallback giữ nguyên dữ liệu local nếu chưa kết nối
      })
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
    storyboardService
      .getVoiceWorkspace(projectId)
      .then((data) => {
        if (!cancelled) setVoiceWorkspace(data)
      })
      .catch(() => {
        // Bỏ qua nếu chưa tải được voice workspace
      })
    return () => {
      cancelled = true
    }
  }, [projectId])

  // Đọc trực tiếp từ bộ nhớ mỗi lần render (đúng dự án trên URL)
  const scripts = loadScripts(projectId)
  const storyboards = loadStoryboards(projectId)
  const episode = scripts.find((script) => script.id === session.episodeId) ?? scripts[0]
  const storyboard = episode ? storyboards[episode.id] : undefined
  const generating = session.generating
  const statusOf = (scriptId: string): EpisodeStatus => (generating[scriptId] ? 'generating' : storyboards[scriptId] ? 'ready' : 'none')
  const status: EpisodeStatus = episode ? statusOf(episode.id) : 'none'
  const remainingRuns = backendRemainingChats ?? remainingStoryboardRuns()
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

  async function runGeneration(script: Script) {
    updateSession(projectId, (current) => ({ generating: { ...current.generating, [script.id]: true } }))
    try {
      const res = await storyboardService.generate(projectId, script.id)
      const existing = loadStoryboards(projectId)[script.id]
      const board = mapApiStoryboardToFrontend(res.storyboard, existing?.aspectRatio ?? '16:9', existing)
      saveStoryboard(projectId, board)
      setBackendRemainingChats(res.quota.remaining_ai_chats)
      publishAiChatQuota(res.quota)
      persistChange()
      say(
        `Xong bảng phân cảnh ${scriptHeading(script)}: ${board.scenes.length} cảnh, ${allShots(board).length} cú máy, khoảng ${formatDuration(totalDuration(board))}. Muốn sửa cú máy nào thì nhắn Trợ lý đạo diễn; muốn có hình thì sang Khung hình.`,
      )
      toast.success(`Đã lập bảng phân cảnh ${scriptHeading(script)}`)
    } catch (error) {
      const msg = isApiError(error) ? error.message : 'Không thể lập bảng phân cảnh bằng Gemini.'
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
      say('Dự án chưa có tập kịch bản nào. Hãy tạo tập ở màn hình Kịch bản trước nhé.', 'error')
      return
    }
    if (generating[script.id]) {
      toast.info(`${scriptHeading(script)} đang được lập phân cảnh`)
      return
    }
    if (!hasScriptContent(script)) {
      say(`${scriptHeading(script)} chưa có nội dung kịch bản nên mình chưa chia cảnh được.`, 'error')
      return
    }
    const existing = loadStoryboards(projectId)[script.id]
    if (existing) {
      if (pendingShots(existing).length > 0) {
        toast.info('Đang tạo khung hình cho tập này', { description: 'Chờ tạo ảnh xong rồi hãy lập lại bảng phân cảnh.' })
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
      toast.error(`Không tìm thấy cú máy ${shotNumber}`)
      return false
    }
    if (!saveStoryboard(projectId, updated)) {
      toast.error('Không lưu được cú máy', { description: 'Bộ nhớ trình duyệt có thể đã đầy – thử ảnh nhỏ hơn hoặc bỏ bớt ảnh.' })
      return false
    }
    persistChange()
    void storyboardService.updateShot(projectId, episode.id, shotNumber, patch).catch((error) => {
      if (isApiError(error)) {
        toast.error(error.message)
      }
    })
    toast.success(`Đã lưu cú máy ${shotNumber}`)
    return true
  }

  /* --------------------------------- Khung hình (mục 6) --------------------------------- */

  async function generateFrames(script: Script | undefined, shotNumbers: number[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(`${scriptHeading(script)} chưa có bảng phân cảnh nên chưa có cú máy để tạo ảnh. Lập bảng phân cảnh trước nhé.`)
      return
    }
    if (generatingFrames) {
      toast.info('Đang tạo khung hình bằng Cloudflare AI…')
      return
    }
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(`Không có cú máy ${unknown.join(', ')}. ${scriptHeading(script)} có ${shots.length} cú máy.`, 'error')
      return
    }
    if (shotNumbers.length === 0) {
      toast.info('Mọi cú máy đã có khung hình.')
      return
    }

    const label = generationTierLabel(tier).toLocaleLowerCase('vi')
    setGeneratingFrames(true)
    setFramesProgress(0)
    say(
      shotNumbers.length === 1
        ? `Đang tạo khung hình ${label} bằng Cloudflare AI cho cú máy ${shotNumbers[0]}…`
        : `Đang tạo ${shotNumbers.length} khung hình ${label} bằng Cloudflare AI cho ${scriptHeading(script)}…`,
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
        const msg = finalJob.error_message || 'Không thể tạo khung hình bằng Cloudflare AI.'
        say(msg, 'error')
        toast.error(msg)
        return
      }

      const createdCount = finalJob.result_json?.generated_count ?? 0
      const skippedDueToQuota = finalJob.result_json?.skipped_due_to_quota ?? 0
      const failedCount = finalJob.result_json?.failed_shots?.length ?? 0
      const notes: string[] = []
      if (skippedDueToQuota > 0) {
        notes.push(`${skippedDueToQuota} cú máy bỏ qua do hết lượt hôm nay`)
      }
      if (failedCount > 0) {
        notes.push(`${failedCount} cú máy lỗi`)
      }
      const noteText = notes.length > 0 ? ` (${notes.join(', ')})` : ''
      say(`Đã tạo xong ${createdCount} khung hình cho ${scriptHeading(script)} và lưu lên Cloudinary.${noteText}`)
      toast.success(`Đã tạo ${createdCount} khung hình`)
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      const msg = isApiError(error) ? error.message : 'Không thể tạo khung hình bằng Cloudflare AI.'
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
    return true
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
      toast.success('Đã lưu thiết lập giọng đọc')
    } catch (error) {
      const msg = isApiError(error) ? error.message : 'Không lưu được thiết lập giọng đọc'
      toast.error(msg)
    }
  }

  async function readVoices(script: Script | undefined, lines: VoiceLine[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(`${scriptHeading(script)} chưa có bảng phân cảnh nên chưa có câu thoại để lồng tiếng. Lập bảng phân cảnh trước nhé.`)
      return
    }
    if (generatingVoices) {
      toast.info('Đang lồng tiếng bằng Resona…')
      return
    }

    const shotNumbers = [...new Set(lines.map((line) => line.shot.number))]
    if (shotNumbers.length === 0) {
      toast.info('Không có câu thoại nào cần đọc')
      return
    }

    setGeneratingVoices(true)
    setGeneratingVoiceShots(shotNumbers)
    setVoicesProgress(0)
    const totalChars = lines.reduce((sum, line) => sum + line.chars, 0)
    say(
      shotNumbers.length === 1
        ? `Đang tạo giọng đọc Resona cho cú máy ${shotNumbers[0]} (${totalChars.toLocaleString('vi-VN')} ký tự)…`
        : `Đang lồng tiếng ${lines.length} câu (${totalChars.toLocaleString('vi-VN')} ký tự) bằng Resona cho ${scriptHeading(script)}…`,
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
        const msg = finalJob.error_message || 'Không thể tạo giọng đọc bằng Resona.'
        say(msg, 'error')
        toast.error(msg)
        return
      }

      const createdCount = finalJob.result_json?.generated_count ?? 0
      const skippedDueToQuota = finalJob.result_json?.skipped_due_to_quota ?? 0
      const skippedUpToDate = finalJob.result_json?.skipped_up_to_date ?? 0
      const failedCount = finalJob.result_json?.failed_shots?.length ?? 0

      if (createdCount === 0 && skippedUpToDate > 0 && failedCount === 0 && skippedDueToQuota === 0) {
        say('Tất cả câu thoại đã có giọng đọc mới nhất.')
        toast.info('Tất cả câu thoại đã có giọng đọc mới nhất')
        return
      }

      const notes: string[] = []
      if (skippedDueToQuota > 0) {
        notes.push(`${skippedDueToQuota} câu bỏ qua do không đủ ký tự trong chu kỳ`)
      }
      if (failedCount > 0) {
        notes.push(`${failedCount} câu lỗi`)
      }
      const noteText = notes.length > 0 ? ` (${notes.join(', ')})` : ''
      say(`Đã tạo xong ${createdCount} đoạn giọng đọc cho ${scriptHeading(script)} và lưu lên Cloudinary.${noteText}`)
      toast.success(`Đã tạo ${createdCount} đoạn giọng đọc`)
    } catch (error) {
      if (error instanceof Error && error.message === 'POLL_CANCELLED') {
        return
      }
      const msg = isApiError(error) ? error.message : 'Không thể tạo giọng đọc bằng Resona.'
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
      toast.error('Không lưu được lời đọc')
      return false
    }
    persistChange()
    void storyboardService.updateShot(projectId, episode.id, line.shot.number, patch).catch((error) => {
      if (isApiError(error)) toast.error(error.message)
    })
    toast.success(`Đã sửa lời ở cú máy ${line.shot.number}`, line.shot.voice?.[line.kind] ? { description: 'Giọng cũ cần đọc lại.' } : undefined)
    return true
  }

  /* ------------------------------------ Video (mục 8) ------------------------------------ */

  function generateClips(script: Script | undefined, shotNumbers: number[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(`${scriptHeading(script)} chưa có bảng phân cảnh nên chưa có cú máy để dựng video. Lập bảng phân cảnh trước nhé.`)
      return
    }
    const startAt = Date.now()
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(`Không có cú máy ${unknown.join(', ')}. ${scriptHeading(script)} có ${shots.length} cú máy.`, 'error')
      return
    }
    const targets = shotNumbers.filter((number) => {
      const status = clipStatus(shots.find((shot) => shot.number === number)!, startAt)
      return status !== 'queued' && status !== 'generating'
    })
    if (targets.length === 0) {
      toast.info('Các cú máy này đang được tạo video')
      return
    }
    const resolution = defaultExportSettings(board).resolution
    const videoSettings = defaultVideoSettings(board)
    const model = videoModelById(videoSettings.model)
    // Clip lỗi đã trừ lượt ở lần trước → thử lại không tính lượt
    const retries = targets.filter((number) => clipStatus(shots.find((shot) => shot.number === number)!, startAt) === 'failed')
    const fresh = targets.filter((number) => !retries.includes(number))
    let granted = 0
    while (granted < fresh.length && consumeVideoCredits(model.credits)) granted += 1
    if (granted === 0 && retries.length === 0) {
      say(`Hôm nay đã hết lượt tạo video (${VIDEO_DAILY_LIMIT} lượt/ngày; model ${model.label} dùng ${model.credits} lượt mỗi clip). Thử model nhẹ hơn hoặc quay lại vào ngày mai.`, 'error')
      toast.error('Hết lượt tạo video hôm nay')
      return
    }
    const allowed = new Set([...retries, ...fresh.slice(0, granted)])
    const batch = targets.filter((number) => allowed.has(number))
    const queued = queueClips(board, batch, resolution, videoSettings, startAt)
    if (!saveStoryboard(projectId, queued)) {
      toast.error('Không lưu được yêu cầu tạo video', { description: 'Bộ nhớ trình duyệt có thể đã đầy.' })
      return
    }
    persistChange()
    const seconds = Math.ceil((clipsDeadline(queued) - startAt) / 1000)
    const withoutFrame = batch.filter((number) => !hasFrameImage(shots.find((shot) => shot.number === number)!, startAt)).length
    const what = `clip ${videoSettings.clipLength} giây · ${model.label} · ${resolution}`
    say(
      (batch.length === 1 ? `Mình đang dựng ${what} cho cú máy ${batch[0]}, khoảng ${seconds} giây.` : `Mình đang dựng ${batch.length} ${what} cho ${scriptHeading(script)}, khoảng ${seconds} giây.`) +
        (granted < fresh.length ? ` Chỉ còn đủ lượt cho ${batch.length}/${targets.length} cú máy.` : '') +
        (retries.length > 0 ? ` ${retries.length} clip lỗi được thử lại không tính lượt.` : '') +
        (withoutFrame > 0 ? ` ${withoutFrame} cú máy chưa có khung hình nên dùng khung tạm.` : ''),
    )

    const batchIds = new Set(allShots(queued).filter((shot) => batch.includes(shot.number)).map((shot) => shot.id))
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest || !allShots(latest).some((shot) => batchIds.has(shot.id))) return
      const stats = clipStats(latest)
      if (stats.pending > 0) return
      persistChange()
      if (stats.failed > 0) {
        say(`Xong lượt dựng ${scriptHeading(script)}: ${stats.ready}/${stats.total} cú máy có clip, ${stats.failed} clip bị lỗi. Bấm “Thử lại” trên cú máy lỗi (không tính lượt).`, 'error')
        toast.warning(`${stats.failed} clip tạo thất bại`, { description: 'Thử lại không tính lượt.' })
      } else {
        say(`Xong video ${scriptHeading(script)}: ${stats.ready}/${stats.total} cú máy đã có clip. Bấm “Phát thử” ở Bản dựng nháp để xem cả tập.`)
        toast.success('Đã tạo xong clip')
      }
    }, clipsDeadline(queued) - startAt + 150)
  }

  /** Lưu model / độ dài clip của tập (clip đã tạo giữ nguyên; tạo lại để áp dụng). */
  function saveVideoSettings(settings: VideoSettings) {
    if (!episode) return
    const board = loadStoryboards(projectId)[episode.id]
    if (!board || !saveStoryboard(projectId, { ...board, videoSettings: settings })) {
      toast.error('Không lưu được thiết lập video')
      return
    }
    persistChange()
  }

  function startExportFor(script: Script | undefined, settings: ExportSettings) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) return
    if (exportStatus(board) === 'exporting') {
      toast.info('Phim đang được xuất')
      return
    }
    const startAt = Date.now()
    const next = startExport(board, settings, startAt)
    if (!saveStoryboard(projectId, next)) {
      toast.error('Không lưu được yêu cầu xuất phim')
      return
    }
    persistChange()
    const job = next.exportJob!
    say(`Mình đang xuất ${scriptHeading(script)} · ${settings.resolution} · ${settings.aspect} · chất lượng ${settings.quality.toLocaleLowerCase('vi')} (${job.clipsReady}/${job.clipsTotal} clip sẵn sàng).`)
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest?.exportJob || latest.exportJob.startedAt !== job.startedAt) return
      persistChange()
      say(`Đã xuất xong ${scriptHeading(script)} (mô phỏng). Mở “Xuất phim” để tải danh sách dựng (.edl).`)
      toast.success('Đã xuất phim xong')
    }, job.durationMs + 150)
  }

  /* ------------------------------------- Chat ------------------------------------- */

  async function send(text: string) {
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
            else say('Mọi cú máy của tập này đã có hoặc đang tạo khung hình. Muốn đổi ảnh nào thì nhắn “tạo lại ảnh cú máy 3”.')
          }
        } else if (command.kind === 'clips') {
          const board = target ? loadStoryboards(projectId)[target.id] : undefined
          if (command.shotNumber !== undefined) generateClips(target, [command.shotNumber])
          else if (!board) generateClips(target, [])
          else {
            const missing = shotsMissingClips(board)
            if (missing.length > 0) generateClips(target, missing)
            else say('Mọi cú máy của tập này đã có hoặc đang tạo clip. Muốn làm lại cú nào thì nhắn “tạo lại video cú máy 3”.')
          }
        } else if (command.kind === 'export') {
          say('Bấm “Xuất phim” ở góc trên khu vực Video để chọn tỉ lệ, độ phân giải và chất lượng rồi xác nhận nhé.')
          if (target && loadStoryboards(projectId)[target.id] && mode !== 'video') navigate(projectPaths.video(projectId))
        } else if (command.kind === 'voice') {
          const board = target ? loadStoryboards(projectId)[target.id] : undefined
          if (!board) readVoices(target, [])
          else {
            const pending = linesToRead(board, loadVoiceSettings(projectId))
            if (pending.length > 0) readVoices(target, pending)
            else say(voiceLines(board).length === 0 ? 'Tập này chưa có lời thoại hay lời dẫn để lồng tiếng.' : 'Mọi câu của tập này đã có hoặc đang đọc giọng.')
          }
        }
      }, REPLY_MS)
      return
    }

    if (!target) {
      say('Dự án chưa có tập kịch bản nào để trao đổi với Trợ lý đạo diễn.', 'error')
      return
    }

    setReplying(true)
    try {
      const res = await storyboardService.chat(projectId, target.id, text)
      setBackendRemainingChats(res.quota.remaining_ai_chats)
      const existingBoards = loadStoryboards(projectId)
      for (const ep of res.episodes) {
        if (ep.storyboard) {
          saveStoryboard(projectId, mapApiStoryboardToFrontend(ep.storyboard, existingBoards[ep.id]?.aspectRatio ?? '16:9', existingBoards[ep.id]))
        }
      }
      persistChange()
      const lastAssistant = [...res.messages].reverse().find((m) => m.sender === 'assistant')
      say(lastAssistant?.message_text ?? 'Đã cập nhật bảng phân cảnh theo yêu cầu của bạn.')
    } catch (error) {
      const msg = isApiError(error) ? error.message : 'Không thể kết nối Trợ lý đạo diễn Gemini.'
      say(msg, 'error')
      toast.error(msg)
    } finally {
      setReplying(false)
    }
  }

  const processingLabel = replying
    ? 'Trợ lý đang soạn trả lời…'
    : episode && generating[episode.id]
      ? `Đang lắng nghe chỉ dẫn từ kịch bản ${scriptHeading(episode)}…`
      : framesBusy
        ? 'Đang tạo ảnh ở thẻ Khung hình. Chờ xong rồi nhắn trợ lý nhé…'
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
          toast.success('Đã bắt đầu hội thoại mới')
        }}
        onSelect={selectEpisode}
        scripts={scripts}
        statusOf={statusOf}
      />

      {/* Cột chat: rộng theo thanh kéo (280–600px); màn hẹp xếp dọc, chiếm hết hàng */}
      <div className="flex w-(--chat-width) min-w-0 shrink-0 max-[900px]:h-[560px] max-[900px]:w-full max-[900px]:border-b max-[900px]:border-[#eceef1] [&>section]:flex-1">
        <DirectorChat messages={session.messages} onSend={send} processingLabel={processingLabel} />
      </div>

      {/* Thanh kéo đổi chiều rộng chat ↔ kết quả. Vùng bắt chuột rộng 12px, vạch hiển thị 1px; ẩn khi xếp dọc. */}
      <div
        aria-label="Kéo để đổi chiều rộng khung Trợ lý đạo diễn"
        aria-orientation="vertical"
        className="group relative z-10 w-px shrink-0 cursor-col-resize touch-none bg-[#eceef1] outline-none max-[900px]:hidden"
        role="separator"
        tabIndex={0}
        title="Kéo để đổi chiều rộng · Nhấp đúp để về mặc định"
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
            onCharacterAssetsChange: setCharacterAssets,
            onQuotaChange: setImageQuota,
            onGenerateFrames: (shotNumbers) => void generateFrames(episode, shotNumbers),
            onCharactersChanged: persistChange,
            onShotCharactersChange: saveShotCharacters,
          }}
          routeTab={mode === 'storyboard' ? null : mode}
          hasContent={episode ? hasScriptContent(episode) : false}
          highlightedShot={highlight && highlight.scriptId === episode?.id ? highlight.shot : null}
          onEpisodeChange={selectEpisode}
          onGenerate={() => requestGeneration(episode)}
          onLeaveRouteTab={() => navigate(projectPaths.storyboard(projectId))}
          onOpenRouteTab={(tab) => navigate(projectPaths[tab](projectId))}
          onSaveShot={saveShotFromEditor}
          projectId={projectId}
          remainingRuns={remainingRuns}
          video={{
            onGenerateClips: (shotNumbers) => generateClips(episode, shotNumbers),
            onStartExport: (settings) => startExportFor(episode, settings),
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
            onUpdateSetting: updateVoiceSetting,
          }}
          scripts={scripts}
          status={status}
          storyboard={storyboard}
        />
      </div>

      <ConfirmDeleteDialog
        confirmLabel="Lập lại"
        description="Bảng phân cảnh hiện tại của tập này (kể cả các cú máy bạn đã sửa và khung hình đã tạo) sẽ được thay bằng bảng mới. Dùng 1 lượt AI."
        onCancel={() => setConfirmRegenerate(null)}
        onConfirm={() => {
          setConfirmRegenerate(null)
          if (regenerateScript) runGeneration(regenerateScript)
        }}
        open={regenerateScript !== undefined}
        title={regenerateScript ? `Lập lại phân cảnh ${scriptHeading(regenerateScript)}?` : 'Lập lại phân cảnh?'}
      />
    </div>
  )
}
