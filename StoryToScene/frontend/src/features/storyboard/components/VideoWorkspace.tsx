import { useCallback, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Check, Clapperboard, Download, Film, LoaderCircle, Play, RefreshCw, TriangleAlert, Users } from 'lucide-react'
import type { ApiFinalVideoRender, ApiVideoModel } from '@/services/storyboardService'
import { useAuth } from '@/auth/useAuth'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { cn } from '@/lib/utils'
import {
  calculateShotVideoCredits,
  clipProgress,
  clipStats,
  clipStatus,
  defaultExportSettings,
  defaultVideoSettings,
  downloadEdl,
  exportProgress,
  exportStatus,
  lensFor,
  recordPlaceholderClip,
  remainingVideoCredits,
  shotsMissingClips,
  sumShotsVideoCredits,
  VIDEO_MODELS,
  videoModelById,
  type ClipStatus,
} from '../lib/clips'
import { hasFrameImage } from '../lib/frames'
import { allShots, formatClock, sceneCharacters, sceneTitle, type ExportSettings, type Shot, type Storyboard, type VideoSettings } from '../lib/storyboard-storage'
import { voiceLines, voiceStatusFromBackend } from '../lib/voice'
import { ClipPreviewDialog } from './ClipPreviewDialog'
import { DraftPlayer } from './DraftPlayer'
import { ExportDialog } from './ExportDialog'
import { ShotFrame } from './ShotFrame'
import { VideoTimeline } from './VideoTimeline'
import { formatNumber, useT } from '@/i18n'

type VideoWorkspaceProps = {
  projectId: string
  storyboard: Storyboard
  /** "Tập 1: …" – tên file tải về. */
  episodeLabel: string
  now: number
  generating?: boolean
  progress?: number | null
  generatingShotNumbers?: number[]
  videoModels?: ApiVideoModel[]
  activeExport?: ApiFinalVideoRender | null
  onGenerateClips: (shotNumbers: number[], modelCodeOverride?: string) => void
  onSelectVideoVariant?: (shotNumber: number, variantId: string) => void
  onStartExport: (settings: ExportSettings) => void
  /** Đổi model / độ dài clip của tập. */
  onVideoSettingsChange: (settings: VideoSettings) => void
  exportOpen: boolean
  onExportOpenChange: (open: boolean) => void
}

/** Nhãn: `t.storyboard.video.status[status]`. */
const STATUS: Record<ClipStatus, { chip: string }> = {
  none: { chip: 'bg-[#f3f4f6] text-[#6b7280]' },
  queued: { chip: 'bg-[#fffbeb] text-[#b45309]' },
  generating: { chip: 'bg-[#eff6ff] text-[#1d4ed8]' },
  ready: { chip: 'bg-[#ecf8eb] text-[#198c22]' },
  outdated: { chip: 'bg-[#fffbeb] text-[#b45309]' },
  failed: { chip: 'bg-[#fef2f2] text-[#dc2626]' },
}

/** Tên file an toàn (bỏ dấu). */
const slug = (value: string) =>
  value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/gi, 'd')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '') || 'tap'

/**
 * Bước 8 – Video (dùng chung cho tab "Video" ở mục 5 và mục 8 trên Sidebar):
 * tổng quan clip · bản dựng 3 làn · danh sách cú máy theo cảnh · xem thử · xuất phim. Chỉ mô phỏng.
 */
