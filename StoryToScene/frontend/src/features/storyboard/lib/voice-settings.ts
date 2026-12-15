/*
 * Thiết lập giọng đọc theo người nói (nhân vật / Lời dẫn), lưu theo dự án – dùng chung mọi tập.
 * Khóa: `storytoscene.voices.v1.<projectId>` → { [khóa tên]: { preset, speed } }.
 * TODO(api): đồng bộ với danh sách giọng của dịch vụ TTS khi có backend.
 */
import { getT } from '@/i18n'

/** Khóa người nói của lời dẫn (lưu trong dữ liệu). Hiển thị: `speakerLabel()`. */
export const NARRATOR = 'Lời dẫn'

export const VOICE_PRESETS = ['Người dẫn chuyện', 'Trung tính', 'Nữ dịu dàng', 'Nữ trẻ trung', 'Nữ lớn tuổi', 'Nam trầm ấm', 'Nam trẻ trung', 'Nam lớn tuổi'] as const
export type VoicePreset = (typeof VOICE_PRESETS)[number]

/** Nhãn: `t.storyboard.voiceSpeeds[id]`. */
export const VOICE_SPEEDS = [{ id: 'slow' }, { id: 'normal' }, { id: 'fast' }] as const
export type VoiceSpeed = (typeof VOICE_SPEEDS)[number]['id']

/** Nhãn hiển thị theo ngôn ngữ giao diện (giá trị lưu vẫn là tiếng Việt). */
export const voicePresetLabel = (preset: string) => getT().storyboard.voicePresets[preset] ?? preset
export function speakerLabel(speaker: string) {
  const key = speakerKey(speaker)
  if (key === speakerKey(NARRATOR)) return getT().storyboard.narrator
  // Người nói không tên (dữ liệu lưu "Nhân vật")
  if (key === speakerKey('Nhân vật')) return getT().storyboard.character
  return speaker
}

export type VoiceSetting = { preset: VoicePreset; speed: VoiceSpeed }

const keyFor = (projectId: string) => `storytoscene.voices.v1.${projectId}`

/** Khóa tên: không phân biệt hoa/thường, bỏ khoảng trắng thừa (khớp với tên trong cột Thoại). */
export const speakerKey = (name: string) => name.normalize('NFC').trim().replace(/\s+/g, ' ').toLocaleLowerCase('vi')

export const defaultVoice = (speaker: string): VoiceSetting => ({ preset: speakerKey(speaker) === speakerKey(NARRATOR) ? 'Người dẫn chuyện' : 'Trung tính', speed: 'normal' })

export function loadVoiceSettings(projectId: string): Record<string, VoiceSetting> {
  try {
    const parsed: unknown = JSON.parse(window.localStorage.getItem(keyFor(projectId)) ?? '{}')
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {}
    const result: Record<string, VoiceSetting> = {}
    for (const [key, value] of Object.entries(parsed as Record<string, unknown>)) {
      const item = value as Partial<VoiceSetting> | null
      if (!item || !VOICE_PRESETS.includes(item.preset as VoicePreset)) continue
      result[key] = { preset: item.preset as VoicePreset, speed: VOICE_SPEEDS.some((speed) => speed.id === item.speed) ? (item.speed as VoiceSpeed) : 'normal' }
    }
    return result
  } catch {
    return {}
  }
}

export const voiceSettingFor = (settings: Record<string, VoiceSetting>, speaker: string) => settings[speakerKey(speaker)] ?? defaultVoice(speaker)

export function saveVoiceSetting(projectId: string, speaker: string, setting: VoiceSetting): boolean {
  try {
    const all = loadVoiceSettings(projectId)
    all[speakerKey(speaker)] = setting
    window.localStorage.setItem(keyFor(projectId), JSON.stringify(all))
    return true
  } catch {
    return false
  }
}

/** Nhân vật đổi tên → chuyển thiết lập giọng sang tên mới. */
export function renameVoiceSetting(projectId: string, oldName: string, newName: string) {
  const all = loadVoiceSettings(projectId)
  const current = all[speakerKey(oldName)]
  if (!current || speakerKey(oldName) === speakerKey(newName)) return
  delete all[speakerKey(oldName)]
  all[speakerKey(newName)] = current
  try {
    window.localStorage.setItem(keyFor(projectId), JSON.stringify(all))
  } catch {
    /* giữ thiết lập cũ */
  }
}
