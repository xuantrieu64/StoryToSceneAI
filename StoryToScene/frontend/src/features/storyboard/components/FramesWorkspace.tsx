import { useState, type ReactNode } from 'react'
import { Image as ImageIcon, ImagePlus, LoaderCircle, PencilLine, RefreshCw, TriangleAlert, Users } from 'lucide-react'
import { TierToggle } from '@/features/characters/components/TierToggle'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'
import { generationTierLabel, generationTierLimit, remainingToday } from '@/features/characters/lib/generation-usage'
import type { ApiProjectAsset, ImageQuotaSummary } from '@/services/characterService'
import { cn } from '@/lib/utils'
import { frameProgress, frameStats, frameStatus, shotsMissingFrames, TIER_DESCRIPTIONS, type FrameStatus } from '../lib/frames'
import { allShots, sceneCharacters, sceneTitle, type Shot, type Storyboard } from '../lib/storyboard-storage'
import { FrameCharacterPanel } from './FrameCharacterPanel'
import { ShotFrame } from './ShotFrame'
import { useT } from '@/i18n'

type FramesWorkspaceProps = {
  projectId: string
  storyboard: Storyboard
  now: number
  tier: GenerationTierId
  quota?: ImageQuotaSummary | null
  characterAssets?: ApiProjectAsset[]
  charactersLoading?: boolean
  generating?: boolean
  progress?: number | null
  onTierChange: (tier: GenerationTierId) => void
  onCharacterAssetsChange?: (assets: ApiProjectAsset[]) => void
  onQuotaChange?: (quota: ImageQuotaSummary) => void
  /** Tạo (hoặc tạo lại) ảnh cho các cú máy. */
  onGenerate: (shotNumbers: number[]) => void
  /** Chọn lại biến thể khung hình đã tạo cho một cú máy. */
  onSelectVariant?: (shotNumber: number, variantId: string) => Promise<void> | void
  /** Mở hộp sửa chi tiết cú máy (đổi mô tả, tải ảnh…). */
  onEditShot: (shotNumber: number) => void
  /** Nhân vật thay đổi (thêm / sửa / xóa / ảnh mẫu) → đọc lại dữ liệu. */
  onCharactersChanged: () => void
  /** Chọn nhân vật xuất hiện trong một cú máy. */
  onShotCharactersChange: (shotNumber: number, names: string[]) => boolean
}

/**
 * Bước 6 – Khung hình (dùng chung cho tab "Khung hình" ở mục 5 và mục 6 trên Sidebar):
 * chọn chất lượng · nhân vật & ảnh mẫu · tiến độ · thẻ khung hình theo cảnh / cú máy của bảng phân cảnh.
 */
