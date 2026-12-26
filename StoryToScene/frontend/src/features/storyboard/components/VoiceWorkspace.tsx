import { useEffect, useRef, useState, type ReactNode } from 'react'
import { getT, intlLocale, useT } from '@/i18n'
import { toast } from 'sonner'
import { AudioLines, BookOpen, Check, Download, LoaderCircle, Mic, Pause, PencilLine, Play, RefreshCw, Users, Volume2 } from 'lucide-react'
import { nameKey } from '@/features/characters/lib/character-storage'
import { getApprovedAssetImage, type ApiProjectAsset } from '@/services/characterService'
import { cn } from '@/lib/utils'
import type { ApiTtsVoice, VoiceWorkspaceData } from '@/services/storyboardService'
import { sceneCharacters, sceneTitle, type Storyboard } from '../lib/storyboard-storage'
import {
  estimateSeconds,
  lineRender,
  sceneVoiceLines,
  speakersOf,
  voiceLines,
  voiceStatusFromBackend,
  type SpeakerBackendSetting,
  type VoiceLine,
  type VoiceStatus,
} from '../lib/voice'
import { NARRATOR, speakerKey, VOICE_SPEEDS, type VoiceSpeed } from '../lib/voice-settings'
import { CharacterSampleImage } from './CharacterSampleImage'

type VoiceWorkspaceProps = {
  storyboard: Storyboard
  voiceWorkspace: VoiceWorkspaceData | null
  characterAssets?: ApiProjectAsset[]
  generating: boolean
  generatingShotNumbers: number[]
  progress?: number | null
  activeJobId?: string | null
  /** Đọc (hoặc đọc lại) các câu. */
  onRead: (lines: VoiceLine[]) => void
  /** Sửa lời của một câu (ghi vào cú máy của bảng phân cảnh); false = không lưu được. */
  onSaveLineText: (line: VoiceLine, text: string) => boolean
  /** Đổi người nói của câu thoại sang nhân vật khác (kể cả nhân vật mới tạo/đổi tên). */
  onChangeSpeaker?: (line: VoiceLine, speakerName: string) => boolean
  /** Cập nhật giọng hoặc tốc độ cho người nói (lưu xuống DB). */
  onUpdateSetting: (payload: {
    speaker_type: 'narrator' | 'character'
    asset_id?: string | null
    speaker_name?: string | null
    tts_voice_id: number
    speed_rate: VoiceSpeed
  }) => Promise<void>
}

const formatNumber = (value: number) => value.toLocaleString(intlLocale())

function formatAudioClock(totalSeconds: number): string {
  const safe = Math.max(0, Math.round(totalSeconds))
  const mins = Math.floor(safe / 60)
  const secs = safe % 60
  return `${mins}:${String(secs).padStart(2, '0')}`
}

const VOICE_PLAY_EVENT = 'storytoscene:voice-line-play'

/** Nhãn giới tính giọng đọc theo ngôn ngữ giao diện hiện tại (đọc tại thời điểm truy cập). */
const GENDER_LABEL: Record<string, string> = {
  get female() { return getT().storyboard.voice.gender.female },
  get male() { return getT().storyboard.voice.gender.male },
  get neutral() { return getT().storyboard.voice.gender.neutral },
}

/**
 * Bước 7 – Lồng tiếng (ElevenLabs TTS + Cloudinary + Hạn mức theo chu kỳ tháng).
 */
