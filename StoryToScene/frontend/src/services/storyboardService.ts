import { getT } from '@/i18n'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'
import type { ImageQuotaSummary } from '@/services/characterService'
import type { CreditWallet } from '@/types/auth'
import { api } from '@/lib/api'
import {
  CAMERA_MOVES,
  SHOT_SIZES,
  type CameraMove,
  type Shot,
  type ShotPatch,
  type ShotSize,
  type Storyboard,
  type StoryboardScene,
} from '@/features/storyboard/lib/storyboard-storage'

export type ApiShotAsset = {
  id: string
  name: string
  asset_type: string
  approved_image_id?: string | null
  approved_image_url?: string | null
}

export type ApiShotScene = {
  id: string
  scene_order: number
  title: string
  description: string | null
}

export type ApiShotImageVariant = {
  id: string
  shot_id: string
  image_url: string
  cloudinary_public_id: string
  prompt_used: string
  tier: string
  reference_image_ids_json: number[]
  ai_job_id: string | null
  created_at: string | null
}

export type ApiTtsVoice = {
  id: number
  provider_voice_id: string
  label: string
  gender: 'female' | 'male' | 'neutral' | string | null
  language: string
  preview_url: string | null
  sort_order: number
  is_active: boolean
}

export type ApiShotAudio = {
  id: string
  shot_id: string
  audio_url: string
  cloudinary_public_id: string
  tts_voice_id: number
  speed_rate: 'slow' | 'normal' | 'fast'
  source_text_hash: string
  char_count: number
  audio_duration_seconds: number
  ai_job_id: string | null
  voice?: ApiTtsVoice | null
  created_at: string | null
}

export type VoiceQuotaSummary = {
  plan_code: string
  plan_name: string
  voice_chars_per_cycle: number
  used_voice_chars: number
  remaining_voice_chars: number
  cycle_start_date: string | null
  cycle_end_date: string | null
}

export type VoiceWorkspaceData = {
  voices: ApiTtsVoice[]
  target_language: string
  narrator: {
    tts_voice_id: number | null
    voice_speed: 'slow' | 'normal' | 'fast'
  }
  characters: Array<{
    asset_id: string
    name: string
    tts_voice_id: number | null
    voice_speed: 'slow' | 'normal' | 'fast'
  }>
  quota: VoiceQuotaSummary
  resona_configured?: boolean
  elevenlabs_configured?: boolean
}

export type ApiVideoModel = {
  id: string
  model_code: string
  display_name: string
  provider_name: string | null
  tier: string | null
  credits_per_unit: number
  pricing_unit: string
  is_free_test: boolean
  is_configured: boolean
  supports_lip_sync: boolean
  exact_duration: boolean
  supported_durations: number[] | null
  min_duration_seconds: number
  max_duration_seconds: number
  description: string
}

export type ApiFinalVideoRender = {
  id: string
  storyboard_id: string
  render_status: 'PENDING' | 'RENDERING' | 'COMPLETED' | 'FAILED' | string
  progress_percent: number
  external_job_id: string | null
  final_video_url: string | null
  srt_subtitle_url: string | null
  total_duration_seconds: number | null
  credits_consumed: number
  error_message: string | null
  settings?: {
    aspect?: string
    resolution?: string
    quality?: string
    burn_subtitles?: boolean
  } | null
  stats?: {
    total_scenes?: number
    video_clips?: number
    image_fallbacks?: number
    placeholder_cards?: number
    audio_tracks?: number
  } | null
  rendered_at: string | null
  created_at: string | null
  updated_at: string | null
}

export type ApiShotVideoVariant = {
  id: string
  shot_id: string
  source_image_variant_id: string | null
  ai_model_id?: string | null
  model?: {
    id: string
    model_code: string
    display_name: string | null
    tier: string | null
    provider_name: string | null
  } | null
  video_url: string
  cloudinary_public_id: string
  motion_prompt_used: string | null
  duration_seconds: number
  credits_consumed: number
  clip_key: string | null
  ai_job_id: string | null
  created_at: string | null
}