export function FramesWorkspace({ projectId, storyboard, now, tier, quota, characterAssets, charactersLoading = false, generating = false, progress = null, onTierChange, onCharacterAssetsChange, onQuotaChange, onGenerate, onSelectVariant, onEditShot, onCharactersChanged, onShotCharactersChange }: FramesWorkspaceProps) {
  const t = useT()
  const [selectingShot, setSelectingShot] = useState<number | null>(null)
  const stats = frameStats(storyboard, now)
  const tierLabel = generationTierLabel(tier).toLocaleLowerCase('vi')
  const remaining = quota ? quota[tier].remaining : remainingToday(tier)
  const limit = quota ? quota[tier].limit : generationTierLimit(tier)
  const missing = shotsMissingFrames(storyboard, now)
  const jobPercent = progress !== null ? Math.min(100, Math.max(0, progress)) : null
  const progressBarPercent = generating && jobPercent !== null ? jobPercent : (stats.ready / Math.max(1, stats.total)) * 100
  /** Thứ tự trong hàng chờ (nhãn "Chờ tạo · thứ k"). */
  const queue = allShots(storyboard)
    .filter((shot) => frameStatus(shot, now) === 'queued')
    .sort((a, b) => (a.frame?.startedAt ?? 0) - (b.frame?.startedAt ?? 0))
    .map((shot) => shot.number)

  return (
    <div className="space-y-4">
      {/* Chất lượng + lượt còn lại */}
      <section aria-label={t.storyboard.frames.quality} className="rounded-xl border border-[#eceef1] bg-white p-4">
        <TierToggle onChange={onTierChange} quota={quota} tier={tier} />
        <p className="mb-0 mt-2.5 text-xs leading-5 text-[#6b7280]">
          {TIER_DESCRIPTIONS[tier]}{t.storyboard.frames.perImage(tierLabel)}
        </p>
      </section>

      <FrameCharacterPanel
        assets={characterAssets}
        loading={charactersLoading}
        onAssetsChange={onCharacterAssetsChange}
        onChanged={onCharactersChanged}
        onQuotaChange={onQuotaChange}
        onShotCharactersChange={onShotCharactersChange}
        projectId={projectId}
        quota={quota}
        storyboard={storyboard}
        tier={tier}
      />

      {/* Tổng hợp: x/y cú máy có ảnh · lượt còn lại · tạo cho các cú máy còn thiếu */}
      <section aria-label={t.storyboard.frames.progress} aria-live="polite" className="rounded-xl border border-[#eceef1] bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
          <div className="flex min-w-0 items-start gap-3">
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[#ecf8eb] text-[#39b536]">
              {generating || stats.pending > 0 ? <LoaderCircle aria-hidden="true" className="size-[18px] animate-spin" /> : <ImageIcon aria-hidden="true" className="size-[18px]" />}
            </span>
            <div className="min-w-0">
              <p className="m-0 text-[15px] text-[#111827]">
                <b className="font-semibold">
                  {stats.ready}/{stats.total}
                </b>{' '}
                {t.storyboard.frames.shotsWithImage}
                {generating && jobPercent !== null && (
                  <span className="text-[13px] font-medium text-[#198c22]">{t.storyboard.frames.jobProgress(jobPercent)}</span>
                )}
                {!generating && stats.pending > 0 && <span className="text-[13px] text-[#6b7280]">{t.storyboard.frames.pending(stats.pending, stats.secondsLeft)}</span>}
              </p>
              <p className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">
                {t.storyboard.frames.usageLead(tierLabel)}{' '}
                <b className={cn('font-semibold', remaining === 0 ? 'text-[#dc2626]' : 'text-[#111827]')}>
                  {remaining}/{limit}
                </b>{' '}
                {t.storyboard.frames.usageTail}
                {stats.failed > 0 && <span className="text-[#dc2626]">{t.storyboard.frames.failed(stats.failed)}</span>}
              </p>
            </div>
          </div>
          <button
            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#39b536] bg-white px-3.5 text-[13px] font-medium text-[#198c22] transition-colors hover:bg-[#ecf8eb] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:border-[#e5e7eb] disabled:text-[#9ca3af] disabled:hover:bg-white"
            disabled={generating || missing.length === 0 || (remaining === 0 && stats.failed === 0)}
            onClick={() => onGenerate(missing)}
            type="button"
          >
            <ImagePlus aria-hidden="true" className="size-4" />
            {generating
              ? t.storyboard.frames.generatingJob(jobPercent ?? 0)
              : missing.length > 0
                ? t.storyboard.frames.generateMissing(missing.length, tierLabel)
                : stats.pending > 0
                  ? t.storyboard.frames.generatingRest
                  : t.storyboard.frames.allDone}
          </button>
        </div>
        <div
          aria-label={generating && jobPercent !== null ? t.storyboard.frames.jobProgressLabel(jobPercent) : t.storyboard.frames.progressLabel(stats.ready, stats.total)}
          aria-valuemax={generating && jobPercent !== null ? 100 : stats.total}
          aria-valuemin={0}
          aria-valuenow={generating && jobPercent !== null ? jobPercent : stats.ready}
          className="mt-3.5 h-1.5 overflow-hidden rounded-full bg-[#eef2ee]"
          role="progressbar"
        >
          <div className="h-full rounded-full bg-[#39b536] transition-[width] duration-500" style={{ width: `${progressBarPercent}%` }} />
        </div>
      </section>

      {/* Khung hình theo cảnh */}
      <div className="@container space-y-6 pt-1">
        {storyboard.scenes.map((scene) => {
          const names = sceneCharacters(scene)
          return (
            <section aria-label={sceneTitle(scene)} key={scene.id}>
              <h3 className="m-0 mb-3 flex flex-wrap items-baseline gap-x-2 text-sm font-semibold text-[#111827]">
                {sceneTitle(scene)}
                {names.length > 0 && (
                  <span className="inline-flex items-center gap-1 text-xs font-normal text-[#6b7280]">
                    <Users aria-hidden="true" className="size-3.5" />
                    {t.storyboard.frames.sceneCharacters(names.join(', '))}
                  </span>
                )}
              </h3>
              <ol className="m-0 grid list-none grid-cols-1 gap-3 p-0 @md:grid-cols-2 @min-[620px]:grid-cols-3">
                {scene.shots.map((shot) => (
                  <FrameCard
                    heading={scene.heading}
                    key={shot.id}
                    now={now}
                    onEdit={() => onEditShot(shot.number)}
                    onGenerate={() => onGenerate([shot.number])}
                    onSelectVariant={
                      onSelectVariant
                        ? async (variantId) => {
                            setSelectingShot(shot.number)
                            try {
                              await onSelectVariant(shot.number, variantId)
                            } finally {
                              setSelectingShot((curr) => (curr === shot.number ? null : curr))
                            }
                          }
                        : undefined
                    }
                    queuePosition={queue.indexOf(shot.number) + 1}
                    selectingVariant={selectingShot === shot.number}
                    shot={shot}
                    tierLabel={tierLabel}
                  />
                ))}
              </ol>
            </section>
          )
        })}
      </div>
    </div>
  )
}

type FrameCardProps = {
  shot: Shot
  heading: string
  now: number
  tierLabel: string
  queuePosition: number
  selectingVariant: boolean
  onGenerate: () => void
  onEdit: () => void
  onSelectVariant?: (variantId: string) => void
}

/** Nhãn: `t.storyboard.frames.status[status]`. */
const STATUS_CHIP: Record<FrameStatus, { className: string }> = {
  none: { className: 'bg-[#f3f4f6] text-[#6b7280]' },
  queued: { className: 'bg-[#fffbeb] text-[#b45309]' },
  generating: { className: 'bg-[#eff6ff] text-[#1d4ed8]' },
  ready: { className: 'bg-[#ecf8eb] text-[#198c22]' },
  failed: { className: 'bg-[#fef2f2] text-[#dc2626]' },
}

/** Thẻ khung hình của một cú máy – trạng thái riêng: chưa tạo · chờ · đang tạo (tiến độ) · đã có ảnh · lỗi. */
function FrameCard({ shot, heading, now, tierLabel, queuePosition, selectingVariant, onGenerate, onEdit, onSelectVariant }: FrameCardProps) {
  const t = useT()
  const status: FrameStatus = shot.image ? 'ready' : frameStatus(shot, now)
  const busy = status === 'queued' || status === 'generating'
  const progress = Math.round(frameProgress(shot, now) * 100)
  const badge = t.storyboard.frames.badge(shot.number, shot.size, shot.duration)

  return (
    <li
      aria-busy={busy}
      className={cn('flex min-w-0 flex-col rounded-xl border bg-white p-2.5', status === 'failed' ? 'border-[#fecaca]' : 'border-[#eceef1]')}
      id={`frame-${shot.number}`}
    >
      <div className="relative">
        {status === 'ready' ? (
          <ShotFrame heading={heading} shot={shot} />
        ) : status === 'failed' ? (
          <div className="grid aspect-video w-full place-items-center rounded-lg border border-dashed border-[#fecaca] bg-[#fff7f7] text-center">
            <span className="flex flex-col items-center px-3">
              <TriangleAlert aria-hidden="true" className="size-6 text-[#dc2626]" />
              <span className="mt-1.5 text-[13px] font-semibold text-[#991b1b]">{t.storyboard.frames.createFailed}</span>
              <button
                className="mt-2 inline-flex h-7 items-center gap-1 rounded-md bg-white px-2.5 text-xs font-medium text-[#991b1b] ring-1 ring-[#fecaca] transition-colors hover:bg-[#fef2f2] focus-visible:outline-2 focus-visible:outline-[#dc2626]"
                onClick={onGenerate}
                type="button"
              >
                <RefreshCw aria-hidden="true" className="size-3.5" />
                {t.storyboard.retryFree}
              </button>
            </span>
          </div>
        ) : busy ? (
          <div className="grid aspect-video w-full place-items-center rounded-lg border border-dashed border-[#d6efd5] bg-[#f6fbf5] text-center">
            <span className="flex w-full flex-col items-center px-6">
              <LoaderCircle aria-hidden="true" className={cn('size-6 text-[#39b536]', status === 'generating' ? 'animate-spin' : 'opacity-50')} />
              <span className="mt-1.5 text-[13px] font-semibold text-[#111827]">{status === 'queued' ? t.storyboard.frames.queuedAt(queuePosition) : t.storyboard.frames.generatingPercent(progress)}</span>
              <span
                aria-label={t.storyboard.frames.progressPercent(progress)}
                aria-valuemax={100}
                aria-valuemin={0}
                aria-valuenow={progress}
                className="mt-2 block h-1 w-full max-w-[160px] overflow-hidden rounded-full bg-[#e5efe4]"
                role="progressbar"
              >
                <span className="block h-full rounded-full bg-[#39b536] transition-[width] duration-500" style={{ width: `${progress}%` }} />
              </span>
            </span>
          </div>
        ) : (
          <button
            aria-label={t.storyboard.frames.generateFor(shot.number)}
            className="grid aspect-video w-full place-items-center rounded-lg border border-dashed border-[#d6efd5] bg-[#f6fbf5] text-center transition-colors hover:bg-[#ecf8eb] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
            onClick={onGenerate}
            type="button"
          >
            <span className="flex flex-col items-center">
              <ImagePlus aria-hidden="true" className="size-6 text-[#39b536]" />
              <span className="mt-1.5 text-[13px] font-semibold text-[#111827]">{t.storyboard.frames.generate}</span>
              <span className="text-[11px] text-[#6b7280]">{t.storyboard.frames.oneCredit(tierLabel)}</span>
            </span>
          </button>
        )}
        <span className="pointer-events-none absolute right-1.5 top-1.5 rounded bg-black/55 px-1.5 py-0.5 text-2xs font-medium text-white">{badge}</span>
      </div>

      <p className="mb-0 mt-2.5 line-clamp-2 px-1 text-[13px] leading-5 text-[#1f2937]" title={shot.description}>
        {shot.description}
      </p>

      {shot.imageVariants && shot.imageVariants.length > 1 && onSelectVariant && (
        <div className="mt-2 flex flex-wrap items-center gap-1.5 px-1">
          <span className="text-[11px] font-medium text-[#6b7280]">{t.storyboard.frames.variantsLabel}</span>
          {shot.imageVariants.map((variant, idx) => {
            const isActive = shot.activeImageVariantId
              ? shot.activeImageVariantId === variant.id
              : shot.image === variant.imageUrl
            return (
              <button
                aria-label={t.storyboard.frames.variantOption(idx + 1, variant.tier)}
                aria-pressed={isActive}
                className={cn(
                  'inline-flex items-center gap-1 rounded-md border p-0.5 pr-1.5 text-[11px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                  isActive
                    ? 'border-[#39b536] bg-[#ecf8eb] text-[#198c22] ring-1 ring-[#39b536]/30'
                    : 'border-[#e5e7eb] bg-[#f9fafb] text-[#4b5563] hover:border-[#b9e3b6] hover:bg-white',
                )}
                disabled={selectingVariant || busy}
                key={variant.id}
                onClick={() => !isActive && onSelectVariant(variant.id)}
                title={t.storyboard.frames.variantOption(idx + 1, variant.tier)}
                type="button"
              >
                <img alt="" className="h-5 w-8 rounded-xs object-cover" src={variant.imageUrl} />
                <span>v{idx + 1}</span>
              </button>
            )
          })}
        </div>
      )}

      <div className="mt-auto flex items-center justify-between gap-2 px-1 pt-2.5">
        <span className={cn('inline-flex h-5 shrink-0 items-center rounded px-1.5 text-[11px] font-medium', STATUS_CHIP[status].className)}>
          {status === 'generating' ? `${t.storyboard.frames.status.generating} ${progress}%` : t.storyboard.frames.status[status]}
        </span>
        <span className="min-w-0 flex-1 truncate text-[11px] text-[#9ca3af]">
          {shot.movement}
          {shot.characters.length > 0 && ` · ${shot.characters.join(', ')}`}
        </span>
        <span className="flex shrink-0 gap-0.5">
          {status === 'none' && (
            <CardAction label={t.storyboard.frames.generateShot(shot.number)} onClick={onGenerate}>
              <ImagePlus className="size-3.5" />
            </CardAction>
          )}
          {status === 'ready' && (
            <CardAction label={t.storyboard.frames.regenerateShot(shot.number)} onClick={onGenerate}>
              <RefreshCw className="size-3.5" />
            </CardAction>
          )}
          <CardAction disabled={busy} label={t.storyboard.frames.editShot(shot.number)} onClick={onEdit}>
            <PencilLine className="size-3.5" />
          </CardAction>
        </span>
      </div>
    </li>
  )
}

function CardAction({ label, onClick, disabled = false, children }: { label: string; onClick: () => void; disabled?: boolean; children: ReactNode }) {
  return (
    <button
      aria-label={label}
      className="grid size-7 place-items-center rounded-md text-[#6b7280] transition-colors hover:bg-[#f3f4f6] hover:text-[#111827] focus-visible:outline-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:opacity-40"
      disabled={disabled}
      onClick={onClick}
      title={label}
      type="button"
    >
      {children}
    </button>
  )
}
