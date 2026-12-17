import { useEffect, useRef, useState } from 'react'
import { Pause, Play, Volume2, VolumeX } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

const WAVE_BARS = [35, 65, 45, 85, 55, 95, 40, 75, 60, 90, 48, 78, 36, 88, 52, 72, 42, 68, 50, 82, 38, 60]

function formatSeconds(sec: number): string {
  if (!Number.isFinite(sec) || sec < 0) return '0:00'
  const whole = Math.floor(sec)
  const mins = Math.floor(whole / 60)
  const secs = whole % 60
  return `${mins}:${secs.toString().padStart(2, '0')}`
}

type VoiceWaveformPlayerProps = {
  url: string | null
  playing?: boolean
  onPlayToggle?: (nextPlaying: boolean) => void
  variant?: 'compact' | 'card'
  className?: string
}

/**
 * Trình phát âm thanh nghe thử kèm thanh sóng âm tương tác.
 * Bọc component nội bộ theo `key={url ?? 'none'}` để reset state sạch khi URL thay đổi.
 */
export function VoiceWaveformPlayer(props: VoiceWaveformPlayerProps) {
  return <VoiceWaveformInner key={props.url ?? 'no-audio'} {...props} />
}

function VoiceWaveformInner({
  url,
  playing: controlledPlaying,
  onPlayToggle,
  variant = 'compact',
  className,
}: VoiceWaveformPlayerProps) {
  const t = useT().admin.voices.table
  const audioRef = useRef<HTMLAudioElement | null>(null)
  const [internalPlaying, setInternalPlaying] = useState(false)
  const [muted, setMuted] = useState(false)
  const [currentTime, setCurrentTime] = useState(0)
  const [duration, setDuration] = useState(0)
  const [loadFailed, setLoadFailed] = useState(false)

  const isControlled = controlledPlaying !== undefined
  const isPlaying = isControlled ? controlledPlaying : internalPlaying

  useEffect(() => {
    const audio = audioRef.current
    if (!audio || !url) return

    if (isPlaying) {
      const p = audio.play()
      if (p) {
        p.catch(() => {
          if (isControlled) onPlayToggle?.(false)
          else setInternalPlaying(false)
        })
      }
    } else {
      audio.pause()
    }
  }, [isPlaying, url, isControlled, onPlayToggle])

  if (!url) {
    return <span className={cn('text-xs text-slate-400 italic', className)}>{t.noPreview}</span>
  }

  const togglePlay = () => {
    if (loadFailed) return
    const next = !isPlaying
    if (isControlled) onPlayToggle?.(next)
    else setInternalPlaying(next)
  }

  const toggleMute = () => {
    const audio = audioRef.current
    const next = !muted
    if (audio) audio.muted = next
    setMuted(next)
  }

  const seekTo = (ratio: number) => {
    const audio = audioRef.current
    if (!audio || !duration) return
    audio.currentTime = Math.max(0, Math.min(duration, ratio * duration))
    setCurrentTime(audio.currentTime)
  }

  const progress = duration > 0 ? Math.min(1, currentTime / duration) : 0
  const bars = variant === 'card' ? WAVE_BARS : WAVE_BARS.slice(0, 16)

  if (variant === 'card') {
    return (
      <div className={cn('w-full space-y-3', className)}>
        <audio
          ref={audioRef}
          src={url}
          preload="metadata"
          onLoadedMetadata={(e) => {
            setDuration(e.currentTarget.duration || 0)
            setLoadFailed(false)
          }}
          onTimeUpdate={(e) => setCurrentTime(e.currentTarget.currentTime)}
          onEnded={() => {
            setCurrentTime(0)
            if (isControlled) onPlayToggle?.(false)
            else setInternalPlaying(false)
          }}
          onError={() => setLoadFailed(true)}
        />

        {/* Bars */}
        <div
          role="slider"
          aria-label={t.play}
          aria-valuemin={0}
          aria-valuemax={Math.round(duration)}
          aria-valuenow={Math.round(currentTime)}
          tabIndex={0}
          onClick={(e) => {
            const rect = e.currentTarget.getBoundingClientRect()
            seekTo((e.clientX - rect.left) / rect.width)
          }}
          onKeyDown={(e) => {
            if (e.key === 'ArrowRight') seekTo(Math.min(1, progress + 0.1))
            if (e.key === 'ArrowLeft') seekTo(Math.max(0, progress - 0.1))
          }}
          className="flex h-10 cursor-pointer items-center justify-center gap-1 px-2"
        >
          {bars.map((heightPct, idx) => {
            const active = idx / bars.length <= progress
            return (
              <span
                key={idx}
                style={{ height: `${heightPct}%` }}
                className={cn(
                  'w-1 rounded-full transition-colors',
                  active ? 'bg-admin-primary' : 'bg-slate-300',
                )}
              />
            )
          })}
        </div>

        {/* Controls row */}
        <div className="flex items-center gap-3">
          <button
            type="button"
            onClick={togglePlay}
            disabled={loadFailed}
            aria-label={isPlaying ? t.pause : t.play}
            className="grid size-9 shrink-0 place-items-center rounded-full bg-slate-900 text-white shadow-xs transition hover:bg-slate-800 disabled:opacity-40"
          >
            {isPlaying ? <Pause aria-hidden="true" className="size-4" /> : <Play aria-hidden="true" className="ml-0.5 size-4" />}
          </button>

          <div className="flex flex-1 items-center gap-2.5">
            <span className="text-xs font-medium text-slate-600 tabular-nums">
              {formatSeconds(currentTime)} / {formatSeconds(duration)}
            </span>
            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-200">
              <div className="h-full rounded-full bg-admin-primary transition-all" style={{ width: `${progress * 100}%` }} />
            </div>
          </div>

          <button
            type="button"
            onClick={toggleMute}
            aria-label={muted ? t.unmute : t.mute}
            className="grid size-7 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800"
          >
            {muted ? <VolumeX aria-hidden="true" className="size-4" /> : <Volume2 aria-hidden="true" className="size-4" />}
          </button>
        </div>

        {loadFailed && <p className="text-center text-xs text-rose-600">{t.previewError}</p>}
      </div>
    )
  }

  return (
    <div className={cn('inline-flex items-center gap-2.5', className)}>
      <audio
        ref={audioRef}
        src={url}
        preload="metadata"
        onLoadedMetadata={(e) => {
          setDuration(e.currentTarget.duration || 0)
          setLoadFailed(false)
        }}
        onTimeUpdate={(e) => setCurrentTime(e.currentTarget.currentTime)}
        onEnded={() => {
          setCurrentTime(0)
          if (isControlled) onPlayToggle?.(false)
          else setInternalPlaying(false)
        }}
        onError={() => setLoadFailed(true)}
      />

      <button
        type="button"
        onClick={togglePlay}
        disabled={loadFailed}
        aria-label={isPlaying ? t.pause : t.play}
        title={loadFailed ? t.previewError : isPlaying ? t.pause : t.play}
        className={cn(
          'grid size-8 shrink-0 place-items-center rounded-full text-white shadow-xs transition disabled:opacity-40',
          isPlaying ? 'bg-admin-primary hover:bg-admin-primary-hover' : 'bg-slate-900 hover:bg-slate-800',
        )}
      >
        {isPlaying ? <Pause aria-hidden="true" className="size-3.5" /> : <Play aria-hidden="true" className="ml-0.5 size-3.5" />}
      </button>

      {/* Mini clickable waveform */}
      <div
        onClick={(e) => {
          const rect = e.currentTarget.getBoundingClientRect()
          seekTo((e.clientX - rect.left) / rect.width)
        }}
        className="flex h-6 cursor-pointer items-center gap-[3px]"
      >
        {bars.map((heightPct, idx) => {
          const active = idx / bars.length <= progress
          return (
            <span
              key={idx}
              style={{ height: `${heightPct}%` }}
              className={cn('w-[2.5px] rounded-full transition-colors', active ? 'bg-admin-primary' : 'bg-slate-300')}
            />
          )
        })}
      </div>

      <span className="min-w-[66px] text-xs font-medium text-slate-600 tabular-nums">
        {loadFailed ? '—' : `${formatSeconds(currentTime)} / ${formatSeconds(duration)}`}
      </span>

      <button
        type="button"
        onClick={toggleMute}
        aria-label={muted ? t.unmute : t.mute}
        className="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
      >
        {muted ? <VolumeX aria-hidden="true" className="size-3.5" /> : <Volume2 aria-hidden="true" className="size-3.5" />}
      </button>
    </div>
  )
}
