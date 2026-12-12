import { useState, type CSSProperties } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import { findProject } from '@/features/Dashboard/lib/project-storage'
import { tierById, type GenerationTierId } from '@/features/characters/data/generation-tiers'
import { generationDeadline, loadCharacters } from '@/features/characters/lib/character-storage'
import { consumeGeneration, loadSelectedTier, remainingToday, saveSelectedTier } from '@/features/characters/lib/generation-usage'
import { useNow } from '@/features/characters/lib/use-now'
import { scriptHeading, loadScripts, type Script } from '@/features/script/lib/script-storage'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { buildStoryboard, hasScriptContent } from '../lib/build-storyboard'
import { parseDirectorCommand } from '../lib/director-commands'
import { pushMessage, resetConversation, updateSession, useDirectorSession } from '../lib/director-session'
import { frameStats, frameStatus, framesDeadline, hasFrameImage, pendingShots, queueFrames, shotsMissingFrames } from '../lib/frames'
import { allShots, cameraMoveLabel, exportQualityLabel, formatDuration, loadStoryboards, shotSizeLabel, saveStoryboard, totalDuration, updateShot, type ExportSettings, type ShotPatch, type VideoSettings } from '../lib/storyboard-storage'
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
import { consumeVoiceChars, linesToRead, queueVoices, remainingVoiceChars, VOICE_DAILY_CHAR_LIMIT, voiceDeadline, voiceLines, voiceStats, voiceStatus, type VoiceLine } from '../lib/voice'
import { loadVoiceSettings, speakerLabel } from '../lib/voice-settings'
import { consumeStoryboardRun, remainingStoryboardRuns, STORYBOARD_DAILY_LIMIT } from '../lib/storyboard-usage'
import { useChatSplit } from '../lib/use-chat-split'
import { cn } from '@/lib/utils'
import { DirectorChat } from './DirectorChat'
import { StoryboardPanel, type EpisodeStatus } from './StoryboardPanel'
import { StoryboardToolRail } from './StoryboardToolRail'
import { formatNumber, useT } from '@/i18n'


/** Thanh công cụ dọc (60px + viền) và thanh kéo (1px) – phần chiều rộng không thuộc 2 cột. */
const RESERVED_WIDTH = 62

