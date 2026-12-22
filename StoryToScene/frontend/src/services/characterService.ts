import { api } from '@/lib/api'
import type { Character, CharacterVersion } from '@/features/characters/lib/character-storage'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'

export type ImageTierQuota = {
  limit: number
  used: number
  remaining: number
}

export type ImageQuotaSummary = {
  plan_code: string
  plan_name: string
  standard: ImageTierQuota
  premium: ImageTierQuota
}

export type ApiProjectAssetImage = {
  id: string
  asset_id: string
  version_number: number
  image_url: string
  cloudinary_public_id: string
  prompt_used: string
  tier: GenerationTierId | string
  ai_job_id: string | null
  created_at: string | null
}

export type ApiProjectAsset = {
  id: string
  project_id: string
  asset_type: 'character' | 'location' | 'prop'
  name: string
  role_type: string | null
  description: string
  visual_prompt: string | null
  is_locked: boolean
  approved_image_id: string | null
  lock_metadata_json: { episode_ids?: string[] } | null
  approved_image?: ApiProjectAssetImage | null
  images?: ApiProjectAssetImage[]
  created_at: string | null
  updated_at: string | null
}

export function getApprovedAssetImage(asset: ApiProjectAsset): ApiProjectAssetImage | null {
  if (!asset.approved_image_id) return null
  if (asset.approved_image && asset.approved_image.id === asset.approved_image_id) {
    return asset.approved_image
  }
  return asset.images?.find((img) => img.id === asset.approved_image_id) ?? null
}

export function mapAssetToCharacter(asset: ApiProjectAsset): Character {
  const images = asset.images ?? []
  const approvedImage = getApprovedAssetImage(asset)
  const versions: CharacterVersion[] = images.map((img) => ({
    id: img.id,
    number: img.version_number,
    description: img.prompt_used || asset.description,
    tier: img.tier === 'premium' ? 'premium' : 'standard',
    createdAt: img.created_at ?? asset.created_at ?? new Date().toISOString(),
    generated: true,
    image: img.image_url,
  }))

  const activeVersionId =
    asset.approved_image_id && versions.some((v) => v.id === asset.approved_image_id)
      ? asset.approved_image_id
      : versions[0]?.id ?? ''

  return {
    id: asset.id,
    kind: asset.asset_type,
    name: asset.name,
    description: asset.description,
    episodeIds: Array.isArray(asset.lock_metadata_json?.episode_ids)
      ? asset.lock_metadata_json.episode_ids
      : [],
    versions,
    activeVersionId,
    approvedImageId: asset.approved_image_id,
    approvedImageUrl: approvedImage?.image_url ?? null,
    lockAppearance: asset.is_locked,
    createdAt: asset.created_at ?? new Date().toISOString(),
    updatedAt: asset.updated_at ?? new Date().toISOString(),
  }
}

export const characterService = {
  async list(projectId: string | number): Promise<{
    characters: Character[]
    rawAssets: ApiProjectAsset[]
    quota: ImageQuotaSummary
    image_ai_configured: boolean
  }> {
    const { data } = await api.get<{
      data: {
        characters: ApiProjectAsset[]
        quota: ImageQuotaSummary
        image_ai_configured: boolean
      }
    }>(`/projects/${encodeURIComponent(String(projectId))}/characters`)

    return {
      rawAssets: data.data.characters,
      characters: data.data.characters.map(mapAssetToCharacter),
      quota: data.data.quota,
      image_ai_configured: data.data.image_ai_configured,
    }
  },

  async get(
    projectId: string | number,
    assetId: string | number,
  ): Promise<{
    character: Character
    rawAsset: ApiProjectAsset
    quota: ImageQuotaSummary
    image_ai_configured: boolean
  }> {
    const { data } = await api.get<{
      data: {
        character: ApiProjectAsset
        quota: ImageQuotaSummary
        image_ai_configured: boolean
      }
    }>(`/projects/${encodeURIComponent(String(projectId))}/characters/${encodeURIComponent(String(assetId))}`)

    return {
      rawAsset: data.data.character,
      character: mapAssetToCharacter(data.data.character),
      quota: data.data.quota,
      image_ai_configured: data.data.image_ai_configured,
    }
  },

  async create(
    projectId: string | number,
    payload: {
      asset_type?: 'character' | 'location' | 'prop'
      name: string
      description: string
      episode_ids?: string[]
    },
  ): Promise<{ character: Character; rawAsset: ApiProjectAsset }> {
    const { data } = await api.post<{ message: string; data: ApiProjectAsset }>(
      `/projects/${encodeURIComponent(String(projectId))}/characters`,
      payload,
    )
    return {
      rawAsset: data.data,
      character: mapAssetToCharacter(data.data),
    }
  },

  async update(
    projectId: string | number,
    assetId: string | number,
    payload: {
      name?: string
      description?: string
      is_locked?: boolean
      episode_ids?: string[]
    },
  ): Promise<{ character: Character; rawAsset: ApiProjectAsset }> {
    const { data } = await api.patch<{ message: string; data: ApiProjectAsset }>(
      `/projects/${encodeURIComponent(String(projectId))}/characters/${encodeURIComponent(String(assetId))}`,
      payload,
    )
    return {
      rawAsset: data.data,
      character: mapAssetToCharacter(data.data),
    }
  },

  async generateImage(
    projectId: string | number,
    assetId: string | number,
    payload: {
      tier: GenerationTierId
      prompt?: string
      reference_image?: File | null
      reference_image_id?: string | number | null
    },
  ): Promise<{
    character: Character
    rawAsset: ApiProjectAsset
    image: ApiProjectAssetImage
    quota: ImageQuotaSummary
  }> {
    let body: FormData | { tier: GenerationTierId; prompt?: string; reference_image_id?: number }
    if (payload.reference_image) {
      const formData = new FormData()
      formData.append('tier', payload.tier)
      if (payload.prompt?.trim()) {
        formData.append('prompt', payload.prompt.trim())
      }
      formData.append('reference_image', payload.reference_image)
      body = formData
    } else {
      body = {
        tier: payload.tier,
        ...(payload.prompt?.trim() ? { prompt: payload.prompt.trim() } : {}),
        ...(payload.reference_image_id ? { reference_image_id: Number(payload.reference_image_id) } : {}),
      }
    }

    const { data } = await api.post<{
      message: string
      data: {
        character: ApiProjectAsset
        image: ApiProjectAssetImage
        quota: ImageQuotaSummary
      }
    }>(
      `/projects/${encodeURIComponent(String(projectId))}/characters/${encodeURIComponent(String(assetId))}/generate-image`,
      body,
      { timeout: 125_000 },
    )
    return {
      rawAsset: data.data.character,
      character: mapAssetToCharacter(data.data.character),
      image: data.data.image,
      quota: data.data.quota,
    }
  },

  async approveImage(
    projectId: string | number,
    assetId: string | number,
    imageId: string | number,
  ): Promise<{ character: Character; rawAsset: ApiProjectAsset }> {
    const { data } = await api.post<{ message: string; data: ApiProjectAsset }>(
      `/projects/${encodeURIComponent(String(projectId))}/characters/${encodeURIComponent(String(assetId))}/approve`,
      { image_id: Number(imageId) },
    )
    return {
      rawAsset: data.data,
      character: mapAssetToCharacter(data.data),
    }
  },

  async delete(projectId: string | number, assetId: string | number): Promise<void> {
    await api.delete(
      `/projects/${encodeURIComponent(String(projectId))}/characters/${encodeURIComponent(String(assetId))}`,
    )
  },
}
