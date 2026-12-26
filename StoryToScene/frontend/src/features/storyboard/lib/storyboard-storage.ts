import { renameVoiceSetting } from './voice-settings'
import { getT } from '@/i18n'

/** Giá trị lưu trong dữ liệu (định danh, tiếng Việt). Hiển thị: `shotSizeLabel()`. */
export const SHOT_SIZES = ['Viễn cảnh', 'Toàn cảnh', 'Trung cảnh', 'Qua vai (OTS)', 'Trung cận động', 'Cận cảnh', 'Đặc tả'] as const
export type ShotSize = (typeof SHOT_SIZES)[number]

/** Giá trị lưu trong dữ liệu (định danh, tiếng Việt). Hiển thị: `cameraMoveLabel()`. */
export const CAMERA_MOVES = [
  'Đứng yên',
  'Đẩy chậm vào',
  'Kéo ra',
  'Nâng máy chậm',
  'Lia máy',
  'Bám theo nhanh',
  'Máy cầm tay',
  'Quay vọt',
] as const
export type CameraMove = (typeof CAMERA_MOVES)[number]

/** Tên chuyển động máy của bản lưu cũ → tên mới. */
const LEGACY_MOVES: Record<string, CameraMove> = { 'Máy tĩnh': 'Đứng yên', 'Đẩy máy': 'Đẩy chậm vào', 'Kéo máy': 'Kéo ra' }

export const ASPECT_RATIOS = ['16:9', '9:16', '1:1'] as const
export type AspectRatio = (typeof ASPECT_RATIOS)[number]

export type ShotFrameRender = {
  tier: 'standard' | 'premium'
  startedAt: number
  durationMs: number
  seed: number
  fails?: boolean
}

export type ShotImageVariant = {
  id: string
  imageUrl: string
  tier: string
  promptUsed?: string
  createdAt?: string | null
}

/** Giọng đọc của một câu (từ backend ShotAudio hoặc mô phỏng). */
export type VoiceRender = {
  id?: string
  audioUrl?: string
  ttsVoiceId?: number
  speedRate?: 'slow' | 'normal' | 'fast'
  sourceTextHash?: string
  charCount?: number
  durationSeconds?: number
  aiJobId?: string | null
  startedAt: number
  durationMs: number
  /** Băm (lời + giọng + tốc độ) lúc đọc; khác hiện tại = cần đọc lại. */
  key: string
  chars: number
}

/** Clip video (từ backend ShotVideoVariant hoặc mô phỏng). */
export type ClipRender = {
  id?: string
  aiModelId?: string | null
  modelDisplayName?: string | null
  videoUrl?: string
  sourceImageVariantId?: string | null
  motionPromptUsed?: string | null
  durationSeconds?: number
  creditsConsumed?: number
  clipKey?: string | null
  aiJobId?: string | null
  startedAt: number
  durationMs: number
  seed: number
  resolution: string
  key: string
  model?: string
  length?: number
  fails?: boolean
}

export const CLIP_LENGTHS = [5, 10, 15] as const
export type ClipLength = (typeof CLIP_LENGTHS)[number]
/** Thiết lập tạo video của tập (mục 8). */
export type VideoSettings = { model: string; clipLength: ClipLength }

export const EXPORT_ASPECTS = ['16:9', '9:16', '1:1'] as const
export const EXPORT_RESOLUTIONS = ['720p', '1080p', '2K', '4K'] as const
export const EXPORT_QUALITIES = ['Tiêu chuẩn', 'Cao', 'Tối đa'] as const
export type ExportSettings = {
  aspect: (typeof EXPORT_ASPECTS)[number]
  resolution: (typeof EXPORT_RESOLUTIONS)[number]
  quality: (typeof EXPORT_QUALITIES)[number]
}
/** Lần xuất phim gần nhất (mô phỏng). */
export type ExportJob = { settings: ExportSettings; startedAt: number; durationMs: number; clipsReady: number; clipsTotal: number }

export type Shot = {
  id: string
  number: number
  size: ShotSize
  movement: CameraMove
  description: string
  motionPrompt?: string
  characters: string[]
  assetRefs?: Array<{ id: string; name: string; approvedImageUrl: string | null }>
  character?: string
  dialogue?: string
  narration?: string
  sound: string
  duration: number
  transition?: string
  image?: string
  activeImageVariantId?: string
  imageVariants?: ShotImageVariant[]
  frame?: ShotFrameRender
  delivery?: string
  voice?: { dialogue?: VoiceRender; narration?: VoiceRender }
  clip?: ClipRender
  videoVariants?: ClipRender[]
}