/** Thời gian giả lập (chưa có AI/backend). */
const REPLY_MS = 700
const GENERATE_MS = 2400
const HIGHLIGHT_MS = 2500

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
  const tr = useT()
  const sb = tr.storyboard
  const d = sb.director
  const navigate = useNavigate()
  const session = useDirectorSession(projectId)
  const [replying, setReplying] = useState(false)
  const [highlight, setHighlight] = useState<{ scriptId: string; shot: number } | null>(null)
  const [confirmRegenerate, setConfirmRegenerate] = useState<string | null>(null)
  const [tier, setTier] = useState<GenerationTierId>(loadSelectedTier)
  const { containerRef: splitRef, width: chatWidth, resizing: chatResizing, handleProps: splitHandleProps } = useChatSplit(RESERVED_WIDTH)
  /** Tăng sau mỗi lần lưu để đọc lại bảng phân cảnh từ bộ nhớ. */
  const [, setVersion] = useState(0)

  // Đọc trực tiếp từ bộ nhớ mỗi lần render (đúng dự án trên URL)
  const scripts = loadScripts(projectId)
  const storyboards = loadStoryboards(projectId)
  const episode = scripts.find((script) => script.id === session.episodeId) ?? scripts[0]
  const storyboard = episode ? storyboards[episode.id] : undefined
  const generating = session.generating
  const statusOf = (scriptId: string): EpisodeStatus => (generating[scriptId] ? 'generating' : storyboards[scriptId] ? 'ready' : 'none')
  const status: EpisodeStatus = episode ? statusOf(episode.id) : 'none'
  const remainingRuns = remainingStoryboardRuns()
  // Đồng hồ chỉ chạy khi có ảnh đang tạo → thẻ chuyển Chờ tạo → Đang tạo → Có ảnh
  const now = useNow(
    Math.max(framesDeadline(storyboard), voiceDeadline(storyboard), clipsDeadline(storyboard), exportDeadline(storyboard), generationDeadline(loadCharacters(projectId))),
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

  /* ------------------------------ Lập bảng phân cảnh ------------------------------ */

  function runGeneration(script: Script) {
    if (!consumeStoryboardRun()) {
      say(d.outOfBoardCredits(STORYBOARD_DAILY_LIMIT), 'error')
      toast.error(d.outOfAiToday)
      return
    }
    updateSession(projectId, (current) => ({ generating: { ...current.generating, [script.id]: true } }))
    later(() => {
      // Nội dung bảng theo "Ngôn ngữ AI viết" của dự án (không theo ngôn ngữ giao diện)
      const board = buildStoryboard(script, findProject(projectId)?.aiLanguage ?? 'vi')
      const saved = saveStoryboard(projectId, board)
      updateSession(projectId, (current) => {
        const { [script.id]: _done, ...rest } = current.generating
        return { generating: rest }
      })
      if (!saved) {
        say(d.boardSaveFailed(scriptHeading(script)), 'error')
        toast.error(d.boardSaveFailedToast)
        return
      }
      persistChange()
      say(
        d.boardDone(scriptHeading(script), board.scenes.length, allShots(board).length, formatDuration(totalDuration(board))),
      )
      toast.success(d.boardDoneToast(scriptHeading(script)))
    }, GENERATE_MS)
  }

  function requestGeneration(script: Script | undefined) {
    if (!script) {
      say(d.noScripts, 'error')
      return
    }
    if (generating[script.id]) {
      toast.info(d.boardInProgress(scriptHeading(script)))
      return
    }
    if (!hasScriptContent(script)) {
      say(d.noContent(scriptHeading(script)), 'error')
      return
    }
    const existing = loadStoryboards(projectId)[script.id]
    if (existing) {
      if (pendingShots(existing).length > 0) {
        toast.info(d.framesInProgress, { description: d.framesInProgressHint })
        return
      }
      setConfirmRegenerate(script.id)
      return
    }
    runGeneration(script)
  }

  /* ---------------------------------- Sửa cú máy ---------------------------------- */

  function editShot(script: Script, shotNumber: number, patch: ShotPatch) {
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(d.noBoardToEdit(scriptHeading(script)))
      return
    }
    const updated = updateShot(board, shotNumber, patch)
    if (!updated) {
      say(d.noSuchShot(shotNumber, scriptHeading(script), allShots(board).length), 'error')
      return
    }
    if (!saveStoryboard(projectId, updated)) {
      say(d.saveFailed, 'error')
      return
    }
    persistChange()
    setHighlight({ scriptId: script.id, shot: shotNumber })
    later(() => setHighlight((current) => (current?.shot === shotNumber ? null : current)), HIGHLIGHT_MS)
    later(() => document.getElementById(`shot-${shotNumber}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50)
    const changes = [patch.size && d.sizeChange(shotSizeLabel(patch.size)), patch.movement && d.moveChange(cameraMoveLabel(patch.movement))].filter(Boolean)
    say(d.shotChanged(shotNumber, changes.join(', ')))
  }

  /** Lưu thay đổi từ hộp sửa cú máy / sửa trên dòng. */
  function saveShotFromEditor(shotNumber: number, patch: ShotPatch) {
    if (!episode) return false
    const board = loadStoryboards(projectId)[episode.id]
    const updated = board ? updateShot(board, shotNumber, patch) : null
    if (!updated) {
      toast.error(d.shotNotFound(shotNumber))
      return false
    }
    if (!saveStoryboard(projectId, updated)) {
      toast.error(d.shotSaveFailed, { description: d.shotSaveFailedHint })
      return false
    }
    persistChange()
    toast.success(d.shotSaved(shotNumber))
    return true
  }

  /* --------------------------------- Khung hình (mục 6) --------------------------------- */

  function generateFrames(script: Script | undefined, shotNumbers: number[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(d.noBoardForFrames(scriptHeading(script)))
      return
    }
    const startAt = Date.now()
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(d.noSuchShots(unknown.join(', '), scriptHeading(script), shots.length), 'error')
      return
    }
    const targets = shotNumbers.filter((number) => {
      const status = frameStatus(shots.find((shot) => shot.number === number)!, startAt)
      return status !== 'queued' && status !== 'generating'
    })
    if (targets.length === 0) {
      toast.info(d.framesBusy)
      return
    }

    const label = tierById(tier).label
    // Ảnh lỗi đã trừ lượt ở lần trước → thử lại không tính lượt
    const retries = targets.filter((number) => frameStatus(shots.find((shot) => shot.number === number)!, startAt) === 'failed')
    const fresh = targets.filter((number) => !retries.includes(number))
    let granted = 0
    while (granted < fresh.length && remainingToday(tier) > 0 && consumeGeneration(tier)) granted += 1
    if (granted === 0 && retries.length === 0) {
      say(d.outOfImageCredits(label), 'error')
      toast.error(d.outOfImageCreditsToast(label))
      return
    }
    const allowed = new Set([...retries, ...fresh.slice(0, granted)])
    const batch = targets.filter((number) => allowed.has(number))
    const queued = queueFrames(board, batch, tier, startAt)
    if (!saveStoryboard(projectId, queued)) {
      toast.error(d.imageRequestFailed, { description: sb.storageFull })
      return
    }
    persistChange()
    const seconds = Math.ceil((framesDeadline(queued) - startAt) / 1000)
    const shortage = granted < fresh.length ? d.shortageShots(batch.length, targets.length) : ''
    const free = retries.length > 0 ? d.freeImageRetries(retries.length) : ''
    say(
      batch.length === 1
        ? `${d.generatingOneImage(label, batch[0], seconds)}${shortage}${free}`
        : `${d.generatingImages(batch.length, label, scriptHeading(script), seconds)}${shortage}${free}`,
    )

    // Báo xong khi ảnh cuối cùng của bảng tạo xong (bỏ qua nếu có lượt tạo mới nối tiếp hoặc bảng đã bị lập lại)
    const batchIds = new Set(allShots(queued).filter((shot) => batch.includes(shot.number)).map((shot) => shot.id))
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest || !allShots(latest).some((shot) => batchIds.has(shot.id)) || pendingShots(latest).length > 0) return
      const stats = frameStats(latest)
      persistChange()
      if (stats.failed > 0) {
        say(
          d.imagesDoneWithErrors(scriptHeading(script), stats.ready, stats.total, stats.failed),
          'error',
        )
        toast.warning(d.imagesFailedToast(stats.failed), { description: d.retryFreeHint })
      } else {
        say(d.imagesDone(scriptHeading(script), stats.ready, stats.total))
        toast.success(d.imagesDoneToast)
      }
    }, framesDeadline(queued) - startAt + 150)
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

  function readVoices(script: Script | undefined, lines: VoiceLine[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(d.noBoardForVoice(scriptHeading(script)))
      return
    }
    const startAt = Date.now()
    const settings = loadVoiceSettings(projectId)
    // Đọc theo dữ liệu mới nhất; bỏ các câu đang đọc / đã đổi
    const current = new Map(voiceLines(board).map((line) => [line.id, line]))
    const targets = lines.map((line) => current.get(line.id)).filter((line): line is VoiceLine => {
      if (!line) return false
      const status = voiceStatus(line, settings, startAt)
      return status !== 'queued' && status !== 'generating'
    })
    if (targets.length === 0) {
      toast.info(d.voiceBusy)
      return
    }
    // Trừ ký tự theo thứ tự câu, dừng khi hết hạn mức hôm nay
    const batch: VoiceLine[] = []
    let remaining = remainingVoiceChars()
    for (const line of targets) {
      if (line.chars > remaining) break
      batch.push(line)
      remaining -= line.chars
    }
    const chars = batch.reduce((sum, line) => sum + line.chars, 0)
    if (batch.length === 0 || !consumeVoiceChars(chars)) {
      say(d.outOfVoiceChars(formatNumber(remainingVoiceChars()), formatNumber(VOICE_DAILY_CHAR_LIMIT)), 'error')
      toast.error(d.outOfVoiceCharsToast)
      return
    }
    const queued = queueVoices(board, batch, settings, startAt)
    if (!saveStoryboard(projectId, queued)) {
      toast.error(d.voiceRequestFailed, { description: sb.storageFull })
      return
    }
    persistChange()
    const seconds = Math.ceil((voiceDeadline(queued) - startAt) / 1000)
    const shortage = batch.length < targets.length ? d.shortageLines(batch.length, targets.length) : ''
    say(
      batch.length === 1
        ? `${d.readingOne(speakerLabel(batch[0].speaker), batch[0].shot.number, chars, seconds)}${shortage}`
        : `${d.readingMany(batch.length, scriptHeading(script), formatNumber(chars), seconds)}${shortage}`,
    )

    // Báo xong khi câu cuối của bảng đọc xong (bỏ qua nếu có lượt mới nối tiếp hoặc bảng đã bị lập lại)
    const batchShotIds = new Set(batch.map((line) => line.shot.id))
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest || !allShots(latest).some((shot) => batchShotIds.has(shot.id))) return
      const stats = voiceStats(latest, loadVoiceSettings(projectId))
      if (stats.pending > 0) return
      persistChange()
      say(d.voiceDone(scriptHeading(script), stats.ready, stats.total))
      toast.success(d.voiceDoneToast)
    }, voiceDeadline(queued) - startAt + 150)
  }

  /** Sửa lời đọc → ghi vào cú máy (thoại / lời dẫn) của bảng phân cảnh; giọng cũ tự thành "cần đọc lại". */
  function saveLineText(line: VoiceLine, text: string) {
    if (!episode) return false
    const board = loadStoryboards(projectId)[episode.id]
    const updated = board ? updateShot(board, line.shot.number, line.kind === 'dialogue' ? { dialogue: text } : { narration: text }) : null
    if (!updated || !saveStoryboard(projectId, updated)) {
      toast.error(d.lineSaveFailed)
      return false
    }
    persistChange()
    toast.success(d.lineEdited(line.shot.number), line.shot.voice?.[line.kind] ? { description: d.lineEditedHint } : undefined)
    return true
  }

  /* ------------------------------------ Video (mục 8) ------------------------------------ */

  function generateClips(script: Script | undefined, shotNumbers: number[]) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) {
      say(d.noBoardForVideo(scriptHeading(script)))
      return
    }
    const startAt = Date.now()
    const shots = allShots(board)
    const unknown = shotNumbers.filter((number) => !shots.some((shot) => shot.number === number))
    if (unknown.length > 0) {
      say(d.noSuchShots(unknown.join(', '), scriptHeading(script), shots.length), 'error')
      return
    }
    const targets = shotNumbers.filter((number) => {
      const status = clipStatus(shots.find((shot) => shot.number === number)!, startAt)
      return status !== 'queued' && status !== 'generating'
    })
    if (targets.length === 0) {
      toast.info(d.videoBusy)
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
      say(d.outOfVideoCredits(VIDEO_DAILY_LIMIT, model.label, model.credits), 'error')
      toast.error(d.outOfVideoCreditsToast)
      return
    }
    const allowed = new Set([...retries, ...fresh.slice(0, granted)])
    const batch = targets.filter((number) => allowed.has(number))
    const queued = queueClips(board, batch, resolution, videoSettings, startAt)
    if (!saveStoryboard(projectId, queued)) {
      toast.error(d.videoRequestFailed, { description: sb.storageFull })
      return
    }
    persistChange()
    const seconds = Math.ceil((clipsDeadline(queued) - startAt) / 1000)
    const withoutFrame = batch.filter((number) => !hasFrameImage(shots.find((shot) => shot.number === number)!, startAt)).length
    const what = d.clipSpec(videoSettings.clipLength, model.label, resolution)
    say(
      (batch.length === 1 ? d.renderingOne(what, batch[0], seconds) : d.renderingMany(batch.length, what, scriptHeading(script), seconds)) +
        (granted < fresh.length ? d.shortageShots(batch.length, targets.length) : '') +
        (retries.length > 0 ? d.freeClipRetries(retries.length) : '') +
        (withoutFrame > 0 ? d.withoutFrame(withoutFrame) : ''),
    )

    const batchIds = new Set(allShots(queued).filter((shot) => batch.includes(shot.number)).map((shot) => shot.id))
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest || !allShots(latest).some((shot) => batchIds.has(shot.id))) return
      const stats = clipStats(latest)
      if (stats.pending > 0) return
      persistChange()
      if (stats.failed > 0) {
        say(d.clipsDoneWithErrors(scriptHeading(script), stats.ready, stats.total, stats.failed), 'error')
        toast.warning(d.clipsFailedToast(stats.failed), { description: d.retryFreeHint })
      } else {
        say(d.clipsDone(scriptHeading(script), stats.ready, stats.total))
        toast.success(d.clipsDoneToast)
      }
    }, clipsDeadline(queued) - startAt + 150)
  }

  /** Lưu model / độ dài clip của tập (clip đã tạo giữ nguyên; tạo lại để áp dụng). */
  function saveVideoSettings(settings: VideoSettings) {
    if (!episode) return
    const board = loadStoryboards(projectId)[episode.id]
    if (!board || !saveStoryboard(projectId, { ...board, videoSettings: settings })) {
      toast.error(d.videoSettingsSaveFailed)
      return
    }
    persistChange()
  }

  function startExportFor(script: Script | undefined, settings: ExportSettings) {
    if (!script) return
    const board = loadStoryboards(projectId)[script.id]
    if (!board) return
    if (exportStatus(board) === 'exporting') {
      toast.info(d.exportBusy)
      return
    }
    const startAt = Date.now()
    const next = startExport(board, settings, startAt)
    if (!saveStoryboard(projectId, next)) {
      toast.error(d.exportRequestFailed)
      return
    }
    persistChange()
    const job = next.exportJob!
    say(d.exporting(scriptHeading(script), settings.resolution, settings.aspect, exportQualityLabel(settings.quality), job.clipsReady, job.clipsTotal))
    later(() => {
      const latest = loadStoryboards(projectId)[script.id]
      if (!latest?.exportJob || latest.exportJob.startedAt !== job.startedAt) return
      persistChange()
      say(d.exported(scriptHeading(script)))
      toast.success(d.exportedToast)
    }, job.durationMs + 150)
  }

  /* ------------------------------------- Chat ------------------------------------- */

  function send(text: string) {
    pushMessage(projectId, 'user', text)
    // Lệnh áp dụng cho tập đang chọn lúc gửi
    const target = episode
    setReplying(true)
    later(() => {
      setReplying(false)
      const command = parseDirectorCommand(text)
      if (command.kind === 'generate') requestGeneration(target)
      else if (command.kind === 'frames') {
        const board = target ? loadStoryboards(projectId)[target.id] : undefined
        if (command.shotNumber !== undefined) generateFrames(target, [command.shotNumber])
        else if (!board) generateFrames(target, [])
        else {
          const missing = shotsMissingFrames(board)
          if (missing.length > 0) generateFrames(target, missing)
          else say(d.allFramesBusy)
        }
      } else if (command.kind === 'clips') {
        const board = target ? loadStoryboards(projectId)[target.id] : undefined
        if (command.shotNumber !== undefined) generateClips(target, [command.shotNumber])
        else if (!board) generateClips(target, [])
        else {
          const missing = shotsMissingClips(board)
          if (missing.length > 0) generateClips(target, missing)
          else say(d.allClipsBusy)
        }
      } else if (command.kind === 'export') {
        say(d.exportHint)
        if (target && loadStoryboards(projectId)[target.id] && mode !== 'video') navigate(projectPaths.video(projectId))
      } else if (command.kind === 'voice') {
        const board = target ? loadStoryboards(projectId)[target.id] : undefined
        if (!board) readVoices(target, [])
        else {
          const pending = linesToRead(board, loadVoiceSettings(projectId))
          if (pending.length > 0) readVoices(target, pending)
          else say(voiceLines(board).length === 0 ? d.noVoiceLines : d.allVoiceBusy)
        }
      } else if (command.kind === 'editShot') {
        if (target) editShot(target, command.shotNumber, { ...(command.size ? { size: command.size } : {}), ...(command.movement ? { movement: command.movement } : {}) })
        else say(d.noScriptsToEdit, 'error')
      } else if (command.kind === 'editShotMissingChange') say(d.askChange(command.shotNumber, sb.help))
      else say(sb.help)
    }, REPLY_MS)
  }

  const processingLabel = replying
    ? d.typing
    : episode && generating[episode.id]
      ? d.listening(scriptHeading(episode))
      : framesBusy
        ? d.waitFrames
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
          toast.success(d.newChatStarted)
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
        aria-label={d.resizeHandle}
        aria-orientation="vertical"
        className="group relative z-10 w-px shrink-0 cursor-col-resize touch-none bg-[#eceef1] outline-none max-[900px]:hidden"
        role="separator"
        tabIndex={0}
        title={d.resizeHint}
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
            onTierChange: (next) => {
              setTier(next)
              saveSelectedTier(next)
            },
            onGenerateFrames: (shotNumbers) => generateFrames(episode, shotNumbers),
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
          voice={{ onRead: (lines) => readVoices(episode, lines), onSaveLineText: saveLineText, onSettingsChanged: persistChange }}
          scripts={scripts}
          status={status}
          storyboard={storyboard}
        />
      </div>

      <ConfirmDeleteDialog
        confirmLabel={d.regenerate}
        description={d.regenerateBody}
        onCancel={() => setConfirmRegenerate(null)}
        onConfirm={() => {
          setConfirmRegenerate(null)
          if (regenerateScript) runGeneration(regenerateScript)
        }}
        open={regenerateScript !== undefined}
        title={regenerateScript ? d.regenerateTitle(scriptHeading(regenerateScript)) : d.regenerateTitleGeneric}
      />
    </div>
  )
}