export type ApiShot = {
  id: string
  storyboard_id: string
  scene_id: string
  shot_number: number
  order_index: number
  description: string
  visual_prompt: string | null
  motion_prompt?: string | null
  shot_size: string | null
  camera_movement: string | null
  transition?: string | null
  dialogue_kind: 'dialogue' | 'narration' | null
  speaker_asset_id: string | null
  speaker_name: string | null
  dialogue_text: string | null
  delivery: string | null
  sound_fx_description: string | null
  duration_seconds: number
  active_image_variant_id: string | null
  active_video_variant_id: string | null
  active_audio_id: string | null
  active_image_variant?: ApiShotImageVariant | null
  image_variants?: ApiShotImageVariant[]
  active_video_variant?: ApiShotVideoVariant | null
  video_variants?: ApiShotVideoVariant[]
  active_audio?: ApiShotAudio | null
  scene?: ApiShotScene
  assets?: ApiShotAsset[]
}

export type ApiStoryboard = {
  id: string
  episode_id: string
  script_version_id: string
  total_scenes: number
  total_shots: number
  total_duration_seconds: number
  director_plan_json: Record<string, unknown>
  generated_at: string | null
  shots?: ApiShot[]
  created_at: string | null
  updated_at: string | null
}

export type ApiStoryboardEpisode = {
  id: string
  episode_number: number
  title: string
  has_script_content: boolean
  storyboard: ApiStoryboard | null
}

export type ApiDirectorMessage = {
  id: string
  sender: 'user' | 'assistant'
  message_text: string
  structured_data_json: Record<string, unknown> | null
  created_at: string | null
}

export type ApiAiJobStatus = 'QUEUED' | 'RUNNING' | 'COMPLETED' | 'FAILED'

export type ApiAiJobDispatchResponse = {
  job_id: string
  id: string
  job_type: 'generate_frames' | 'generate_voices' | 'generate_videos' | string
  status: ApiAiJobStatus
  progress: number
}

export type ApiVideoDispatchResponse = {
  job_id: string | null
  id: string | null
  job_type: 'generate_videos'
  status: ApiAiJobStatus
  progress: number
  already_up_to_date: boolean
  allowed_shots: number
  skipped_due_to_credits: number
  skipped_missing_frame: number[]
  skipped_up_to_date: number[]
  reserved_credits: number
  warnings: string[]
  wallet?: CreditWallet | null
}

export type ApiAiJobResult = {
  generated_count?: number
  variant_ids?: number[]
  audio_ids?: number[]
  failed_shots?: Array<{ shot_number: number; error: string }>
  skipped_due_to_quota?: number
  skipped_due_to_credits?: number
  skipped_up_to_date?: number
  credits_committed?: number
  credits_refunded?: number
  tier?: string
}

export type ApiAiJob<TQuota = ImageQuotaSummary | VoiceQuotaSummary | null> = {
  id: string
  job_type: 'generate_frames' | 'generate_voices' | 'generate_videos' | string
  status: ApiAiJobStatus
  progress: number
  result_json: ApiAiJobResult | null
  error_message: string | null
  storyboard: ApiStoryboard | null
  quota: TQuota
  wallet?: CreditWallet | null
}

export type ApiChatModel = {
  id: string
  model_code: string
  display_name: string
  is_default: boolean
  description: string
}

export type StoryboardWorkspaceResponse = {
  project_aspect_ratio?: '16:9' | '9:16' | '1:1'
  episodes: ApiStoryboardEpisode[]
  messages: ApiDirectorMessage[]
  quota: {
    plan_code: string
    plan_name: string
    daily_ai_chats_limit: number
    used_ai_chats: number
    remaining_ai_chats: number
  }
  gemini_configured?: boolean
  chat_models?: ApiChatModel[]
}