export type StoryboardScene = {
  id: string
  number: number
  heading: string
  shots: Shot[]
}

export type Storyboard = {
  scriptId: string
  aspectRatio: AspectRatio
  scenes: StoryboardScene[]
  exportSettings?: ExportSettings
  videoSettings?: VideoSettings
  exportJob?: ExportJob
  createdAt: string
  updatedAt: string
}

export type ShotPatch = Partial<Omit<Shot, 'id' | 'number'>>

const keyFor = (projectId: string) => `storytoscene.storyboards.v1.${projectId}`

const isString = (value: unknown): value is string => typeof value === 'string'
const optionalString = (key: string, value: unknown) => (isString(value) && value.trim() ? { [key]: value } : {})

function normalizeShot(value: unknown): Shot | null {
  if (!value || typeof value !== 'object') return null
  const item = value as Record<string, unknown>
  if (!isString(item.id) || typeof item.number !== 'number' || !isString(item.description)) return null
  const movement = isString(item.movement) ? (LEGACY_MOVES[item.movement] ?? item.movement) : ''
  const characters = Array.isArray(item.characters) ? item.characters.filter(isString) : isString(item.character) ? [item.character] : []
  return {
    id: item.id,
    number: item.number,
    size: SHOT_SIZES.includes(item.size as ShotSize) ? (item.size as ShotSize) : 'Trung cảnh',
    movement: CAMERA_MOVES.includes(movement as CameraMove) ? (movement as CameraMove) : 'Đứng yên',
    description: item.description,
    ...optionalString('motionPrompt', item.motionPrompt),
    characters,
    ...optionalString('character', item.character),
    ...optionalString('dialogue', item.dialogue),
    ...optionalString('narration', item.narration),
    sound: isString(item.sound) ? item.sound : '',
    duration: typeof item.duration === 'number' && item.duration > 0 ? item.duration : 3,
    ...optionalString('transition', item.transition),
    ...(isString(item.image) && (item.image.startsWith('data:image/') || item.image.startsWith('http://') || item.image.startsWith('https://') || item.image.startsWith('/')) ? { image: item.image } : {}),
    ...(isString(item.activeImageVariantId) ? { activeImageVariantId: item.activeImageVariantId } : {}),
    ...(normalizeImageVariants(item.imageVariants) ? { imageVariants: normalizeImageVariants(item.imageVariants) } : {}),
    ...(normalizeFrame(item.frame) ? { frame: normalizeFrame(item.frame) } : {}),
    ...optionalString('delivery', item.delivery ?? legacyDelivery(item)),
    ...(normalizeVoice(item.voice) ? { voice: normalizeVoice(item.voice) } : {}),
    ...(normalizeClip(item.clip) ? { clip: normalizeClip(item.clip) } : {}),
    ...(normalizeVideoVariants(item.videoVariants) ? { videoVariants: normalizeVideoVariants(item.videoVariants) } : {}),
  } as Shot
}

function normalizeImageVariants(value: unknown): ShotImageVariant[] | undefined {
  if (!Array.isArray(value)) return undefined
  const items: ShotImageVariant[] = []
  for (const raw of value) {
    if (!raw || typeof raw !== 'object') continue
    const item = raw as Record<string, unknown>
    if (!isString(item.id) || !isString(item.imageUrl)) continue
    items.push({
      id: item.id,
      imageUrl: item.imageUrl,
      tier: isString(item.tier) ? item.tier : 'standard',
      ...(isString(item.promptUsed) ? { promptUsed: item.promptUsed } : {}),
      ...(isString(item.createdAt) || item.createdAt === null ? { createdAt: item.createdAt as string | null } : {}),
    })
  }
  return items.length > 0 ? items : undefined
}

function normalizeVideoVariants(value: unknown): ClipRender[] | undefined {
  if (!Array.isArray(value)) return undefined
  const items = value.map(normalizeClip).filter((clip): clip is ClipRender => clip !== undefined)
  return items.length > 0 ? items : undefined
}