export function VideoWorkspace({
  projectId,
  storyboard,
  episodeLabel,
  now,
  generating = false,
  progress = null,
  generatingShotNumbers = [],
  videoModels = [],
  activeExport = null,
  onGenerateClips,
  onSelectVideoVariant,
  onStartExport,
  onVideoSettingsChange,
  exportOpen,
  onExportOpenChange,
}: VideoWorkspaceProps) {
  const t = useT()
  const v = t.storyboard.video
  const { user } = useAuth()
  const [selected, setSelected] = useState<number | null>(null)
  const [preview, setPreview] = useState<{ shot: number; key: number } | null>(null)
  const [recording, setRecording] = useState<Set<number>>(new Set())
  const [confirmAll, setConfirmAll] = useState(false)
  const [confirmRegenShot, setConfirmRegenShot] = useState<number | null>(null)
  const stats = clipStats(storyboard, now)
  const missing = shotsMissingClips(storyboard, now)
  const shots = allShots(storyboard)
  const missingWithFrame = missing.filter((num) => Boolean(shots.find((shot) => shot.number === num)?.image))
  const jobPercent = progress !== null ? Math.min(100, Math.max(0, progress)) : null
  const lines = voiceLines(storyboard)
  const voiceReady = lines.filter((line) => voiceStatusFromBackend(line) === 'ready').length
  const settings = defaultExportSettings(storyboard)
  const exporting = activeExport
    ? activeExport.render_status === 'PENDING' || activeExport.render_status === 'RENDERING'
      ? 'exporting'
      : activeExport.render_status === 'COMPLETED'
        ? 'done'
        : 'idle'
    : exportStatus(storyboard, now)
  const videoSettings = defaultVideoSettings(storyboard)
  const activeApiModel =
    videoModels.find((item) => item.model_code === videoSettings.model)
    ?? videoModels.find((item) => item.is_configured)
    ?? videoModels[0]
    ?? null
  const model = videoModelById(videoSettings.model)
  const remainingCredits = remainingVideoCredits()
  const fallbackPerSecond = 2
  const minModelDuration = Math.max(1, Number(activeApiModel?.min_duration_seconds) || 2)
  const maxModelDuration = Math.max(minModelDuration, Number(activeApiModel?.max_duration_seconds) || 15)
  const totalStoryboardDuration = shots.reduce((sum, s) => sum + s.duration, 0)
  const rateLabel = activeApiModel
    ? activeApiModel.is_free_test || activeApiModel.credits_per_unit <= 0
      ? '0 Điểm (Miễn phí)'
      : activeApiModel.pricing_unit === 'per_second'
        ? `${activeApiModel.credits_per_unit} Điểm/giây`
        : activeApiModel.pricing_unit === 'per_5s'
          ? `${activeApiModel.credits_per_unit} Điểm/5s`
          : `${activeApiModel.credits_per_unit} Điểm/cú máy`
    : `${fallbackPerSecond} Điểm/giây`
  const creditsPerShot = calculateShotVideoCredits(4, activeApiModel, fallbackPerSecond)
  const displayCredits = user?.wallet
    ? (user.wallet.available_credits ?? (user.wallet.plan_credits + user.wallet.usable_credits))
    : remainingCredits * Math.max(1, creditsPerShot)
  const heldCredits = user?.wallet
    ? (user.wallet.held_plan_credits ?? 0) + (user.wallet.held_credits ?? 0)
    : 0
  const totalBalanceCredits = user?.wallet?.total_balance ?? (displayCredits + heldCredits)
  const shotCostFor = (shot: Shot) => calculateShotVideoCredits(shot.duration, activeApiModel, fallbackPerSecond)

  /** "Tạo lại tất cả": mọi cú máy đã có khung hình và không đang tạo. */
  const regenerable = shots.filter((shot) => {
    const status = clipStatus(shot, now)
    return Boolean(shot.image) && status !== 'queued' && status !== 'generating'
  })
  const missingShots = missingWithFrame
    .map((num) => shots.find((shot) => shot.number === num))
    .filter((shot): shot is Shot => Boolean(shot))
  const missingTotalCredits = sumShotsVideoCredits(missingShots, activeApiModel, fallbackPerSecond)
  const regenerateTotalCredits = sumShotsVideoCredits(regenerable, activeApiModel, fallbackPerSecond)
  const confirmRegenShotObj = confirmRegenShot !== null ? shots.find((shot) => shot.number === confirmRegenShot) : null
  const confirmRegenShotCost = confirmRegenShotObj ? shotCostFor(confirmRegenShotObj) : creditsPerShot

  const ensureEnoughCredits = (targetCount: number, requiredCredits: number): boolean => {
    if (requiredCredits <= 0 || displayCredits >= requiredCredits) {
      return true
    }
    const missing = requiredCredits - displayCredits
    toast.error(v.batchCreditsShortage(targetCount, requiredCredits, displayCredits, missing))
    return false
  }

  const select = useCallback((shotNumber: number) => {
    setSelected(shotNumber)
    window.requestAnimationFrame(() => document.getElementById(`clip-${shotNumber}`)?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }))
  }, [])

  const openPreview = (shotNumber: number) => {
    setSelected(shotNumber)
    setPreview((current) => ({ shot: shotNumber, key: (current?.key ?? 0) + 1 }))
  }

  async function download(shot: Shot, heading: string) {
    if (shot.clip?.videoUrl) {
      setRecording((current) => new Set(current).add(shot.number))
      try {
        const res = await fetch(shot.clip.videoUrl)
        if (!res.ok) throw new Error('fetch failed')
        const blob = await res.blob()
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = `${slug(episodeLabel)}-cu-may-${shot.number}.mp4`
        document.body.appendChild(link)
        link.click()
        link.remove()
        URL.revokeObjectURL(url)
      } catch {
        window.open(shot.clip.videoUrl, '_blank', 'noopener,noreferrer')
      } finally {
        setRecording((current) => {
          const next = new Set(current)
          next.delete(shot.number)
          return next
        })
      }
      return
    }

    setRecording((current) => new Set(current).add(shot.number))
    const toastId = toast.loading(v.preparing(shot.number, shot.duration))
    try {
      await recordPlaceholderClip(shot, heading, `${slug(episodeLabel)}-cu-may-${shot.number}.webm`)
      toast.success(v.downloaded(shot.number), { id: toastId, description: t.storyboard.video.placeholderClip })
    } catch (error) {
      toast.error(t.storyboard.video.fileFailed, { id: toastId, description: error instanceof Error ? error.message : undefined })
    } finally {
      setRecording((current) => {
        const next = new Set(current)
        next.delete(shot.number)
        return next
      })
    }
  }

  const previewIndex = preview ? shots.findIndex((shot) => shot.number === preview.shot) : -1
  const previewShot = previewIndex >= 0 ? shots[previewIndex] : null
  const previewScene = previewShot ? storyboard.scenes.find((scene) => scene.shots.some((shot) => shot.id === previewShot.id)) : undefined
  const step = (offset: number) => {
    const target = shots[previewIndex + offset]
    return target ? () => openPreview(target.number) : null
  }

  return (
    <div className="space-y-4">
      {/* Thiết lập tạo video */}
      <section aria-label={t.storyboard.video.settings} className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border border-[#eceef1] bg-white px-4 py-3">
        <label className="flex items-center gap-2 text-xs text-[#6b7280]">
          Model
          <select
            className="h-8 max-w-[320px] cursor-pointer rounded-md border border-[#e5e7eb] bg-white px-2 text-xs font-medium text-[#111827] outline-none hover:border-[#d1d5db] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15"
            onChange={(event) => onVideoSettingsChange({ ...videoSettings, model: event.target.value })}
            title={activeApiModel?.description || model.note}
            value={activeApiModel ? activeApiModel.model_code : model.id}
          >
            {videoModels.length > 0
              ? videoModels.map((option) => (
                <option key={option.model_code} value={option.model_code}>
                  {option.display_name}
                </option>
              ))
              : VIDEO_MODELS.map((option) => (
                <option key={option.id} value={option.id}>
                  {option.label}
                </option>
              ))}
          </select>
        </label>
        <span className="flex items-center gap-2 text-xs text-[#6b7280]" title={t.storyboard.video.durationBySceneHint}>
          {t.storyboard.table.columns.duration}
          <span className="inline-flex h-8 items-center rounded-md border border-[#d7efd5] bg-[#f6fbf5] px-2.5 font-medium text-[#166534]">
            {v.dynamicDurationRange(minModelDuration, maxModelDuration)}
          </span>
        </span>
        <span className="flex items-center gap-2 text-xs text-[#6b7280]" title={t.storyboard.video.aspectTitle}>
          {v.frameLabel}
          <span className="inline-flex h-8 items-center rounded-md border border-[#e5e7eb] bg-[#f9fafb] px-2.5 font-medium text-[#111827]">{v.aspectValue(settings.aspect)}</span>
        </span>
        <button
          className="ml-auto inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#39b536] px-3.5 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:bg-[#a7dca5]"
          disabled={generating || regenerable.length === 0}
          onClick={() => {
            if (!ensureEnoughCredits(regenerable.length, regenerateTotalCredits)) {
              return
            }
            setConfirmAll(true)
          }}
          title={displayCredits < regenerateTotalCredits ? v.notEnoughCredits : undefined}
          type="button"
        >
          <RefreshCw aria-hidden="true" className="size-3.5" />
          {t.storyboard.video.regenerateAll}
        </button>
      </section>

      {activeApiModel && !activeApiModel.is_configured && (
        <div className="flex items-center gap-2 rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-xs text-[#92400e]">
          <TriangleAlert aria-hidden="true" className="size-4 shrink-0 text-[#d97706]" />
          <span>
            Model <b>{activeApiModel.display_name}</b> chưa có API Key trong cấu hình máy chủ (`services.php`). Vui lòng chọn model khác đã sẵn sàng hoặc thêm API Key vào `.env`.
          </span>
        </div>
      )}

      {/* Tổng quan + lượt dùng */}
      <section aria-label={t.storyboard.video.overview} aria-live="polite" className="rounded-xl border border-[#eceef1] bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
          <div className="flex min-w-0 items-start gap-3">
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[#ecf8eb] text-[#39b536]">
              {generating || stats.pending > 0 ? <LoaderCircle aria-hidden="true" className="size-[18px] animate-spin" /> : <Film aria-hidden="true" className="size-[18px]" />}
            </span>
            <div className="min-w-0">
              <p className="m-0 text-[15px] text-[#111827]">
                <b className="font-semibold">
                  {stats.ready}/{stats.total}
                </b>{' '}
                {t.storyboard.video.shotsWithVideo}
                {generating && jobPercent !== null && (
                  <span className="text-[13px] font-medium text-[#198c22]">{v.jobProgress(jobPercent)}</span>
                )}
                {!generating && stats.pending > 0 && <span className="text-[13px] text-[#6b7280]">{v.pending(stats.pending, stats.secondsLeft)}</span>}
                {stats.failed > 0 && <span className="text-[13px] text-[#dc2626]">{v.failed(stats.failed)}</span>}
                {stats.outdated > 0 && <span className="text-[13px] text-[#b45309]">{v.outdated(stats.outdated)}</span>}
              </p>
              <p className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">
                {v.dynamicClipSummary(totalStoryboardDuration, rateLabel)}{' '}
                <b className={cn('font-semibold', displayCredits < creditsPerShot ? 'text-[#dc2626]' : 'text-[#111827]')}>
                  {v.videoCredits(formatNumber(displayCredits))}
                </b>
                {heldCredits > 0 && (
                  <span className="ml-1 inline-flex items-center rounded bg-[#fef3c7] px-1.5 py-0.5 text-[11px] font-medium text-[#b45309]">
                    {v.heldCreditsInline(formatNumber(heldCredits), formatNumber(totalBalanceCredits))}
                  </span>
                )}{' '}
                {v.assetSummary(shots.filter((shot) => hasFrameImage(shot, now)).length, shots.length, voiceReady, lines.length)}
                {exporting === 'exporting' && <span className="text-[#1d4ed8]">{v.exportingProgress(Math.round(exportProgress(storyboard, now) * 100))}</span>}
                {exporting === 'done' && <span className="text-[#198c22]">{t.storyboard.video.exported}</span>}
              </p>
            </div>
          </div>
          <button
            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#39b536] bg-white px-3.5 text-[13px] font-medium text-[#198c22] transition-colors hover:bg-[#ecf8eb] disabled:cursor-not-allowed disabled:border-[#e5e7eb] disabled:text-[#9ca3af] disabled:hover:bg-white"
            disabled={generating || missingWithFrame.length === 0}
            onClick={() => {
              if (!ensureEnoughCredits(missingShots.length, missingTotalCredits)) {
                return
              }
              onGenerateClips(missingWithFrame, activeApiModel?.model_code)
            }}
            type="button"
          >
            <Clapperboard aria-hidden="true" className="size-4" />
            {generating
              ? v.generatingJob(jobPercent ?? 0)
              : missingWithFrame.length > 0
                ? missingWithFrame.length === shots.length
                  ? v.generateEpisode(missingTotalCredits)
                  : v.generateMissingCredits(missingWithFrame.length, missingTotalCredits)
                : missing.length > 0
                  ? v.needFramesFirst
                  : stats.pending > 0
                    ? t.storyboard.video.generatingRest
                    : t.storyboard.video.allDone}
          </button>
        </div>
        <div
          aria-label={generating && jobPercent !== null ? v.jobProgressLabel(jobPercent) : v.progressLabel(stats.ready, stats.total)}
          aria-valuemax={generating && jobPercent !== null ? 100 : stats.total}
          aria-valuemin={0}
          aria-valuenow={generating && jobPercent !== null ? jobPercent : stats.ready}
          className="mt-3.5 h-1.5 overflow-hidden rounded-full bg-[#eef2ee]"
          role="progressbar"
        >
          <div
            className="h-full rounded-full bg-[#39b536] transition-[width] duration-500"
            style={{ width: `${generating && jobPercent !== null ? jobPercent : (stats.ready / Math.max(1, stats.total)) * 100}%` }}
          />
        </div>
      </section>

      <DraftPlayer now={now} onSelectShot={select} selectedShot={selected} storyboard={storyboard} />

      <VideoTimeline now={now} onSelectShot={select} selectedShot={selected} storyboard={storyboard} />

      {/* Danh sách cú máy theo cảnh */}
      {storyboard.scenes.map((scene) => {
        const names = sceneCharacters(scene)
        const sceneReady = scene.shots.filter((shot) => clipStatus(shot, now) === 'ready').length
        return (
          <section aria-label={sceneTitle(scene)} key={scene.id}>
            <h3 className="m-0 mb-2.5 flex flex-wrap items-baseline gap-x-2 text-sm font-semibold text-[#111827]">
              {sceneTitle(scene)}
              {names.length > 0 && (
                <span className="inline-flex items-center gap-1 text-xs font-normal text-[#6b7280]">
                  <Users aria-hidden="true" className="size-3.5" />
                  {t.storyboard.frames.sceneCharacters(names.join(', '))}
                </span>
              )}
              <span className="ml-auto text-xs font-normal text-[#9ca3af]">
                {sceneReady}/{scene.shots.length} clip xong
              </span>
            </h3>
            <ol className="m-0 list-none space-y-2.5 p-0">
              {scene.shots.map((shot) => {
                const status = clipStatus(shot, now)
                const isShotGenerating =
                  generating && (generatingShotNumbers.length === 0 || generatingShotNumbers.includes(shot.number))
                const shotCost = shotCostFor(shot)
                return (
                  <ClipCard
                    creditsPerShot={shotCost}
                    heading={scene.heading}
                    isGlobalGenerating={generating}
                    isJobGenerating={isShotGenerating}
                    key={shot.id}
                    maxModelDuration={activeApiModel?.max_duration_seconds ?? 15}
                    now={now}
                    onDownload={() => void download(shot, sceneTitle(scene))}
                    onGenerate={() => {
                      if (!ensureEnoughCredits(1, shotCost)) {
                        return
                      }
                      if (status === 'ready' || status === 'outdated') {
                        setConfirmRegenShot(shot.number)
                        return
                      }
                      onGenerateClips([shot.number], activeApiModel?.model_code)
                    }}
                    onPreview={() => openPreview(shot.number)}
                    onSelect={() => select(shot.number)}
                    onSelectVariant={
                      onSelectVideoVariant
                        ? (variantId) => onSelectVideoVariant(shot.number, variantId)
                        : undefined
                    }
                    projectId={projectId}
                    recording={recording.has(shot.number)}
                    selected={shot.number === selected}
                    shot={shot}
                    voiceCount={lines.filter((line) => line.shot.id === shot.id).length}
                  />
                )
              })}
            </ol>
          </section>
        )
      })}

      {preview && previewShot && (
        <ClipPreviewDialog
          aspectRatio={storyboard.aspectRatio}
          heading={previewScene?.heading ?? ''}
          key={preview.key}
          onClose={() => setPreview(null)}
          onNext={step(1)}
          onPrev={step(-1)}
          open
          sceneTitle={previewScene ? sceneTitle(previewScene) : ''}
          shot={previewShot}
        />
      )}

      <ConfirmDeleteDialog
        confirmLabel={v.regenerateAllCredits(regenerateTotalCredits)}
        description={v.regenerateAllBody(regenerable.length, regenerateTotalCredits, displayCredits)}
        onCancel={() => setConfirmAll(false)}
        onConfirm={() => {
          setConfirmAll(false)
          if (!ensureEnoughCredits(regenerable.length, regenerateTotalCredits)) {
            return
          }
          onGenerateClips(regenerable.map((shot) => shot.number), activeApiModel?.model_code)
        }}
        open={confirmAll}
        title={t.storyboard.video.regenerateTitle}
      />

      <ConfirmDeleteDialog
        confirmLabel={v.regenerateCredits(confirmRegenShotCost)}
        description={v.regenerateShotBody(confirmRegenShotCost, displayCredits)}
        onCancel={() => setConfirmRegenShot(null)}
        onConfirm={() => {
          const targetShot = confirmRegenShot
          setConfirmRegenShot(null)
          if (targetShot !== null && ensureEnoughCredits(1, confirmRegenShotCost)) {
            onGenerateClips([targetShot], activeApiModel?.model_code)
          }
        }}
        open={confirmRegenShot !== null}
        title={confirmRegenShot !== null ? v.regenerateShotTitle(confirmRegenShot) : v.regenerateShotTitleGeneric}
      />

      {exportOpen && (
        <ExportDialog
          activeExport={activeExport}
          initial={settings}
          now={now}
          onClose={() => onExportOpenChange(false)}
          onDownloadEdl={() => downloadEdl(storyboard, episodeLabel, `${slug(episodeLabel)}-ban-dung.edl`)}
          onStart={onStartExport}
          open
          storyboard={storyboard}
          voice={{ ready: voiceReady, total: lines.length }}
        />
      )}
    </div>
  )
}

type ClipCardProps = {
  projectId: string
  shot: Shot
  heading: string
  now: number
  creditsPerShot: number
  maxModelDuration?: number
  isGlobalGenerating?: boolean
  isJobGenerating?: boolean
  selected: boolean
  recording: boolean
  voiceCount: number
  onSelect: () => void
  onSelectVariant?: (variantId: string) => void
  onPreview: () => void
  onDownload: () => void
  onGenerate: () => void
}

/** Thẻ ngang của một cú máy: khung hình · thông tin · trạng thái clip · Xem / Tải / Tạo lại. */
function ClipCard({ projectId, shot, heading, now, creditsPerShot, maxModelDuration = 15, isGlobalGenerating = false, isJobGenerating = false, selected, recording, voiceCount, onSelect, onSelectVariant, onPreview, onDownload, onGenerate }: ClipCardProps) {
  const t = useT()
  const v = t.storyboard.video
  const status = isJobGenerating && !shot.clip?.videoUrl ? 'generating' : clipStatus(shot, now)
  const busy = status === 'queued' || status === 'generating'
  const progress = Math.round(clipProgress(shot, now) * 100)
  const lens = lensFor(shot.size)
  const hasKeyframe = Boolean(shot.image)
  const missingVoiceSync =
    Boolean(shot.dialogue?.trim() || shot.narration?.trim()) &&
    !(shot.voice?.dialogue?.audioUrl || shot.voice?.narration?.audioUrl)

  return (
    <li
      className={cn(
        'flex gap-3.5 rounded-xl border bg-white p-2.5 transition-[border-color,box-shadow] max-[560px]:flex-col',
        selected ? 'border-[#39b536] shadow-[0_0_0_3px_rgba(57,181,54,0.12)]' : status === 'failed' ? 'border-[#fecaca]' : 'border-[#eceef1]',
      )}
      id={`clip-${shot.number}`}
    >
      <button aria-label={v.select(shot.number)} className="relative w-[168px] shrink-0 overflow-hidden rounded-lg max-[560px]:w-full" onClick={onSelect} type="button">
        <ShotFrame className="[&>span]:hidden" heading={heading} shot={shot} />
        <span className="absolute bottom-1.5 left-1.5 rounded bg-black/60 px-1.5 py-0.5 text-2xs font-medium tabular-nums text-white">{formatClock(shot.duration)}</span>
        {busy && (
          <span className="absolute inset-0 grid place-items-center bg-white/65">
            <span className="flex flex-col items-center text-[11px] font-medium text-[#1e40af]">
              <LoaderCircle aria-hidden="true" className={cn('mb-1 size-5', status === 'generating' && 'animate-spin')} />
              {status === 'queued' ? t.storyboard.draft.status.queued : v.generatingPercent(progress)}
            </span>
          </span>
        )}
        {status === 'failed' && (
          <span className="absolute inset-0 grid place-items-center bg-[#fff7f7]/80">
            <span className="flex flex-col items-center text-[11px] font-medium text-[#991b1b]">
              <TriangleAlert aria-hidden="true" className="mb-1 size-5 text-[#dc2626]" />
              {t.storyboard.video.status.failed}
            </span>
          </span>
        )}
        {status === 'ready' && (
          <span className="absolute right-1.5 top-1.5 grid size-5 place-items-center rounded-full bg-[#39b536] text-white ring-2 ring-white">
            <Check aria-hidden="true" className="size-3" strokeWidth={3} />
          </span>
        )}
      </button>

      <div className="min-w-0 flex-1">
        <p className="m-0 text-[13px] text-[#6b7280]">
          <span className="font-semibold text-[#111827]">{v.shotLabel(shot.number)}</span>
          {selected && <span aria-hidden="true" className="mx-1 inline-block size-1.5 -translate-y-px rounded-full bg-[#39b536]" />}
          <span className="mx-1.5">·</span>
          <span className="font-medium text-[#198c22]">{shot.size}</span>
          <span className="mx-1.5">·</span>
          {v.seconds(shot.duration)}
        </p>
        <p className="mb-0 mt-1 line-clamp-2 text-[13px] leading-5 text-[#1f2937]" title={shot.description}>
          {shot.description}
        </p>
        {shot.assetRefs && shot.assetRefs.length > 0 && (
          <div className="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
            <span className="text-[#6b7280]">Tham chiếu:</span>
            {shot.assetRefs.map((ref) =>
              ref.approvedImageUrl ? (
                <Link
                  className="inline-flex items-center gap-1.5 rounded-full border border-[#d7efd5] bg-[#f6fbf5] py-0.5 pl-0.5 pr-2 text-[#166534] hover:border-[#39b536]"
                  key={ref.id}
                  title={`Ảnh tham chiếu nhân vật ${ref.name}`}
                  to={`/projects/${projectId}/characters/${ref.id}`}
                >
                  <img alt={ref.name} className="size-4 rounded-full object-cover" src={ref.approvedImageUrl} />
                  <span className="max-w-[120px] truncate font-medium">{ref.name}</span>
                </Link>
              ) : (
                <Link
                  className="inline-flex items-center gap-1 rounded-full border border-[#fde68a] bg-[#fffbeb] px-2 py-0.5 text-[#92400e] hover:border-[#f59e0b]"
                  key={ref.id}
                  title={`Nhân vật ${ref.name} chưa có ảnh mẫu — bấm để tạo ở Bước 4`}
                  to={`/projects/${projectId}/characters/${ref.id}`}
                >
                  <span className="max-w-[120px] truncate font-medium">{ref.name}</span>
                  <span>(chưa có ảnh)</span>
                </Link>
              ),
            )}
          </div>
        )}
        <div className="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
          <Chip className={STATUS[status].chip}>
            {status === 'ready' && shot.clip
              ? shot.clip.videoUrl
                ? v.aiVideoChip(shot.clip.durationSeconds ?? shot.duration)
                : v.clipDone(shot.clip.resolution)
              : status === 'generating'
                ? isJobGenerating
                  ? v.generatingAi
                  : v.generatingPercent(progress)
                : v.status[status]}
          </Chip>
          {!hasKeyframe && <Chip className="bg-[#fef2f2] text-[#b91c1c]">{v.needFrameChip}</Chip>}
          {missingVoiceSync && <Chip className="bg-[#fffbeb] text-[#b45309]">{v.voiceFirstChip}</Chip>}
          {voiceCount > 0 && <Chip className="bg-[#eff6ff] text-[#1d4ed8]">{v.dialogueLines(voiceCount)}</Chip>}
          {shot.duration > maxModelDuration && (
            <Chip className="bg-[#fffbeb] text-[#b45309]">
              Thoại {shot.duration}s &gt; giới hạn {maxModelDuration}s của model
            </Chip>
          )}
          <span className="text-[#9ca3af]">
            {shot.movement} · {lens.lens} · {lens.aperture}
            {shot.clip?.modelDisplayName && ` · ${shot.clip.modelDisplayName}`}
            {status === 'ready' && shot.clip && !shot.clip.videoUrl && ` · ${videoModelById(shot.clip.model).label} · clip ${shot.clip.length ?? 5}s · seed ${shot.clip.seed}`}
          </span>
        </div>
        {shot.videoVariants && shot.videoVariants.length > 1 && onSelectVariant && (
          <div className="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
            <span className="text-[#6b7280]">Biến thể:</span>
            {shot.videoVariants.map((variant, idx) => {
              const isActive = variant.id && shot.clip?.id === variant.id
              return (
                <button
                  className={cn(
                    'rounded-md border px-2 py-0.5 font-medium transition-colors',
                    isActive
                      ? 'border-[#39b536] bg-[#ecf8eb] text-[#198c22]'
                      : 'border-[#e5e7eb] bg-[#f9fafb] text-[#4b5563] hover:border-[#d1d5db]',
                  )}
                  key={variant.id ?? idx}
                  onClick={() => variant.id && onSelectVariant(variant.id)}
                  type="button"
                >
                  #{idx + 1} {variant.modelDisplayName || variant.model || 'Clip'} ({Math.round(variant.durationSeconds ?? shot.duration)}s)
                </button>
              )
            })}
          </div>
        )}
      </div>

      <div className="flex shrink-0 items-center gap-1 self-center max-[560px]:self-start">
        {status === 'ready' ? (
          <button
            className={cn(
              'inline-flex h-8 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors',
              selected ? 'border-[#39b536] bg-[#ecf8eb] text-[#198c22]' : 'border-[#e5e7eb] bg-white text-[#374151] hover:bg-[#f9fafb]',
            )}
            onClick={onPreview}
            type="button"
          >
            <Play aria-hidden="true" className="size-3.5" />
            Xem
          </button>
        ) : (
          <button
            className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-[#b9e3b6] bg-[#f6fbf5] px-3 text-xs font-medium text-[#198c22] hover:bg-[#ecf8eb] disabled:cursor-not-allowed disabled:border-[#e5e7eb] disabled:bg-[#f9fafb] disabled:text-[#9ca3af] disabled:opacity-70"
            disabled={busy || !hasKeyframe}
            onClick={onGenerate}
            title={!hasKeyframe ? v.needFrameTitle : undefined}
            type="button"
          >
            <Clapperboard aria-hidden="true" className="size-3.5" />
            {busy
              ? t.storyboard.video.busy
              : status === 'failed'
                ? t.storyboard.retryFree
                : status === 'outdated'
                  ? v.regenerateWithCredits(creditsPerShot)
                  : v.generateWithCredits(creditsPerShot)}
          </button>
        )}
        <IconButton disabled={status !== 'ready' || recording} label={recording ? v.preparingFile : v.download(shot.number)} onClick={onDownload}>
          {recording ? <LoaderCircle className="size-3.5 animate-spin" /> : <Download className="size-3.5" />}
        </IconButton>
        <IconButton disabled={status !== 'ready' || isGlobalGenerating} label={v.regenerateShot(shot.number)} onClick={onGenerate}>
          <RefreshCw className="size-3.5" />
        </IconButton>
      </div>
    </li>
  )
}

function Chip({ className, children }: { className: string; children: ReactNode }) {
  return <span className={cn('inline-flex h-5 items-center rounded px-1.5 font-medium', className)}>{children}</span>
}

function IconButton({ label, onClick, disabled, children }: { label: string; onClick: () => void; disabled: boolean; children: ReactNode }) {
  return (
    <button
      aria-label={label}
      className="grid size-8 place-items-center rounded-lg border border-[#e5e7eb] bg-white text-[#6b7280] transition-colors hover:bg-[#f9fafb] hover:text-[#111827] disabled:cursor-not-allowed disabled:opacity-40"
      disabled={disabled}
      onClick={onClick}
      title={label}
      type="button"
    >
      {children}
    </button>
  )
}