export function VoiceWorkspace({
  storyboard,
  voiceWorkspace,
  characterAssets = [],
  generating,
  generatingShotNumbers,
  progress = null,
  activeJobId = null,
  onRead,
  onSaveLineText,
  onChangeSpeaker,
  onUpdateSetting,
}: VoiceWorkspaceProps) {
  const sb = useT().storyboard
  const [savingSpeaker, setSavingSpeaker] = useState<string | null>(null)
  const voices = voiceWorkspace?.voices ?? []
  const defaultVoiceId = voices[0]?.id ?? null
  const characters = characterAssets.filter((asset) => asset.asset_type === 'character')
  const lineSpeakers = speakersOf(storyboard)
  const seenSpeakerKeys = new Set(lineSpeakers.map((item) => speakerKey(item.speaker)))
  const mergedSpeakers: Array<{ speaker: string; lines: number; chars: number; assetId?: string }> = [...lineSpeakers]

  for (const character of characters) {
    const key = speakerKey(character.name)
    if (!seenSpeakerKeys.has(key)) {
      seenSpeakerKeys.add(key)
      mergedSpeakers.push({ speaker: character.name, lines: 0, chars: 0, assetId: character.id })
    }
  }

  for (const wsChar of voiceWorkspace?.characters ?? []) {
    const key = speakerKey(wsChar.name)
    if (!seenSpeakerKeys.has(key)) {
      seenSpeakerKeys.add(key)
      mergedSpeakers.push({ speaker: wsChar.name, lines: 0, chars: 0, assetId: wsChar.asset_id })
    }
  }

  const characterNameOptions: string[] = []
  const seenOptionKeys = new Set<string>()
  for (const char of characters) {
    const key = speakerKey(char.name)
    if (!seenOptionKeys.has(key)) {
      seenOptionKeys.add(key)
      characterNameOptions.push(char.name)
    }
  }
  for (const wsChar of voiceWorkspace?.characters ?? []) {
    const key = speakerKey(wsChar.name)
    if (!seenOptionKeys.has(key)) {
      seenOptionKeys.add(key)
      characterNameOptions.push(wsChar.name)
    }
  }

  const quota = voiceWorkspace?.quota
  const cycleLimit = quota?.voice_chars_per_cycle ?? 0
  const remainingChars = quota?.remaining_voice_chars ?? 0

  function speakerSettingFor(speaker: string): SpeakerBackendSetting {
    if (speakerKey(speaker) === speakerKey(NARRATOR)) {
      return {
        ttsVoiceId: voiceWorkspace?.narrator.tts_voice_id ?? defaultVoiceId,
        speedRate: voiceWorkspace?.narrator.voice_speed ?? 'normal',
      }
    }
    const key = speakerKey(speaker)
    const matchedAsset = characters.find((c) => speakerKey(c.name) === key)
    const matchedWs =
      (matchedAsset ? voiceWorkspace?.characters.find((c) => c.asset_id === matchedAsset.id) : undefined)
      ?? voiceWorkspace?.characters.find((c) => speakerKey(c.name) === key)
    return {
      ttsVoiceId: matchedWs?.tts_voice_id ?? defaultVoiceId,
      speedRate: matchedWs?.voice_speed ?? 'normal',
    }
  }

  const allLines = voiceLines(storyboard)
  const isLineCurrentlyGenerating = (line: VoiceLine) => {
    if (!generating) return false
    if (activeJobId && lineRender(line)?.aiJobId === activeJobId) return false
    return generatingShotNumbers.length === 0 || generatingShotNumbers.includes(line.shot.number)
  }
  const statuses = allLines.map((line) =>
    voiceStatusFromBackend(line, speakerSettingFor(line.speaker), isLineCurrentlyGenerating(line)),
  )

  const readyCount = statuses.filter((s) => s === 'ready').length
  const outdatedCount = statuses.filter((s) => s === 'outdated').length
  const pendingCount = statuses.filter((s) => s === 'generating' || s === 'queued').length
  const toRead = allLines.filter((_, idx) => statuses[idx] === 'none' || statuses[idx] === 'outdated')
  const toReadChars = toRead.reduce((sum, line) => sum + line.chars, 0)

  async function handleSettingChange(
    speaker: string,
    patch: { tts_voice_id?: number; speed_rate?: VoiceSpeed },
  ) {
    const current = speakerSettingFor(speaker)
    const nextVoiceId = patch.tts_voice_id ?? current.ttsVoiceId
    const nextSpeed = patch.speed_rate ?? current.speedRate
    if (!nextVoiceId) {
      toast.error(sb.voice.noVoicesAvailable)
      return
    }

    const isNarrator = speakerKey(speaker) === speakerKey(NARRATOR)
    const matchedAsset = !isNarrator
      ? characters.find((c) => speakerKey(c.name) === speakerKey(speaker))
      : undefined
    const matchedChar = !isNarrator
      ? (matchedAsset ? voiceWorkspace?.characters.find((c) => c.asset_id === matchedAsset.id) : undefined)
        ?? voiceWorkspace?.characters.find((c) => speakerKey(c.name) === speakerKey(speaker))
      : undefined
    const resolvedAssetId = matchedChar?.asset_id ?? matchedAsset?.id

    setSavingSpeaker(speaker)
    try {
      await onUpdateSetting({
        speaker_type: isNarrator ? 'narrator' : 'character',
        ...(resolvedAssetId ? { asset_id: resolvedAssetId } : {}),
        ...(!isNarrator ? { speaker_name: speaker } : {}),
        tts_voice_id: nextVoiceId,
        speed_rate: nextSpeed,
      })
    } finally {
      setSavingSpeaker(null)
    }
  }

  const jobPercent = progress !== null ? Math.min(100, Math.max(0, progress)) : null
  const title =
    pendingCount > 0 || generating
      ? sb.voice.generatingResona(jobPercent)
      : readyCount === 0 && outdatedCount === 0
        ? sb.voice.none
        : toRead.length > 0
          ? sb.voice.linesWithVoice(readyCount, allLines.length)
          : sb.voice.readyCount(readyCount, allLines.length)

  const distinctVoices = new Set(
    mergedSpeakers.map((item) => speakerSettingFor(item.speaker).ttsVoiceId).filter(Boolean),
  ).size

  const canGenerateBatch = !generating && toRead.length > 0 && remainingChars > 0 && voices.length > 0

  const speakersSection = mergedSpeakers.length > 0 ? (
    <section aria-label={sb.voice.voices} className="rounded-xl border border-[#eceef1] bg-white p-4">
      <h3 className="m-0 text-sm font-semibold text-[#111827]">
        {sb.voice.voices}{' '}
        <span className="ml-1 text-xs font-normal text-[#6b7280]">
          {sb.voice.projectLanguage(voiceWorkspace?.target_language?.toUpperCase() ?? 'VI')}
        </span>
      </h3>
      <ul className="m-0 mt-3 list-none space-y-2 p-0">
        {mergedSpeakers.map((item) => {
          const setting = speakerSettingFor(item.speaker)
          const narrator = speakerKey(item.speaker) === speakerKey(NARRATOR)
          const character = characters.find((entry) => nameKey(entry.name) === nameKey(item.speaker))
          const wsChar = !character ? voiceWorkspace?.characters.find((entry) => nameKey(entry.name) === nameKey(item.speaker)) : undefined
          const selectedVoice = voices.find((v) => v.id === setting.ttsVoiceId) ?? voices[0]
          const busySpeaker = savingSpeaker === item.speaker
          return (
            <li className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-[#eceef1] bg-[#fbfcfb] px-3 py-2.5" key={item.assetId ? `asset-${item.assetId}` : item.speaker}>
              {narrator ? (
                <span className="grid size-9 shrink-0 place-items-center rounded-full bg-[#f3f4f6] text-[#4b5563]">
                  <BookOpen aria-hidden="true" className="size-4" />
                </span>
              ) : (
                <CharacterSampleImage
                  className="size-9 shrink-0 rounded-full text-sm ring-1 ring-[#e5e7eb]"
                  imageUrl={character ? getApprovedAssetImage(character)?.image_url ?? null : null}
                  name={item.speaker}
                />
              )}
              <div className="min-w-[120px] flex-1">
                <p className="m-0 text-[13px] font-semibold text-[#111827]">{item.speaker}</p>
                <p className="m-0 text-[11px] text-[#6b7280]">
                  {sb.voice.speakerStats(item.lines, formatNumber(item.chars))}
                  {!narrator && !character && !wsChar && <span className="text-[#b45309]">{sb.voice.notInCharacters}</span>}
                </p>
              </div>
              <label className="relative">
                <span className="sr-only">{sb.voice.presetOf(item.speaker)}</span>
                <select
                  className="h-8 w-[220px] cursor-pointer appearance-none rounded-md border border-[#e5e7eb] bg-white pl-2.5 pr-7 text-xs font-medium text-[#111827] outline-none hover:border-[#d1d5db] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15 disabled:opacity-60"
                  disabled={busySpeaker || voices.length === 0}
                  onChange={(event) => void handleSettingChange(item.speaker, { tts_voice_id: Number(event.target.value) })}
                  value={setting.ttsVoiceId ?? ''}
                >
                  {voices.map((voice) => {
                    const genderText = voice.gender ? GENDER_LABEL[voice.gender] ?? voice.gender : ''
                    return (
                      <option key={voice.id} value={voice.id}>
                        {voice.label}
                        {genderText ? ` · ${genderText}` : ''}
                      </option>
                    )
                  })}
                </select>
                <AudioLines aria-hidden="true" className="pointer-events-none absolute right-2 top-1/2 size-3.5 -translate-y-1/2 text-[#9ca3af]" />
              </label>
              <div aria-label={sb.voice.speedOf(item.speaker)} className="inline-flex rounded-md bg-[#f3f4f6] p-0.5" role="radiogroup">
                {VOICE_SPEEDS.map((speed) => (
                  <button
                    aria-checked={setting.speedRate === speed.id}
                    className={cn(
                      'h-7 rounded px-2.5 text-xs transition-colors disabled:opacity-60',
                      setting.speedRate === speed.id ? 'bg-[#39b536] font-semibold text-white shadow-sm' : 'text-[#4b5563] hover:bg-white/70',
                    )}
                    disabled={busySpeaker}
                    key={speed.id}
                    onClick={() => setting.speedRate !== speed.id && void handleSettingChange(item.speaker, { speed_rate: speed.id })}
                    role="radio"
                    type="button"
                  >
                    {sb.voiceSpeeds[speed.id]}
                  </button>
                ))}
              </div>
              <PreviewButton key={selectedVoice?.preview_url ?? 'none'} speaker={item.speaker} voice={selectedVoice} />
            </li>
          )
        })}
      </ul>
      <p className="mb-0 mt-2.5 text-xs text-[#6b7280]">
        {sb.voice.distinctLead} <b className="text-[#111827]">{distinctVoices}</b> {sb.voice.distinctTail(mergedSpeakers.length)}
      </p>
    </section>
  ) : null

  if (allLines.length === 0) {
    return (
      <div className="space-y-4">
        {speakersSection}
        <div className="grid place-items-center py-14 text-center">
          <span className="grid size-14 place-items-center rounded-2xl border border-[#d6efd5] bg-[#ecf8eb] text-[#39b536]">
            <Mic aria-hidden="true" className="size-6" />
          </span>
          <h3 className="mb-0 mt-4 text-base font-bold text-[#111827]">{sb.voice.emptyTitle}</h3>
          <p className="mb-0 mt-1.5 max-w-[380px] text-[13px] leading-[22px] text-[#6b7280]">
            {sb.voice.emptyBody}
          </p>
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-4">
      {/* Tổng quan */}
      <section aria-label={sb.voice.overview} aria-live="polite" className="rounded-xl border border-[#eceef1] bg-white p-4">
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
          <div className="flex min-w-0 items-start gap-3">
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[#ecf8eb] text-[#39b536]">
              {generating ? <LoaderCircle aria-hidden="true" className="size-[18px] animate-spin" /> : <Mic aria-hidden="true" className="size-[18px]" />}
            </span>
            <div className="min-w-0">
              <p className="m-0 text-[15px] font-semibold text-[#111827]">
                {title}
                {outdatedCount > 0 && !generating && (
                  <span className="text-[13px] font-normal text-[#b45309]">{sb.voice.outdatedLines(outdatedCount)}</span>
                )}
              </p>
              <p className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">
                {sb.voice.planUsageLead} <b className="font-semibold text-[#111827]">{quota?.plan_name ?? sb.voice.loadingPlan}</b> {sb.voice.remainingLabel}{' '}
                <b className={cn('font-semibold', remainingChars === 0 ? 'text-[#dc2626]' : 'text-[#111827]')}>
                  {formatNumber(remainingChars)}/{formatNumber(cycleLimit)}
                </b>{' '}
                {sb.voice.planUsageTail}
                {quota?.cycle_end_date && <span>{sb.voice.expiresOn(quota.cycle_end_date)}</span>}
              </p>
            </div>
          </div>
          <button
            className={cn(
              'inline-flex h-10 items-center gap-2 rounded-lg px-4 text-[13px] font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22] disabled:cursor-not-allowed',
              (readyCount > 0 || outdatedCount > 0) && toRead.length > 0 && !generating
                ? 'border border-[#d1d5db] bg-white text-[#111827] shadow-2xs hover:border-[#39b536] hover:bg-[#f3faf2] hover:text-[#198c22] disabled:border-[#e5e7eb] disabled:text-[#9ca3af]'
                : 'bg-[#39b536] text-white shadow-sm hover:bg-[#32a92f] disabled:bg-[#a7dca5]',
            )}
            disabled={!canGenerateBatch}
            onClick={() => onRead(toRead)}
            title={
              remainingChars === 0
                ? sb.voice.outOfPlanChars
                : toRead.length === 0
                  ? sb.voice.allFresh
                  : sb.voice.readMissing(toRead.length)
            }
            type="button"
          >
            {generating ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : <Mic aria-hidden="true" className="size-4" />}
            {generating
              ? sb.voice.generatingJob(jobPercent ?? 0)
              : toRead.length > 0
                ? readyCount > 0 || outdatedCount > 0
                  ? sb.voice.readMissingChars(toRead.length, formatNumber(toReadChars))
                  : sb.voice.readAll(formatNumber(toReadChars))
                : sb.voice.allDone}
          </button>
        </div>
        <div
          aria-label={generating && jobPercent !== null ? sb.voice.jobProgressLabel(jobPercent) : sb.voice.readyCount(readyCount, allLines.length)}
          aria-valuemax={generating && jobPercent !== null ? 100 : allLines.length}
          aria-valuemin={0}
          aria-valuenow={generating && jobPercent !== null ? jobPercent : readyCount}
          className="mt-3.5 h-1.5 overflow-hidden rounded-full bg-[#eef2ee]"
          role="progressbar"
        >
          <div
            className="h-full rounded-full bg-[#39b536] transition-[width] duration-500"
            style={{ width: `${generating && jobPercent !== null ? jobPercent : (readyCount / Math.max(1, allLines.length)) * 100}%` }}
          />
        </div>
      </section>

      {/* Giọng nhân vật */}
      {speakersSection}

      {/* Câu đọc theo cảnh */}
      {storyboard.scenes.map((scene) => {
        const lines = sceneVoiceLines(scene)
        if (lines.length === 0) return null
        const names = sceneCharacters(scene)
        return (
          <section aria-label={sceneTitle(scene)} className="rounded-xl border border-[#eceef1] bg-white p-4" key={scene.id}>
            <h3 className="m-0 mb-3 flex flex-wrap items-baseline gap-x-2 border-b border-[#f1f2f4] pb-2.5 text-sm font-semibold text-[#111827]">
              {sceneTitle(scene)}
              {names.length > 0 && (
                <span className="inline-flex items-center gap-1 text-xs font-normal text-[#6b7280]">
                  <Users aria-hidden="true" className="size-3.5" />
                  {sb.frames.sceneCharacters(names.join(', '))}
                </span>
              )}
            </h3>
            <ul className="m-0 list-none space-y-2 p-0">
              {lines.map((line) => {
                const setting = speakerSettingFor(line.speaker)
                const isLineGenerating = isLineCurrentlyGenerating(line)
                const status = voiceStatusFromBackend(line, setting, isLineGenerating)
                return (
                  <VoiceLineRow
                    characterOptions={characterNameOptions}
                    disabled={generating || remainingChars < line.chars}
                    key={`${line.id}:${lineRender(line)?.id ?? lineRender(line)?.audioUrl ?? 'none'}`}
                    line={line}
                    onChangeSpeaker={onChangeSpeaker ? (nextSpeaker) => onChangeSpeaker(line, nextSpeaker) : undefined}
                    onRead={() => onRead([line])}
                    onSaveText={(text) => onSaveLineText(line, text)}
                    setting={setting}
                    status={status}
                  />
                )
              })}
            </ul>
          </section>
        )
      })}
    </div>
  )
}

/** Nghe thử giọng mẫu miễn phí qua thẻ <audio> gắn `tts_voices.preview_url`. */
function PreviewButton({ speaker, voice }: { speaker: string; voice?: ApiTtsVoice }) {
  const sb = useT().storyboard
  const [playing, setPlaying] = useState(false)
  const audioRef = useRef<HTMLAudioElement | null>(null)

  useEffect(() => {
    const audio = audioRef.current
    return () => {
      if (audio) {
        audio.pause()
      }
    }
  }, [voice?.preview_url])

  function togglePreview() {
    if (!voice?.preview_url) {
      toast.info(sb.voice.noPreviewSample)
      return
    }
    const audio = audioRef.current
    if (!audio) return
    if (playing) {
      audio.pause()
      setPlaying(false)
    } else {
      void audio.play().catch(() => {
        setPlaying(false)
        toast.error(sb.voice.previewPlayFailed)
      })
    }
  }

  return (
    <div className="flex items-center gap-1">
      {voice?.preview_url && (
        <audio
          onEnded={() => setPlaying(false)}
          onPause={() => setPlaying(false)}
          onPlay={() => setPlaying(true)}
          preload="none"
          ref={audioRef}
          src={voice.preview_url}
        />
      )}
      <button
        aria-label={playing ? sb.voice.stopSample(speaker) : sb.voice.playSample(speaker)}
        className={cn(
          'grid size-8 place-items-center rounded-md transition-colors focus-visible:outline-2 focus-visible:outline-[#39b536]',
          playing ? 'bg-[#ecf8eb] text-[#39b536]' : 'text-[#6b7280] hover:bg-[#f3f4f6] hover:text-[#111827]',
        )}
        onClick={togglePreview}
        title={voice?.preview_url ? sb.voice.previewTitle(voice.label) : sb.voice.noPreviewFile}
        type="button"
      >
        {playing ? <Pause aria-hidden="true" className="size-4" /> : <Volume2 aria-hidden="true" className="size-4" />}
      </button>
    </div>
  )
}

type VoiceLineRowProps = {
  line: VoiceLine
  status: VoiceStatus
  setting: SpeakerBackendSetting
  disabled: boolean
  characterOptions?: string[]
  onChangeSpeaker?: (speakerName: string) => boolean
  onRead: () => void
  onSaveText: (text: string) => boolean
}

/** Nhãn: `t.storyboard.voice.status[status]`. */
const STATUS_LABEL: Record<VoiceStatus, { dot: string; chip: string }> = {
  none: { dot: 'bg-[#d1d5db]', chip: 'bg-[#f3f4f6] text-[#6b7280]' },
  queued: { dot: 'bg-[#f59e0b]', chip: 'bg-[#fffbeb] text-[#b45309]' },
  generating: { dot: 'bg-[#3b82f6] animate-pulse', chip: 'bg-[#eff6ff] text-[#1d4ed8]' },
  ready: { dot: 'bg-[#39b536]', chip: 'bg-[#ecf8eb] text-[#198c22]' },
  outdated: { dot: 'bg-[#f59e0b]', chip: 'bg-[#fffbeb] text-[#b45309]' },
}

/** Một câu đọc: người nói · cú máy · ký tự · trạng thái · nút phát ▶ 0:03 · tải xuống · đọc lại · sửa lời. */
function VoiceLineRow({ line, status, setting, disabled, characterOptions = [], onChangeSpeaker, onRead, onSaveText }: VoiceLineRowProps) {
  const sb = useT().storyboard
  const [editing, setEditing] = useState<string | null>(null)
  const [playing, setPlaying] = useState(false)
  const [currentTime, setCurrentTime] = useState(0)
  const [metaDuration, setMetaDuration] = useState<number | null>(null)
  const [downloading, setDownloading] = useState(false)
  const audioRef = useRef<HTMLAudioElement | null>(null)
  const busy = status === 'queued' || status === 'generating'
  const render = lineRender(line)
  const audioUrl = render?.audioUrl
  const seconds = metaDuration ?? render?.durationSeconds ?? estimateSeconds(line.chars, { preset: 'Trung tính', speed: setting.speedRate })
  const config = STATUS_LABEL[status]

  useEffect(() => {
    const audio = audioRef.current
    const handleOtherPlay = (event: Event) => {
      const detail = (event as CustomEvent<string>).detail
      if (detail !== line.id && audio && !audio.paused) {
        audio.pause()
      }
    }
    window.addEventListener(VOICE_PLAY_EVENT, handleOtherPlay)
    return () => {
      window.removeEventListener(VOICE_PLAY_EVENT, handleOtherPlay)
      audio?.pause()
    }
  }, [line.id, audioUrl])

  function togglePlay() {
    const audio = audioRef.current
    if (!audio || !audioUrl) return
    if (!audio.paused) {
      audio.pause()
      return
    }
    window.dispatchEvent(new CustomEvent(VOICE_PLAY_EVENT, { detail: line.id }))
    void audio.play().catch(() => {
      setPlaying(false)
      toast.error(sb.voice.linePlayFailed)
    })
  }

  async function handleDownload() {
    if (!audioUrl || downloading) return
    const extMatch = audioUrl.split('?')[0].match(/\.(wav|mp3|ogg|m4a)$/i)
    const ext = extMatch ? extMatch[1].toLowerCase() : 'mp3'
    const fileName = `cu-may-${line.shot.number}-${line.kind === 'narration' ? 'loi-dan' : 'thoai'}.${ext}`
    setDownloading(true)
    try {
      const response = await fetch(audioUrl)
      if (!response.ok) throw new Error('fetch failed')
      const blob = await response.blob()
      const objectUrl = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = objectUrl
      link.download = fileName
      document.body.appendChild(link)
      link.click()
      link.remove()
      URL.revokeObjectURL(objectUrl)
    } catch {
      window.open(audioUrl, '_blank', 'noopener,noreferrer')
    } finally {
      setDownloading(false)
    }
  }

  function save() {
    if (editing === null) return
    const text = editing.trim()
    if (!text) {
      toast.error(sb.voice.lineEmpty)
      return
    }
    if (text === line.text || onSaveText(text)) setEditing(null)
  }

  return (
    <li className={cn('rounded-lg border px-3 py-2.5', status === 'outdated' ? 'border-[#fde68a] bg-[#fffdf5]' : 'border-[#eceef1] bg-white')}>
      {audioUrl && (
        <audio
          key={audioUrl}
          onEnded={() => {
            setPlaying(false)
            setCurrentTime(0)
          }}
          onLoadedMetadata={(event) => {
            const duration = event.currentTarget.duration
            if (Number.isFinite(duration) && duration > 0) {
              setMetaDuration(duration)
            }
          }}
          onPause={() => setPlaying(false)}
          onPlay={() => setPlaying(true)}
          onTimeUpdate={(event) => setCurrentTime(event.currentTarget.currentTime)}
          preload="metadata"
          ref={audioRef}
          src={audioUrl}
        />
      )}
      <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
        <span aria-hidden="true" className={cn('size-2 shrink-0 rounded-full', config.dot)} />
        <p className="m-0 min-w-0 flex-1 text-[13px]">
          {line.kind === 'dialogue' && onChangeSpeaker && characterOptions.length > 0 ? (
            <select
              aria-label={`${sb.editor.speaker} (${sb.shot(line.shot.number)})`}
              className="mr-1 h-7 max-w-[180px] cursor-pointer rounded-md border border-[#e5e7eb] bg-white px-2 text-xs font-semibold text-[#111827] outline-none hover:border-[#d1d5db] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15 disabled:opacity-60"
              disabled={busy}
              onChange={(event) => {
                const next = event.target.value
                if (next && next !== line.speaker) {
                  onChangeSpeaker(next)
                }
              }}
              value={line.speaker}
            >
              {!characterOptions.some((name) => speakerKey(name) === speakerKey(line.speaker)) && (
                <option value={line.speaker}>{line.speaker}</option>
              )}
              {characterOptions.map((name) => (
                <option key={name} value={name}>
                  {name}
                </option>
              ))}
            </select>
          ) : (
            <span className="font-semibold text-[#111827]">{line.speaker}</span>
          )}
          {line.delivery && <span className="text-[#6b7280]"> ({line.delivery})</span>}
          <span className="ml-2 text-xs text-[#9ca3af]">
            {sb.voice.lineMeta(line.shot.number, line.chars, Math.max(1, Math.round(seconds)))}
          </span>
        </p>
        <span className={cn('inline-flex h-6 shrink-0 items-center gap-1 rounded-md px-2 text-[11px] font-medium', config.chip)}>
          {status === 'ready' && <Check aria-hidden="true" className="size-3" strokeWidth={3} />}
          {sb.voice.status[status]}
        </span>
        <div className="flex shrink-0 items-center gap-1.5">
          {busy ? (
            <span className="inline-flex h-8 items-center gap-1.5 px-2 text-xs text-[#6b7280]">
              <LoaderCircle aria-hidden="true" className="size-3.5 animate-spin text-[#39b536]" />
              {sb.voice.readingShort}
            </span>
          ) : audioUrl ? (
            <button
              aria-label={playing ? sb.voice.stopLine(line.speaker) : sb.voice.playLine(line.speaker)}
              className={cn(
                'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium tabular-nums transition-colors focus-visible:outline-2 focus-visible:outline-[#39b536]',
                playing
                  ? 'border-[#39b536] bg-[#ecf8eb] text-[#198c22]'
                  : 'border-[#e5e7eb] bg-white text-[#111827] shadow-2xs hover:border-[#d1d5db] hover:bg-[#f9fafb]',
              )}
              onClick={togglePlay}
              title={playing ? sb.voice.stopPlayback : sb.voice.clickToListen}
              type="button"
            >
              {playing ? (
                <Pause aria-hidden="true" className="size-3.5 fill-current text-[#39b536]" />
              ) : (
                <Play aria-hidden="true" className="size-3.5 text-[#c2410c]" />
              )}
              <span>{formatAudioClock(playing ? currentTime : Math.max(1, seconds))}</span>
            </button>
          ) : (
            <button
              className="inline-flex h-8 items-center gap-1.5 rounded-md border border-[#b9e3b6] bg-[#f6fbf5] px-2.5 text-xs font-medium text-[#198c22] hover:bg-[#ecf8eb] disabled:cursor-not-allowed disabled:opacity-50"
              disabled={disabled || busy}
              onClick={onRead}
              type="button"
            >
              <Mic aria-hidden="true" className="size-3.5" />
              {sb.voice.read(line.chars)}
            </button>
          )}
          {audioUrl ? (
            <button
              aria-label={sb.voice.downloadLine(line.shot.number)}
              className="grid size-8 place-items-center rounded-md border border-[#e5e7eb] bg-white text-[#111827] shadow-2xs transition-colors hover:border-[#39b536] hover:bg-[#f3faf2] hover:text-[#198c22] focus-visible:outline-2 focus-visible:outline-[#39b536] disabled:cursor-wait disabled:opacity-60"
              disabled={downloading}
              onClick={() => void handleDownload()}
              title={sb.voice.downloadLine(line.shot.number)}
              type="button"
            >
              {downloading ? <LoaderCircle className="size-3.5 animate-spin" /> : <Download className="size-3.5" />}
            </button>
          ) : (
            <IconAction disabled label={sb.voice.noAudioFile} onClick={() => undefined}>
              <Download className="size-3.5" />
            </IconAction>
          )}
          <IconAction
            disabled={status === 'none' || busy || disabled}
            label={status === 'outdated' ? sb.voice.reread : sb.voice.regenerate}
            onClick={onRead}
            tone={status === 'outdated' ? 'warn' : 'default'}
          >
            <RefreshCw className="size-3.5" />
          </IconAction>
          <IconAction disabled={busy} label={sb.voice.editLine} onClick={() => setEditing(line.text)}>
            <PencilLine className="size-3.5" />
          </IconAction>
        </div>
      </div>

      {editing === null ? (
        <p className="mb-0 ml-5 mt-1 text-[13px] leading-5 text-[#374151]">“{line.text}”</p>
      ) : (
        <div className="ml-5 mt-2">
          <textarea
            aria-label={sb.voice.editLineOf(line.speaker)}
            autoFocus
            className="w-full resize-y rounded-md border border-[#e2e8f0] bg-white px-2.5 py-2 text-[13px] leading-5 text-[#1f2937] outline-none focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15"
            onChange={(event) => setEditing(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === 'Escape') setEditing(null)
              if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) save()
            }}
            rows={2}
            value={editing}
          />
          <div className="mt-1.5 flex items-center justify-between gap-2">
            <span className="text-[11px] text-[#9ca3af]">{sb.voice.editHint}</span>
            <span className="flex gap-1.5">
              <button className="h-7 rounded-md px-2.5 text-xs text-[#4b5563] hover:bg-[#f3f4f6]" onClick={() => setEditing(null)} type="button">
                {sb.cancel}
              </button>
              <button className="h-7 rounded-md bg-[#39b536] px-3 text-xs font-medium text-white hover:bg-[#32a92f]" onClick={save} type="button">
                {sb.save}
              </button>
            </span>
          </div>
        </div>
      )}
    </li>
  )
}

function IconAction({
  label,
  onClick,
  disabled = false,
  tone = 'default',
  children,
}: {
  label: string
  onClick: () => void
  disabled?: boolean
  tone?: 'default' | 'warn'
  children: ReactNode
}) {
  return (
    <button
      aria-label={label}
      className={cn(
        'grid size-8 place-items-center rounded-md transition-colors focus-visible:outline-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:opacity-35',
        tone === 'warn' ? 'text-[#b45309] hover:bg-[#fffbeb]' : 'text-[#6b7280] hover:bg-[#f3f4f6] hover:text-[#111827]',
      )}
      disabled={disabled}
      onClick={onClick}
      title={label}
      type="button"
    >
      {children}
    </button>
  )
}