/** Bản lưu cũ: cách nói nằm trong mô tả "Linh (khẽ)." do bước lập bảng sinh ra. */
function legacyDelivery(item: Record<string, unknown>) {
  if (!isString(item.character) || !isString(item.description)) return undefined
  const match = item.description.match(/^(.+?) \(([^)]+)\)\.$/u)
  return match && match[1] === item.character ? match[2] : undefined
}

function normalizeVoiceRender(value: unknown): VoiceRender | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  if (typeof item.startedAt !== 'number' || typeof item.durationMs !== 'number' || !isString(item.key)) return undefined
  const speedRate =
    item.speedRate === 'slow' || item.speedRate === 'normal' || item.speedRate === 'fast'
      ? item.speedRate
      : undefined
  return {
    ...(isString(item.id) ? { id: item.id } : {}),
    ...(isString(item.audioUrl) && item.audioUrl.trim() ? { audioUrl: item.audioUrl } : {}),
    ...(typeof item.ttsVoiceId === 'number' ? { ttsVoiceId: item.ttsVoiceId } : {}),
    ...(speedRate ? { speedRate } : {}),
    ...(isString(item.sourceTextHash) ? { sourceTextHash: item.sourceTextHash } : {}),
    ...(typeof item.charCount === 'number' ? { charCount: item.charCount } : {}),
    ...(typeof item.durationSeconds === 'number' ? { durationSeconds: item.durationSeconds } : {}),
    startedAt: item.startedAt,
    durationMs: item.durationMs,
    key: item.key,
    chars: typeof item.chars === 'number' ? item.chars : 0,
  }
}

function normalizeVoice(value: unknown): Shot['voice'] | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  const dialogue = normalizeVoiceRender(item.dialogue)
  const narration = normalizeVoiceRender(item.narration)
  return dialogue || narration ? { ...(dialogue ? { dialogue } : {}), ...(narration ? { narration } : {}) } : undefined
}

function normalizeClip(value: unknown): ClipRender | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  if (typeof item.startedAt !== 'number' || typeof item.durationMs !== 'number' || typeof item.seed !== 'number' || !isString(item.key)) return undefined
  return {
    ...(isString(item.id) ? { id: item.id } : {}),
    ...(isString(item.videoUrl) && item.videoUrl.trim() ? { videoUrl: item.videoUrl } : {}),
    ...(isString(item.sourceImageVariantId) || item.sourceImageVariantId === null
      ? { sourceImageVariantId: item.sourceImageVariantId as string | null }
      : {}),
    ...(isString(item.motionPromptUsed) || item.motionPromptUsed === null
      ? { motionPromptUsed: item.motionPromptUsed as string | null }
      : {}),
    ...(typeof item.durationSeconds === 'number' ? { durationSeconds: item.durationSeconds } : {}),
    ...(typeof item.creditsConsumed === 'number' ? { creditsConsumed: item.creditsConsumed } : {}),
    ...(isString(item.clipKey) || item.clipKey === null ? { clipKey: item.clipKey as string | null } : {}),
    ...(isString(item.aiJobId) || item.aiJobId === null ? { aiJobId: item.aiJobId as string | null } : {}),
    startedAt: item.startedAt,
    durationMs: item.durationMs,
    seed: item.seed,
    resolution: isString(item.resolution) ? item.resolution : '1080p',
    key: item.key,
    ...(isString(item.model) ? { model: item.model } : {}),
    ...(CLIP_LENGTHS.includes(item.length as ClipLength) ? { length: item.length as ClipLength } : {}),
    ...(item.fails === true ? { fails: true } : {}),
  }
}

function normalizeExportSettings(value: unknown): ExportSettings | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  if (!EXPORT_ASPECTS.includes(item.aspect as ExportSettings['aspect']) || !EXPORT_RESOLUTIONS.includes(item.resolution as ExportSettings['resolution'])) return undefined
  return {
    aspect: item.aspect as ExportSettings['aspect'],
    resolution: item.resolution as ExportSettings['resolution'],
    quality: EXPORT_QUALITIES.includes(item.quality as ExportSettings['quality']) ? (item.quality as ExportSettings['quality']) : 'Cao',
  }
}

function normalizeVideoSettings(value: unknown): VideoSettings | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  if (!isString(item.model)) return undefined
  return { model: item.model, clipLength: CLIP_LENGTHS.includes(item.clipLength as ClipLength) ? (item.clipLength as ClipLength) : 5 }
}

