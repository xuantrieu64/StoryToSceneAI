import { useState } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { CheckCircle2, Download, FileText, Film, LoaderCircle, TriangleAlert, X } from 'lucide-react'
import type { ApiFinalVideoRender } from '@/services/storyboardService'
import { cn } from '@/lib/utils'
import { clipStats, exportProgress, exportStatus } from '../lib/clips'
import { EXPORT_ASPECTS, EXPORT_QUALITIES, exportQualityLabel, formatDuration, totalDuration, type ExportSettings, type Storyboard } from '../lib/storyboard-storage'
import { intlLocale, useT } from '@/i18n'

type ExportDialogProps = {
  open: boolean
  storyboard: Storyboard
  initial: ExportSettings
  now: number
  /** Số câu đã có giọng / tổng số câu. */
  voice: { ready: number; total: number }
  activeExport?: ApiFinalVideoRender | null
  onClose: () => void
  onStart: (settings: ExportSettings) => void
  onDownloadEdl: () => void
}

const BACKEND_RESOLUTIONS = ['720p', '1080p'] as const

/** Thiết lập & xuất phim thành phẩm (ghép qua JSON2Video Assembly từ các cú máy + voice + phụ đề SRT). */
export function ExportDialog({ open, storyboard, initial, now, voice, activeExport = null, onClose, onStart, onDownloadEdl }: ExportDialogProps) {
  const sb = useT().storyboard
  const x = sb.exportDialog
  const [settings, setSettings] = useState<ExportSettings>({
    ...initial,
    resolution: initial.resolution === '1080p' ? '1080p' : '720p',
  })
  const stats = clipStats(storyboard, now)
  const fallbackStatus = exportStatus(storyboard, now)
  const fallbackJob = storyboard.exportJob

  const status = activeExport
    ? activeExport.render_status === 'PENDING' || activeExport.render_status === 'RENDERING'
      ? 'exporting'
      : activeExport.render_status === 'COMPLETED'
        ? 'done'
        : activeExport.render_status === 'FAILED'
          ? 'failed'
          : 'idle'
    : fallbackStatus

  const progress = activeExport
    ? activeExport.progress_percent
    : Math.round(exportProgress(storyboard, now) * 100)
  const missing = stats.total - stats.ready
  const allShotList = storyboard.scenes.flatMap((s) => s.shots)
  const withKeyframes = allShotList.filter((s) => Boolean(s.image || s.clip?.videoUrl)).length
  const missingKeyframes = stats.total - withKeyframes

  return (
    <Dialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/30" />
        <Dialog.Popup className="fixed left-1/2 top-1/2 z-50 flex max-h-[calc(100dvh-24px)] w-[min(calc(100vw-24px),560px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-white font-sans shadow-2xl outline-none">
          <header className="flex shrink-0 items-start justify-between gap-4 border-b border-[#f1f5f9] px-6 py-5">
            <div>
              <Dialog.Title className="m-0 text-lg font-bold text-[#111827]">{x.title}</Dialog.Title>
              <Dialog.Description className="m-0 mt-0.5 text-xs text-[#6b7280]">
                {x.summary(storyboard.scenes.length, stats.total, formatDuration(totalDuration(storyboard)))}
              </Dialog.Description>
            </div>
            <Dialog.Close aria-label={sb.close} className="grid size-8 shrink-0 place-items-center rounded-lg text-[#9ca3af] hover:bg-gray-50 hover:text-[#4b5563]">
              <X aria-hidden="true" className="size-5" />
            </Dialog.Close>
          </header>

          <div className="min-h-0 space-y-4 overflow-y-auto px-6 py-5">
            <Choice label={x.aspect} onChange={(aspect) => setSettings((current) => ({ ...current, aspect }))} options={EXPORT_ASPECTS} value={settings.aspect} disabled={status === 'exporting'} />
            <Choice
              label={x.resolution}
              onChange={(resolution) => setSettings((current) => ({ ...current, resolution }))}
              options={BACKEND_RESOLUTIONS}
              value={settings.resolution === '1080p' ? '1080p' : '720p'}
              disabled={status === 'exporting'}
            />
            <Choice format={exportQualityLabel} label={x.quality} onChange={(quality) => setSettings((current) => ({ ...current, quality }))} options={EXPORT_QUALITIES} value={settings.quality} disabled={status === 'exporting'} />

            {/* Mức sẵn sàng */}
            <div className="rounded-xl border border-[#eceef1] bg-[#fbfcfb] p-3.5 text-[13px] leading-5">
              <p className="m-0 flex items-center gap-2 text-[#111827]">
                <Film aria-hidden="true" className="size-4 text-[#39b536]" />
                <b className="font-semibold">
                  {stats.ready}/{stats.total}
                </b>{' '}
                {x.shotsWithClip}
                {stats.pending > 0 && <span className="text-[#6b7280]">{x.pending(stats.pending)}</span>}
              </p>
              <p className="m-0 mt-1 pl-6 text-[#6b7280]">
                {voice.total > 0 ? x.voices(voice.ready, voice.total) : x.noDialogue}
              </p>
              {missing > 0 && (
                <p className="mb-0 mt-2 flex gap-2 text-[#b45309]">
                  <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                  <span>
                    {missingKeyframes > 0
                      ? `${withKeyframes}/${stats.total} cú máy có khung hình/clip; ${missingKeyframes} cú máy chưa có ảnh Bước 6 sẽ hiện thẻ phân cảnh nền tối kèm lời thoại (nếu có) để xuất đủ toàn tập.`
                      : `${x.missing(missing)} (Cú máy chưa có video sẽ dùng khung hình Bước 6 kèm chuyển động nhẹ khi ghép).`}
                  </span>
                </p>
              )}
            </div>

            {/* Trạng thái xuất */}
            {status === 'exporting' && (
              <div aria-live="polite" className="rounded-xl border border-[#bfdbfe] bg-[#eff6ff] p-3.5 text-[13px] text-[#1e40af]">
                <p className="m-0 flex items-center gap-2 font-semibold">
                  <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
                  {x.exporting(progress)}
                </p>
                <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-white">
                  <div className="h-full rounded-full bg-[#3b82f6] transition-[width] duration-500" style={{ width: `${progress}%` }} />
                </div>
              </div>
            )}

            {status === 'failed' && activeExport && (
              <div aria-live="polite" className="rounded-xl border border-[#fecaca] bg-[#fef2f2] p-3.5 text-[13px] text-[#991b1b]">
                <p className="m-0 flex items-center gap-2 font-semibold">
                  <TriangleAlert aria-hidden="true" className="size-4" />
                  Xuất phim thất bại
                </p>
                {activeExport.error_message && (
                  <p className="mb-0 mt-1 text-xs">{activeExport.error_message}</p>
                )}
              </div>
            )}

            {status === 'done' && (
              <div aria-live="polite" className="rounded-xl border border-[#b9e3b6] bg-[#ecf8eb] p-3.5 text-[13px] text-[#14532d]">
                <p className="m-0 flex items-center gap-2 font-semibold">
                  <CheckCircle2 aria-hidden="true" className="size-4" />
                  {x.done}
                </p>
                {activeExport?.final_video_url ? (
                  <>
                    <video
                      className="mt-2.5 aspect-video w-full rounded-lg bg-black"
                      controls
                      preload="metadata"
                      src={activeExport.final_video_url}
                    />
                    <p className="mb-0 mt-2 text-xs text-[#166534]">
                      {activeExport.settings?.resolution || settings.resolution} · {activeExport.settings?.aspect || settings.aspect} ·{' '}
                      {activeExport.total_duration_seconds ? `${activeExport.total_duration_seconds}s` : formatDuration(totalDuration(storyboard))}
                      {activeExport.stats?.total_scenes ? ` · ${activeExport.stats.total_scenes}/${stats.total} cú máy` : ''}
                    </p>
                    <div className="mt-2.5 flex flex-wrap gap-2">
                      <a
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#198c22] px-3 text-xs font-medium text-white no-underline hover:bg-[#157a1c]"
                        download
                        href={activeExport.final_video_url}
                        rel="noopener noreferrer"
                        target="_blank"
                      >
                        <Download aria-hidden="true" className="size-3.5" />
                        Tải video MP4
                      </a>
                      {activeExport.srt_subtitle_url && (
                        <a
                          className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-[#86cf83] bg-white px-3 text-xs font-medium text-[#198c22] no-underline hover:bg-[#f6fbf5]"
                          download
                          href={activeExport.srt_subtitle_url}
                          rel="noopener noreferrer"
                          target="_blank"
                        >
                          <FileText aria-hidden="true" className="size-3.5" />
                          Tải phụ đề (.srt)
                        </a>
                      )}
                      <button
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg border border-[#86cf83] bg-white px-3 text-xs font-medium text-[#198c22] hover:bg-[#f6fbf5]"
                        onClick={onDownloadEdl}
                        type="button"
                      >
                        <Download aria-hidden="true" className="size-3.5" />
                        {x.downloadEdl}
                      </button>
                    </div>
                  </>
                ) : (
                  fallbackJob && (
                    <>
                      <p className="mb-0 mt-1 pl-6">
                        {fallbackJob.settings.resolution} · {fallbackJob.settings.aspect} · {exportQualityLabel(fallbackJob.settings.quality)} · {fallbackJob.clipsReady}/{fallbackJob.clipsTotal} clip ·{' '}
                        {new Date(fallbackJob.startedAt + fallbackJob.durationMs).toLocaleTimeString(intlLocale(), { hour: '2-digit', minute: '2-digit' })}
                      </p>
                      <button
                        className="mt-2.5 inline-flex h-8 items-center gap-1.5 rounded-lg border border-[#86cf83] bg-white px-3 text-xs font-medium text-[#198c22] hover:bg-[#f6fbf5]"
                        onClick={onDownloadEdl}
                        type="button"
                      >
                        <Download aria-hidden="true" className="size-3.5" />
                        {x.downloadEdl}
                      </button>
                    </>
                  )
                )}
              </div>
            )}
          </div>

          <footer className="flex shrink-0 items-center justify-end gap-3 border-t border-[#f1f5f9] bg-[#f9fafb] px-6 py-4">
            <button className="min-h-10 rounded-lg border border-[#d1d5db] bg-white px-5 text-sm font-semibold text-[#374151] hover:bg-gray-50" onClick={onClose} type="button">
              {sb.close}
            </button>
            <button
              className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white shadow-sm hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:opacity-50"
              disabled={status === 'exporting' || withKeyframes === 0}
              onClick={() => onStart(settings)}
              type="button"
            >
              <Film aria-hidden="true" className="size-4" />
              {status === 'done' ? x.reexport : x.confirm}
            </button>
          </footer>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

function Choice<T extends string>({ label, options, value, onChange, disabled, format = (option) => option }: { label: string; options: readonly T[]; value: T; onChange: (value: T) => void; disabled: boolean; format?: (option: T) => string }) {
  return (
    <div>
      <p className="m-0 mb-1.5 text-xs font-bold text-[#334155]">{label}</p>
      <div aria-label={label} className="inline-flex flex-wrap rounded-lg bg-[#f3f4f6] p-1" role="radiogroup">
        {options.map((option) => (
          <button
            aria-checked={option === value}
            className={cn(
              'h-8 rounded-md px-3.5 text-[13px] transition-colors disabled:cursor-not-allowed',
              option === value ? 'bg-white font-semibold text-[#111827] shadow-sm' : 'text-[#6b7280] hover:text-[#374151]',
            )}
            disabled={disabled}
            key={option}
            onClick={() => onChange(option)}
            role="radio"
            type="button"
          >
            {format(option)}
          </button>
        ))}
      </div>
    </div>
  )
}