export function mapApiStoryboardToFrontend(
  apiBoard: ApiStoryboard,
  aspectRatio: '16:9' | '9:16' | '1:1' = '16:9',
  existingBoard?: Storyboard,
): Storyboard {
  const existingShotsByNumber = new Map<number, Shot>()
  if (existingBoard) {
    for (const scene of existingBoard.scenes) {
      for (const shot of scene.shots) {
        existingShotsByNumber.set(shot.number, shot)
      }
    }
  }

  const sceneGroups = new Map<string, StoryboardScene>()

  for (const apiShot of apiBoard.shots ?? []) {
    const sceneId = apiShot.scene_id
    if (!sceneGroups.has(sceneId)) {
      sceneGroups.set(sceneId, {
        id: sceneId,
        number: apiShot.scene?.scene_order ?? sceneGroups.size + 1,
        heading: apiShot.scene?.title ?? getT().storyboard.sceneFallback(sceneGroups.size + 1),
        shots: [],
      })
    }

    const prev = existingShotsByNumber.get(apiShot.shot_number)
    const size = SHOT_SIZES.includes(apiShot.shot_size as ShotSize)
      ? (apiShot.shot_size as ShotSize)
      : 'Trung cảnh'
    const movement = CAMERA_MOVES.includes(apiShot.camera_movement as CameraMove)
      ? (apiShot.camera_movement as CameraMove)
      : 'Đứng yên'

    const characters = (apiShot.assets ?? []).map((a) => a.name)
    if (apiShot.speaker_name && !characters.includes(apiShot.speaker_name)) {
      characters.push(apiShot.speaker_name)
    }
    const assetRefs = (apiShot.assets ?? []).map((a) => ({
      id: a.id,
      name: a.name,
      approvedImageUrl: a.approved_image_url ?? null,
    }))

    const mappedShot: Shot = {
      id: apiShot.id,
      number: apiShot.shot_number,
      size,
      movement,
      description: apiShot.description,
      ...(apiShot.motion_prompt ? { motionPrompt: apiShot.motion_prompt } : {}),
      characters,
      ...(assetRefs.length > 0 ? { assetRefs } : prev?.assetRefs ? { assetRefs: prev.assetRefs } : {}),
      ...(apiShot.speaker_name ? { character: apiShot.speaker_name } : {}),
      ...(apiShot.dialogue_kind === 'narration' && apiShot.dialogue_text
        ? { narration: apiShot.dialogue_text }
        : apiShot.dialogue_text
          ? { dialogue: apiShot.dialogue_text }
          : {}),
      ...(apiShot.delivery ? { delivery: apiShot.delivery } : {}),
      sound: apiShot.sound_fx_description ?? '',
      duration: Math.max(1, Math.round(apiShot.duration_seconds)),
      ...(apiShot.active_image_variant?.image_url
        ? { image: apiShot.active_image_variant.image_url }
        : apiShot.active_image_variant === undefined && prev?.image
          ? { image: prev.image }
          : {}),
      ...(apiShot.active_image_variant_id
        ? { activeImageVariantId: apiShot.active_image_variant_id }
        : apiShot.active_image_variant_id === undefined && prev?.activeImageVariantId
          ? { activeImageVariantId: prev.activeImageVariantId }
          : {}),
      ...(apiShot.image_variants && apiShot.image_variants.length > 0
        ? {
            imageVariants: [...apiShot.image_variants]
              .sort((a, b) => Number(a.id) - Number(b.id))
              .map((variant) => ({
                id: variant.id,
                imageUrl: variant.image_url,
                tier: variant.tier,
                promptUsed: variant.prompt_used,
                createdAt: variant.created_at,
              })),
          }
        : apiShot.image_variants === undefined && prev?.imageVariants
          ? { imageVariants: prev.imageVariants }
          : {}),
      ...(prev?.frame ? { frame: prev.frame } : {}),
      ...(apiShot.active_audio
        ? {
            voice: {
              [apiShot.dialogue_kind === 'narration' ? 'narration' : 'dialogue']: {
                id: apiShot.active_audio.id,
                audioUrl: apiShot.active_audio.audio_url,
                ttsVoiceId: apiShot.active_audio.tts_voice_id,
                speedRate: apiShot.active_audio.speed_rate,
                sourceTextHash: apiShot.active_audio.source_text_hash,
                charCount: apiShot.active_audio.char_count,
                durationSeconds: apiShot.active_audio.audio_duration_seconds,
                aiJobId: apiShot.active_audio.ai_job_id,
                startedAt: 0,
                durationMs: 0,
                key: apiShot.active_audio.source_text_hash,
                chars: apiShot.active_audio.char_count,
              },
            },
          }
        : {}),
      ...(apiShot.active_video_variant?.video_url
        ? {
            clip: {
              id: apiShot.active_video_variant.id,
              aiModelId: apiShot.active_video_variant.ai_model_id ?? null,
              modelDisplayName: apiShot.active_video_variant.model?.display_name ?? null,
              videoUrl: apiShot.active_video_variant.video_url,
              sourceImageVariantId: apiShot.active_video_variant.source_image_variant_id,
              motionPromptUsed: apiShot.active_video_variant.motion_prompt_used,
              durationSeconds: apiShot.active_video_variant.duration_seconds,
              creditsConsumed: apiShot.active_video_variant.credits_consumed,
              clipKey: apiShot.active_video_variant.clip_key,
              aiJobId: apiShot.active_video_variant.ai_job_id,
              startedAt: 0,
              durationMs: 0,
              seed: 0,
              resolution: '720p',
              key: apiShot.active_video_variant.clip_key ?? apiShot.active_video_variant.id,
              model: apiShot.active_video_variant.model?.model_code ?? 'json2video-motion',
              length: Math.max(2, Math.round(apiShot.active_video_variant.duration_seconds)),
            },
          }
        : prev?.clip
          ? { clip: prev.clip }
          : {}),
      ...(apiShot.video_variants && apiShot.video_variants.length > 0
        ? {
            videoVariants: apiShot.video_variants.map((variant) => ({
              id: variant.id,
              aiModelId: variant.ai_model_id ?? null,
              modelDisplayName: variant.model?.display_name ?? null,
              videoUrl: variant.video_url,
              sourceImageVariantId: variant.source_image_variant_id,
              motionPromptUsed: variant.motion_prompt_used,
              durationSeconds: variant.duration_seconds,
              creditsConsumed: variant.credits_consumed,
              clipKey: variant.clip_key,
              aiJobId: variant.ai_job_id,
              startedAt: 0,
              durationMs: 0,
              seed: 0,
              resolution: '720p',
              key: variant.clip_key ?? variant.id,
              model: variant.model?.model_code ?? 'json2video-motion',
              length: Math.max(2, Math.round(variant.duration_seconds)),
            })),
          }
        : {}),
      ...(apiShot.transition
        ? { transition: apiShot.transition }
        : prev?.transition
          ? { transition: prev.transition }
          : {}),
    }

    sceneGroups.get(sceneId)!.shots.push(mappedShot)
  }

  const scenes = [...sceneGroups.values()].sort((a, b) => a.number - b.number)

  const nextAspect = aspectRatio
  const existingExportAspect = existingBoard?.aspectRatio !== nextAspect
    ? nextAspect
    : (existingBoard?.exportSettings?.aspect ?? nextAspect)

  return {
    scriptId: apiBoard.episode_id,
    aspectRatio: nextAspect,
    scenes,
    ...(existingBoard?.exportSettings
      ? { exportSettings: { ...existingBoard.exportSettings, aspect: existingExportAspect } }
      : {}),
    ...(existingBoard?.videoSettings ? { videoSettings: existingBoard.videoSettings } : {}),
    ...(existingBoard?.exportJob ? { exportJob: existingBoard.exportJob } : {}),
    createdAt: apiBoard.created_at ?? new Date().toISOString(),
    updatedAt: apiBoard.updated_at ?? new Date().toISOString(),
  }
}