function normalizeExportJob(value: unknown): ExportJob | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  const settings = normalizeExportSettings(item.settings)
  if (!settings || typeof item.startedAt !== 'number' || typeof item.durationMs !== 'number') return undefined
  return {
    settings,
    startedAt: item.startedAt,
    durationMs: item.durationMs,
    clipsReady: typeof item.clipsReady === 'number' ? item.clipsReady : 0,
    clipsTotal: typeof item.clipsTotal === 'number' ? item.clipsTotal : 0,
  }
}

function normalizeFrame(value: unknown): ShotFrameRender | undefined {
  if (!value || typeof value !== 'object') return undefined
  const item = value as Record<string, unknown>
  if (typeof item.startedAt !== 'number' || typeof item.durationMs !== 'number' || typeof item.seed !== 'number') return undefined
  return {
    tier: item.tier === 'premium' ? 'premium' : 'standard',
    startedAt: item.startedAt,
    durationMs: item.durationMs,
    seed: item.seed,
    ...(item.fails === true ? { fails: true } : {}),
  }
}

function normalizeStoryboard(value: unknown): Storyboard | null {
  if (!value || typeof value !== 'object') return null
  const item = value as Record<string, unknown>
  if (!isString(item.scriptId) || !Array.isArray(item.scenes)) return null
  const scenes = item.scenes.flatMap((raw): StoryboardScene[] => {
    if (!raw || typeof raw !== 'object') return []
    const scene = raw as Record<string, unknown>
    if (!isString(scene.id) || typeof scene.number !== 'number' || !Array.isArray(scene.shots)) return []
    return [
      {
        id: scene.id,
        number: scene.number,
        heading: isString(scene.heading) ? scene.heading : '',
        shots: scene.shots.map(normalizeShot).filter((shot): shot is Shot => shot !== null),
      },
    ]
  })
  const createdAt = isString(item.createdAt) ? item.createdAt : new Date().toISOString()
  return {
    scriptId: item.scriptId,
    aspectRatio: ASPECT_RATIOS.includes(item.aspectRatio as AspectRatio) ? (item.aspectRatio as AspectRatio) : '16:9',
    scenes,
    ...(normalizeExportSettings(item.exportSettings) ? { exportSettings: normalizeExportSettings(item.exportSettings) } : {}),
    ...(normalizeExportJob(item.exportJob) ? { exportJob: normalizeExportJob(item.exportJob) } : {}),
    ...(normalizeVideoSettings(item.videoSettings) ? { videoSettings: normalizeVideoSettings(item.videoSettings) } : {}),
    createdAt,
    updatedAt: isString(item.updatedAt) ? item.updatedAt : createdAt,
  }
}

/** Bảng phân cảnh của một dự án, theo scriptId (rỗng nếu chưa có hoặc dữ liệu hỏng). */
export function loadStoryboards(projectId: string): Record<string, Storyboard> {
  try {
    const raw = window.localStorage.getItem(keyFor(projectId))
    if (!raw) return {}
    const parsed: unknown = JSON.parse(raw)
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return {}
    const result: Record<string, Storyboard> = {}
    for (const value of Object.values(parsed as Record<string, unknown>)) {
      const board = normalizeStoryboard(value)
      if (board) result[board.scriptId] = board
    }
    return result
  } catch {
    return {}
  }
}

/** Lưu (ghi đè) bảng phân cảnh của một tập. false nếu trình duyệt từ chối ghi (vd. đầy bộ nhớ vì ảnh). */
export function saveStoryboard(projectId: string, storyboard: Storyboard): boolean {
  try {
    const all = loadStoryboards(projectId)
    all[storyboard.scriptId] = storyboard
    window.localStorage.setItem(keyFor(projectId), JSON.stringify(all))
    return true
  } catch {
    return false
  }
}

/** Ghi đè toàn bộ map bảng phân cảnh của dự án theo dữ liệu chuẩn từ database. */
export function replaceStoryboards(projectId: string, boards: Record<string, Storyboard>): boolean {
  try {
    window.localStorage.setItem(keyFor(projectId), JSON.stringify(boards))
    return true
  } catch {
    return false
  }
}