export function mapShotPatchToApiPayload(patch: ShotPatch): Record<string, unknown> {
  const payload: Record<string, unknown> = {}

  if (patch.description !== undefined) payload.description = patch.description
  if (patch.motionPrompt !== undefined) payload.motion_prompt = patch.motionPrompt.trim() || null
  if (patch.size !== undefined) payload.shot_size = patch.size
  if (patch.movement !== undefined) payload.camera_movement = patch.movement
  if (patch.duration !== undefined) payload.duration_seconds = patch.duration
  if (patch.sound !== undefined) payload.sound_fx_description = patch.sound
  if (patch.delivery !== undefined) payload.delivery = patch.delivery || null
  if (patch.transition !== undefined) payload.transition = patch.transition.trim() || null
  if (patch.characters !== undefined) payload.character_names = patch.characters
  if (patch.image !== undefined) {
    if (patch.image.startsWith('data:image/')) {
      payload.image_data_url = patch.image
    } else if (patch.image === '') {
      payload.remove_image = true
    }
  }

  if (patch.narration !== undefined && patch.narration.trim() !== '') {
    payload.dialogue_kind = 'narration'
    payload.dialogue_text = patch.narration.trim()
    payload.speaker_name = null
  } else if (patch.dialogue !== undefined) {
    const trimmed = patch.dialogue.trim()
    payload.dialogue_kind = trimmed ? 'dialogue' : null
    payload.dialogue_text = trimmed || null
    payload.speaker_name = trimmed ? (patch.character?.trim() || 'Nhân vật') : null
  } else if (patch.character !== undefined) {
    payload.speaker_name = patch.character.trim() || null
  }

  return payload
}

export const storyboardService = {
  async getWorkspace(projectId: string | number): Promise<StoryboardWorkspaceResponse> {
    const { data } = await api.get<{ data: StoryboardWorkspaceResponse }>(
      `/projects/${encodeURIComponent(String(projectId))}/storyboards`,
    )
    return data.data
  },

  async generate(projectId: string | number, episodeId: string | number, modelCode?: string) {
    const { data } = await api.post<{
      message: string
      data: {
        storyboard: ApiStoryboard
        quota: StoryboardWorkspaceResponse['quota']
        used_model?: string | null
      }
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/storyboard/generate`,
      modelCode ? { model_code: modelCode } : {},
      { timeout: 120_000 },
    )
    return data.data
  },

  async updateShot(
    projectId: string | number,
    episodeId: string | number,
    shotNumber: number,
    patch: ShotPatch,
  ): Promise<ApiStoryboard> {
    const { data } = await api.patch<{ message: string; data: ApiStoryboard }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/storyboard/shots/${shotNumber}`,
      mapShotPatchToApiPayload(patch),
    )
    return data.data
  },

  async chat(
    projectId: string | number,
    episodeId: string | number,
    message: string,
    modelCode?: string,
  ): Promise<StoryboardWorkspaceResponse> {
    const { data } = await api.post<{ message: string; data: StoryboardWorkspaceResponse }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/storyboard/chat`,
      modelCode ? { message, model_code: modelCode } : { message },
      { timeout: 120_000 },
    )
    return data.data
  },

  async generateFrames(
    projectId: string | number,
    episodeId: string | number,
    shotNumbers: number[],
    tier: GenerationTierId,
  ): Promise<ApiAiJobDispatchResponse> {
    const { data } = await api.post<{
      message: string
      data: ApiAiJobDispatchResponse
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/frames/generate`,
      { shot_numbers: shotNumbers, tier },
    )
    return data.data
  },

  async selectFrameVariant(
    projectId: string | number,
    episodeId: string | number,
    shotNumber: number,
    variantId: string | number,
  ): Promise<ApiStoryboard> {
    const { data } = await api.post<{ message: string; data: ApiStoryboard }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/shots/${shotNumber}/frames/select`,
      { variant_id: Number(variantId) },
    )
    return data.data
  },

  async getAiJob<TQuota = ImageQuotaSummary | VoiceQuotaSummary | null>(
    projectId: string | number,
    jobId: string,
  ): Promise<ApiAiJob<TQuota>> {
    const { data } = await api.get<{ data: ApiAiJob<TQuota> }>(
      `/projects/${encodeURIComponent(String(projectId))}/ai-jobs/${encodeURIComponent(jobId)}`,
    )
    return data.data
  },

  async getVoiceWorkspace(projectId: string | number): Promise<VoiceWorkspaceData> {
    const { data } = await api.get<{ data: VoiceWorkspaceData }>(
      `/projects/${encodeURIComponent(String(projectId))}/voice/workspace`,
    )
    return data.data
  },

  async updateVoiceSetting(
    projectId: string | number,
    payload: {
      speaker_type: 'narrator' | 'character'
      asset_id?: string | number | null
      speaker_name?: string | null
      tts_voice_id: number
      speed_rate: 'slow' | 'normal' | 'fast'
    },
  ): Promise<VoiceWorkspaceData> {
    const { data } = await api.put<{ message: string; data: VoiceWorkspaceData }>(
      `/projects/${encodeURIComponent(String(projectId))}/voice/settings`,
      payload,
    )
    return data.data
  },

  async generateVoices(
    projectId: string | number,
    episodeId: string | number,
    shotNumbers: number[] = [],
  ): Promise<ApiAiJobDispatchResponse> {
    const { data } = await api.post<{
      message: string
      data: ApiAiJobDispatchResponse
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/voice/generate`,
      { shot_numbers: shotNumbers },
    )
    return data.data
  },

  async getVideoModels(): Promise<ApiVideoModel[]> {
    const { data } = await api.get<{ data: ApiVideoModel[] }>('/video-models')
    return data.data
  },

  async generateVideos(
    projectId: string | number,
    episodeId: string | number,
    shotNumbers: number[] = [],
    modelCode?: string,
    shotModels?: Record<number, string>,
  ): Promise<{ message: string; data: ApiVideoDispatchResponse }> {
    const payload: Record<string, unknown> = { shot_numbers: shotNumbers }
    if (modelCode) payload.model_code = modelCode
    if (shotModels && Object.keys(shotModels).length > 0) payload.shot_models = shotModels

    const { data } = await api.post<{
      message: string
      data: ApiVideoDispatchResponse
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/video/generate`,
      payload,
    )
    return data
  },

  async selectVideoVariant(
    projectId: string | number,
    episodeId: string | number,
    shotNumber: number,
    variantId: string | number,
  ): Promise<ApiStoryboard> {
    const { data } = await api.post<{ message: string; data: ApiStoryboard }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/shots/${shotNumber}/video/select`,
      { variant_id: Number(variantId) },
    )
    return data.data
  },

  async getFinalVideoExports(
    projectId: string | number,
    episodeId: string | number,
  ): Promise<ApiFinalVideoRender[]> {
    const { data } = await api.get<{ data: ApiFinalVideoRender[] }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/video/exports`,
    )
    return data.data
  },

  async startFinalVideoExport(
    projectId: string | number,
    episodeId: string | number,
    payload: {
      aspect?: string
      resolution?: string
      quality?: 'draft' | 'standard' | 'high'
      burn_subtitles?: boolean
    },
  ): Promise<{ message: string; data: ApiFinalVideoRender }> {
    const { data } = await api.post<{ message: string; data: ApiFinalVideoRender }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/video/export`,
      payload,
    )
    return data
  },

  async getFinalVideoExportStatus(
    projectId: string | number,
    episodeId: string | number,
    renderId: string | number,
  ): Promise<ApiFinalVideoRender> {
    const { data } = await api.get<{ data: ApiFinalVideoRender }>(
      `/projects/${encodeURIComponent(String(projectId))}/episodes/${encodeURIComponent(String(episodeId))}/video/exports/${encodeURIComponent(String(renderId))}`,
    )
    return data.data
  },
}