/** Số tập đã có bảng phân cảnh / tổng số tập (chỉ tính các tập còn tồn tại). */
export function storyboardProgress(projectId: string, scripts: { id: string }[]) {
  const boards = loadStoryboards(projectId)
  return { done: scripts.filter((script) => boards[script.id]).length, total: scripts.length }
}

export const allShots = (storyboard: Storyboard) => storyboard.scenes.flatMap((scene) => scene.shots)

export const totalDuration = (storyboard: Storyboard) => allShots(storyboard).reduce((sum, shot) => sum + shot.duration, 0)

/** Nhân vật xuất hiện trong một cảnh (theo thứ tự xuất hiện, không trùng). */
export const sceneCharacters = (scene: StoryboardScene) => [...new Set(scene.shots.flatMap((shot) => shot.characters))]

/** "Cảnh 1: Tiệm sách cũ · Đêm mưa" / "Mở đầu". */
export const sceneTitle = (scene: StoryboardScene) => (scene.number > 0 ? getT().storyboard.sceneTitle(scene.number, scene.heading) : scene.heading)

/* --------------------- Nhãn hiển thị theo ngôn ngữ giao diện --------------------- */

export const shotSizeLabel = (size: string) => getT().storyboard.shotSizes[size] ?? size
export const cameraMoveLabel = (move: string) => getT().storyboard.cameraMoves[move] ?? move
export const exportQualityLabel = (quality: string) => getT().storyboard.exportQualities[quality] ?? quality

/** "1 phút 05 giây" / "45 giây". */
export function formatDuration(seconds: number) {
  const minutes = Math.floor(seconds / 60)
  const rest = seconds % 60
  const s = getT().storyboard
  return minutes > 0 ? s.duration(minutes, String(rest).padStart(2, '0')) : s.durationSeconds(rest)
}

/** "0:31" – dùng cho thước Timeline. */
export const formatClock = (seconds: number) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`

/** Sửa một cú máy theo số thứ tự. Trả về bảng mới, hoặc null nếu không có cú máy đó. */
export function updateShot(storyboard: Storyboard, shotNumber: number, patch: ShotPatch): Storyboard | null {
  if (!allShots(storyboard).some((shot) => shot.number === shotNumber)) return null
  return {
    ...storyboard,
    updatedAt: new Date().toISOString(),
    scenes: storyboard.scenes.map((scene) => ({
      ...scene,
      shots: scene.shots.map((shot) => {
        if (shot.number !== shotNumber) return shot
        const next: Shot = { ...shot, ...patch }
        // Trường tùy chọn bị xóa trắng → bỏ hẳn khỏi dữ liệu
        for (const key of ['character', 'dialogue', 'narration', 'transition', 'image', 'delivery'] as const) {
          if (key in patch && !patch[key]?.trim()) delete next[key]
        }
        if ('frame' in patch && !patch.frame) delete next.frame
        if ('voice' in patch && !patch.voice) delete next.voice
        if ('clip' in patch && !patch.clip) delete next.clip
        return next
      }),
    })),
  }
}

const sameName = (a: string, b: string) => a.normalize('NFC').trim().toLocaleLowerCase('vi') === b.normalize('NFC').trim().toLocaleLowerCase('vi')

/**
 * Nhân vật đổi tên ở mục Nhân vật / Khung hình → cập nhật tên trong mọi bảng phân cảnh của dự án
 * (nhân vật trong khung + người nói). Trả về số cú máy đã cập nhật.
 */
export function renameCharacterInStoryboards(projectId: string, oldName: string, newName: string): number {
  if (oldName === newName) return 0
  renameVoiceSetting(projectId, oldName, newName)
  const boards = loadStoryboards(projectId)
  let changed = 0
  for (const board of Object.values(boards)) {
    let touched = false
    const scenes = board.scenes.map((scene) => ({
      ...scene,
      shots: scene.shots.map((shot) => {
        const inFrame = shot.characters.some((name) => sameName(name, oldName))
        const speaks = shot.character !== undefined && sameName(shot.character, oldName)
        if (!inFrame && !speaks) return shot
        touched = true
        changed += 1
        return {
          ...shot,
          characters: [...new Set(shot.characters.map((name) => (sameName(name, oldName) ? newName : name)))],
          ...(speaks ? { character: newName } : {}),
        }
      }),
    }))
    if (touched) saveStoryboard(projectId, { ...board, scenes, updatedAt: new Date().toISOString() })
  }
  return changed
}
