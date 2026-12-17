import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Check, Clock, ImagePlus, LoaderCircle, PencilLine, Plus, RefreshCw, Trash2 } from 'lucide-react'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { GenerationTierId } from '@/features/characters/types/generation-tier'
import { generationTierLabel } from '@/features/characters/lib/generation-usage'
import { nameKey, saveCharacters } from '@/features/characters/lib/character-storage'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { isApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import {
  characterService,
  getApprovedAssetImage,
  mapAssetToCharacter,
  type ApiProjectAsset,
  type ImageQuotaSummary,
} from '@/services/characterService'
import { allShots, renameCharacterInStoryboards, sceneCharacters, type Storyboard } from '../lib/storyboard-storage'
import { CharacterEditorDialog, type CharacterEditorValues } from './CharacterEditorDialog'
import { CharacterSampleImage } from './CharacterSampleImage'
import { getT, useT } from '@/i18n'

type FrameCharacterPanelProps = {
  projectId: string
  storyboard: Storyboard
  tier: GenerationTierId
  quota?: ImageQuotaSummary | null
  assets?: ApiProjectAsset[]
  loading?: boolean
  onAssetsChange?: (assets: ApiProjectAsset[]) => void
  onQuotaChange?: (quota: ImageQuotaSummary) => void
  /** Báo màn hình đọc lại dữ liệu sau khi nhân vật / cú máy thay đổi. */
  onChanged: () => void
  /** Lưu danh sách nhân vật trong khung của một cú máy; false = không lưu được. */
  onShotCharactersChange: (shotNumber: number, names: string[]) => boolean
}

type EditorState = { mode: 'create' | 'edit'; key: number; characterId?: string; name: string }

/**
 * Nhân vật ở bước Khung hình – lấy trực tiếp từ database (`project_assets` với `asset_type = 'character'`).
 * Ảnh hiển thị chính thức lấy từ con trỏ `project_assets.approved_image_id` -> `project_asset_images.image_url`.
 */
export function FrameCharacterPanel({
  projectId,
  storyboard,
  tier,
  quota: propQuota,
  assets: propAssets,
  loading: propLoading = false,
  onAssetsChange,
  onQuotaChange,
  onChanged,
  onShotCharactersChange,
}: FrameCharacterPanelProps) {
  const t = useT()
  const [localAssets, setLocalAssets] = useState<ApiProjectAsset[]>([])
  const [localQuota, setLocalQuota] = useState<ImageQuotaSummary | null>(null)
  const [localLoading, setLocalLoading] = useState(propAssets === undefined)
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [editor, setEditor] = useState<EditorState | null>(null)
  const [pendingDelete, setPendingDelete] = useState<ApiProjectAsset | null>(null)
  const [generatingAssetId, setGeneratingAssetId] = useState<string | null>(null)
  const [approvingImageId, setApprovingImageId] = useState<string | null>(null)
  const [deleting, setDeleting] = useState(false)

  useEffect(() => {
    if (propAssets !== undefined) return
    let cancelled = false
    characterService
      .list(projectId)
      .then((res) => {
        if (cancelled) return
        setLocalAssets(res.rawAssets)
        setLocalQuota(res.quota)
        saveCharacters(projectId, res.characters)
      })
      .catch((error) => {
        if (cancelled) return
        toast.error(isApiError(error) ? error.message : getT().storyboard.characterPanel.loadFailed)
      })
      .finally(() => {
        if (!cancelled) setLocalLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [projectId, propAssets])

  const allAssets = propAssets ?? localAssets
  const characters = allAssets.filter((asset) => asset.asset_type === 'character')
  const quota = propQuota ?? localQuota
  const loading = propAssets !== undefined ? propLoading : localLoading
  const selected = characters.find((asset) => asset.id === selectedId) ?? null
  // Tên xuất hiện trong cú máy của tập nhưng chưa có ở danh sách → gợi ý thêm
  const missingNames = [...new Set(storyboard.scenes.flatMap(sceneCharacters))].filter(
    (name) => !characters.some((asset) => nameKey(asset.name) === nameKey(name)),
  )

  const openEditor = (state: Omit<EditorState, 'key'>) => setEditor((current) => ({ ...state, key: (current?.key ?? 0) + 1 }))

  function syncAssets(nextAssets: ApiProjectAsset[]) {
    if (onAssetsChange) {
      onAssetsChange(nextAssets)
    } else {
      setLocalAssets(nextAssets)
    }
    saveCharacters(projectId, nextAssets.map(mapAssetToCharacter))
  }

  function syncQuota(nextQuota: ImageQuotaSummary) {
    if (onQuotaChange) {
      onQuotaChange(nextQuota)
    } else {
      setLocalQuota(nextQuota)
    }
  }

  async function submit(values: CharacterEditorValues): Promise<boolean> {
    if (!editor) return false

    try {
      if (editor.mode === 'create') {
        const res = await characterService.create(projectId, {
          asset_type: 'character',
          name: values.name,
          description: values.description,
          episode_ids: [storyboard.scriptId],
        })
        const nextAssets = [...allAssets, res.rawAsset]
        syncAssets(nextAssets)
        setSelectedId(res.rawAsset.id)
        setEditor(null)
        onChanged()
        toast.success(t.storyboard.characterPanel.added(res.rawAsset.name))
        return true
      }

      const current = characters.find((asset) => asset.id === editor.characterId)
      if (!current) return false

      const res = await characterService.update(projectId, current.id, {
        name: values.name,
        description: values.description,
      })
      const nextAssets = allAssets.map((item) => (item.id === current.id ? res.rawAsset : item))
      syncAssets(nextAssets)

      // Đổi tên → cập nhật các cú máy đang dùng nhân vật (mọi tập)
      const renamed = current.name !== res.rawAsset.name
        ? renameCharacterInStoryboards(projectId, current.name, res.rawAsset.name)
        : 0
      setEditor(null)
      onChanged()
      toast.success(
        t.storyboard.characterPanel.updated(res.rawAsset.name),
        renamed > 0 ? { description: t.storyboard.characterPanel.renamedIn(renamed) } : undefined,
      )
      return true
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.storyboard.characterPanel.saveFailed)
      return false
    }
  }

  async function generateSample(asset: ApiProjectAsset) {
    if (generatingAssetId) return
    setGeneratingAssetId(asset.id)
    try {
      const generated = await characterService.generateImage(projectId, asset.id, { tier })
      syncQuota(generated.quota)

      let latestAsset = generated.rawAsset
      // Khi nhân vật chưa khóa ngoại hình, ảnh mới tạo tự động được duyệt làm ảnh chính thức
      if (!asset.is_locked) {
        const approved = await characterService.approveImage(projectId, asset.id, generated.image.id)
        latestAsset = approved.rawAsset
      }

      syncAssets(allAssets.map((item) => (item.id === asset.id ? latestAsset : item)))
      onChanged()
      toast.success(t.storyboard.characterPanel.sampleGenerated(generated.image.version_number, asset.name))
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.storyboard.characterPanel.sampleGenerateFailed)
    } finally {
      setGeneratingAssetId(null)
    }
  }

  async function chooseReference(asset: ApiProjectAsset, imageId: string) {
    if (approvingImageId) return
    setApprovingImageId(imageId)
    try {
      const res = await characterService.approveImage(projectId, asset.id, imageId)
      syncAssets(allAssets.map((item) => (item.id === asset.id ? res.rawAsset : item)))
      onChanged()
      toast.success(t.storyboard.characterPanel.referenceChanged)
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.storyboard.characterPanel.sampleApproveFailed)
    } finally {
      setApprovingImageId(null)
    }
  }

  async function deleteCharacter(asset: ApiProjectAsset) {
    if (deleting) return
    setDeleting(true)
    try {
      await characterService.delete(projectId, asset.id)
      syncAssets(allAssets.filter((item) => item.id !== asset.id))
      setPendingDelete(null)
      if (selectedId === asset.id) setSelectedId(null)
      onChanged()
      toast.success(t.storyboard.characterPanel.deleted(asset.name))
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.storyboard.characterPanel.deleteFailed)
    } finally {
      setDeleting(false)
    }
  }

  function toggleShot(asset: ApiProjectAsset, shotNumber: number) {
    const shot = allShots(storyboard).find((item) => item.number === shotNumber)
    if (!shot) return
    const has = shot.characters.some((name) => nameKey(name) === nameKey(asset.name))
    const names = has
      ? shot.characters.filter((name) => nameKey(name) !== nameKey(asset.name))
      : [...shot.characters, asset.name]
    if (!onShotCharactersChange(shotNumber, names)) toast.error(t.storyboard.director.shotSaveFailed)
  }

  return (
    <section aria-label={t.storyboard.character} className="rounded-xl border border-[#eceef1] bg-white p-4">
      <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h3 className="m-0 text-sm font-semibold text-[#111827]">
          {t.storyboard.characterPanel.label}{' '}
          <span className="ml-1 text-xs font-normal text-[#6b7280]">{t.storyboard.characterPanel.hint}</span>
        </h3>
        <Link className="text-xs font-medium text-[#198c22] hover:underline" to={projectPaths.characters(projectId)}>
          {t.storyboard.characterPanel.manageLink}
        </Link>
      </div>

      {/* Danh sách vòng tròn */}
      {loading ? (
        <p className="mb-0 mt-4 text-xs text-[#6b7280]" role="status">
          {t.storyboard.characterPanel.loading}
        </p>
      ) : (
        <ul className="m-0 mt-4 flex list-none flex-wrap gap-x-2 gap-y-3 p-0">
          {characters.map((character) => {
            const approvedImage = getApprovedAssetImage(character)
            const approvedImageUrl = approvedImage?.image_url ?? null
            const isGenerating = generatingAssetId === character.id
            const status: 'ready' | 'generating' | 'none' = isGenerating
              ? 'generating'
              : approvedImageUrl
                ? 'ready'
                : 'none'
            const active = character.id === selectedId
            const hasUnapprovedImages = (character.images?.length ?? 0) > 0 && !approvedImageUrl
            return (
              <li key={character.id}>
                <button
                  aria-pressed={active}
                  className={cn(
                    'flex w-[92px] flex-col items-center rounded-xl px-1 pb-2 pt-2.5 text-center transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]',
                    active ? 'bg-[#f3faf2] ring-1 ring-[#39b536]' : 'hover:bg-[#f9fafb]',
                  )}
                  onClick={() => setSelectedId(active ? null : character.id)}
                  type="button"
                >
                  <span className="relative">
                    <CharacterSampleImage
                      className={cn('size-14 rounded-full text-lg ring-2', status === 'ready' ? 'ring-[#39b536]' : 'ring-[#e5e7eb]')}
                      imageUrl={approvedImageUrl}
                      name={character.name}
                    />
                    {status === 'ready' && (
                      <span className="absolute -bottom-0.5 -right-0.5 grid size-5 place-items-center rounded-full bg-[#39b536] text-white ring-2 ring-white">
                        <Check aria-hidden="true" className="size-3" strokeWidth={3} />
                      </span>
                    )}
                    {status === 'generating' && (
                      <span className="absolute inset-0 grid place-items-center rounded-full bg-white/60">
                        <LoaderCircle aria-hidden="true" className="size-5 animate-spin text-[#39b536]" />
                      </span>
                    )}
                  </span>
                  <span className="mt-1.5 w-full truncate text-[13px] font-semibold text-[#111827]">{character.name}</span>
                  <span className={cn('text-[11px] leading-4', status === 'ready' ? 'text-[#198c22]' : 'text-[#9ca3af]')}>
                    {status === 'ready'
                      ? t.storyboard.characterPanel.hasSample
                      : status === 'generating'
                        ? t.storyboard.characterPanel.generatingSample
                        : hasUnapprovedImages
                          ? t.storyboard.characterPanel.notApprovedShort
                          : t.storyboard.characterPanel.noSample}
                  </span>
                </button>
              </li>
            )
          })}
          <li>
            <button
              className="group flex w-[92px] flex-col items-center rounded-xl px-1 pb-2 pt-2.5 text-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
              onClick={() => openEditor({ mode: 'create', name: '' })}
              type="button"
            >
              <span className="grid size-14 place-items-center rounded-full border-2 border-dashed border-[#d1d5db] text-[#9ca3af] transition-colors group-hover:border-[#39b536] group-hover:text-[#39b536]">
                <Plus aria-hidden="true" className="size-5" />
              </span>
              <span className="mt-1.5 text-[13px] font-semibold text-[#374151]">{t.storyboard.characterPanel.add}</span>
              <span className="text-[11px] leading-4 text-[#9ca3af]">{t.storyboard.characterPanel.addSub}</span>
            </button>
          </li>
        </ul>
      )}

      {!loading && characters.length === 0 && (
        <p className="mb-0 mt-2 text-xs text-[#6b7280]">{t.storyboard.characterPanel.empty}</p>
      )}
      {!loading && missingNames.length > 0 && (
        <p className="mb-0 mt-2 flex flex-wrap items-center gap-1.5 text-xs text-[#b45309]">
          {t.storyboard.characterPanel.missingSamples}
          {missingNames.map((name) => (
            <button
              className="inline-flex h-6 items-center gap-1 rounded-md border border-[#fde68a] bg-[#fffbeb] px-2 font-medium hover:bg-[#fef3c7]"
              key={name}
              onClick={() => openEditor({ mode: 'create', name })}
              type="button"
            >
              <Plus aria-hidden="true" className="size-3" />
              {name}
            </button>
          ))}
        </p>
      )}

      {/* Chi tiết nhân vật */}
      {selected && (
        <CharacterDetailCard
          approvingImageId={approvingImageId}
          character={selected}
          generating={generatingAssetId === selected.id}
          key={selected.id}
          onChooseReference={(imageId) => void chooseReference(selected, imageId)}
          onDelete={() => setPendingDelete(selected)}
          onEdit={() => openEditor({ mode: 'edit', characterId: selected.id, name: selected.name })}
          onGenerate={() => void generateSample(selected)}
          onToggleShot={(shotNumber) => toggleShot(selected, shotNumber)}
          quota={quota}
          storyboard={storyboard}
          tier={tier}
        />
      )}

      {editor && (
        <CharacterEditorDialog
          initial={
            editor.mode === 'edit'
              ? { name: selected?.name ?? editor.name, description: characters.find((item) => item.id === editor.characterId)?.description ?? '' }
              : { name: editor.name, description: '' }
          }
          key={editor.key}
          mode={editor.mode}
          onClose={() => setEditor(null)}
          onSubmit={submit}
          open
          validateName={(name) => {
            if (!name.trim()) return t.storyboard.characterPanel.nameRequired
            const taken = characters.find(
              (item) => item.id !== editor.characterId && nameKey(item.name) === nameKey(name),
            )
            return taken ? t.characters.nameTaken(taken.name) : null
          }}
        />
      )}

      <ConfirmDeleteDialog
        confirmLabel={deleting ? t.storyboard.characterPanel.deleting : t.storyboard.characterPanel.delete}
        description={t.storyboard.characterPanel.deleteBody}
        onCancel={() => !deleting && setPendingDelete(null)}
        onConfirm={() => pendingDelete && void deleteCharacter(pendingDelete)}
        open={pendingDelete !== null}
        title={pendingDelete ? t.storyboard.characterPanel.deleteTitle(pendingDelete.name) : t.storyboard.characterPanel.deleteTitleGeneric}
      />
    </section>
  )
}

type CharacterDetailCardProps = {
  character: ApiProjectAsset
  storyboard: Storyboard
  tier: GenerationTierId
  quota: ImageQuotaSummary | null
  generating: boolean
  approvingImageId: string | null
  onEdit: () => void
  onGenerate: () => void
  onDelete: () => void
  onChooseReference: (imageId: string) => void
  onToggleShot: (shotNumber: number) => void
}

function CharacterDetailCard({
  character,
  storyboard,
  tier,
  quota,
  generating,
  approvingImageId,
  onEdit,
  onGenerate,
  onDelete,
  onChooseReference,
  onToggleShot,
}: CharacterDetailCardProps) {
  const t = useT()
  const approvedImage = getApprovedAssetImage(character)
  const approvedImageUrl = approvedImage?.image_url ?? null
  const samples = [...(character.images ?? [])].sort((a, b) => b.version_number - a.version_number)
  const status: 'ready' | 'generating' | 'none' = generating
    ? 'generating'
    : approvedImageUrl
      ? 'ready'
      : 'none'
  const tierLabel = generationTierLabel(tier).toLocaleLowerCase('vi')
  const remaining = quota ? quota[tier].remaining : null
  const limit = quota ? quota[tier].limit : null
  const shots = allShots(storyboard)

  return (
    <div className="mt-4 rounded-xl border border-[#e5efe4] bg-[#fbfdfb] p-4">
      <div className="flex gap-4 max-[560px]:flex-col">
        {/* Ảnh tham chiếu chính thức từ project_assets.approved_image_id -> project_asset_images.image_url */}
        <div className="relative w-[150px] shrink-0 max-[560px]:w-full max-[560px]:max-w-[200px]">
          <CharacterSampleImage
            className="aspect-[3/4] w-full rounded-lg text-4xl ring-1 ring-[#e5e7eb]"
            imageUrl={approvedImageUrl}
            name={character.name}
            showLabel
            tier={approvedImage?.tier ?? null}
          />
          {status === 'generating' && (
            <span className="absolute inset-0 grid place-items-center rounded-lg bg-white/70 text-center">
              <span className="flex flex-col items-center text-xs font-medium text-[#374151]">
                <LoaderCircle aria-hidden="true" className="mb-1.5 size-6 animate-spin text-[#39b536]" />
                {t.storyboard.characterPanel.generatingSampleLong}
              </span>
            </span>
          )}
        </div>

        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h4 className="m-0 text-base font-bold text-[#111827]">{character.name}</h4>
            <span
              className={cn(
                'inline-flex h-6 items-center gap-1 rounded-md px-2 text-xs font-medium',
                status === 'ready'
                  ? 'bg-[#ecf8eb] text-[#198c22]'
                  : status === 'generating'
                    ? 'bg-[#eff6ff] text-[#1d4ed8]'
                    : 'bg-[#f3f4f6] text-[#6b7280]',
              )}
            >
              {status === 'ready' && <Check aria-hidden="true" className="size-3" strokeWidth={3} />}
              {status === 'ready'
                ? t.storyboard.characterPanel.statusReady
                : status === 'generating'
                  ? t.storyboard.characterPanel.statusGenerating
                  : samples.length > 0
                    ? t.storyboard.characterPanel.notApproved
                    : t.storyboard.characterPanel.statusNone}
            </span>
            <button
              className="inline-flex h-7 items-center gap-1 rounded-md border border-[#e5e7eb] bg-white px-2.5 text-xs font-medium text-[#374151] hover:bg-[#f9fafb]"
              onClick={onEdit}
              type="button"
            >
              <PencilLine aria-hidden="true" className="size-3.5" />
              {t.storyboard.characterPanel.editInfo}
            </button>
          </div>

          <p className="mb-0 mt-2 whitespace-pre-line break-words text-[13px] leading-[22px] text-[#374151]">
            {character.description || <span className="text-[#9ca3af]">{t.storyboard.characterPanel.noDescription}</span>}
          </p>

          <div className="mt-3.5 flex flex-wrap items-center gap-2">
            <button
              className="inline-flex h-10 items-center gap-2 rounded-lg bg-[#39b536] px-4 text-[13px] font-semibold text-white shadow-sm transition-colors hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22] disabled:cursor-not-allowed disabled:bg-[#a7dca5]"
              disabled={generating || (remaining !== null && remaining === 0)}
              onClick={onGenerate}
              title={remaining === 0 ? t.storyboard.characterPanel.noCredits(tierLabel) : undefined}
              type="button"
            >
              {generating ? (
                <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
              ) : samples.length > 0 ? (
                <RefreshCw aria-hidden="true" className="size-4" />
              ) : (
                <ImagePlus aria-hidden="true" className="size-4" />
              )}
              {generating
                ? t.storyboard.characterPanel.generatingSampleLong
                : `${samples.length > 0 ? t.storyboard.characterPanel.regenerateSample : t.storyboard.characterPanel.generateSample}${t.storyboard.characterPanel.oneCredit(tierLabel)}`}
            </button>
            {remaining !== null && limit !== null && (
              <span className="text-xs text-[#6b7280]">
                {t.storyboard.characterPanel.remaining(remaining, limit)}
              </span>
            )}
            <button
              className="ml-auto inline-flex h-9 items-center gap-1.5 rounded-lg px-2.5 text-[13px] font-medium text-[#dc2626] hover:bg-[#fef2f2] max-[560px]:ml-0"
              onClick={onDelete}
              type="button"
            >
              <Trash2 aria-hidden="true" className="size-4" />
              {t.storyboard.characterPanel.delete}
            </button>
          </div>
          {character.is_locked && (
            <p className="mb-0 mt-2 text-xs text-[#6b7280]">
              {t.storyboard.characterPanel.locked}
            </p>
          )}
        </div>
      </div>

      {/* Ảnh mẫu: chọn ảnh từ project_asset_images để cập nhật approved_image_id */}
      {samples.length > 0 && (
        <div className="mt-4">
          <p className="m-0 mb-2 text-xs font-semibold text-[#374151]">{t.storyboard.characterPanel.samplesTitle}</p>
          <div className="flex flex-wrap gap-2.5" role="radiogroup">
            {samples.map((version) => {
              const chosen = character.approved_image_id === version.id
              const approvingThis = approvingImageId === version.id
              return (
                <button
                  aria-checked={chosen}
                  aria-label={t.storyboard.characterPanel.sampleLabel(version.version_number, false, chosen)}
                  className={cn(
                    'relative w-16 rounded-lg text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] disabled:cursor-progress',
                    chosen ? 'ring-2 ring-[#39b536] ring-offset-2' : 'opacity-80 hover:opacity-100',
                  )}
                  disabled={approvingImageId !== null}
                  key={version.id}
                  onClick={() => !chosen && onChooseReference(version.id)}
                  role="radio"
                  type="button"
                >
                  <CharacterSampleImage
                    className="aspect-[3/4] w-full rounded-lg"
                    imageUrl={version.image_url}
                    name={character.name}
                  />
                  {approvingThis && (
                    <span className="absolute inset-0 grid aspect-[3/4] w-full place-items-center rounded-lg bg-white/70">
                      <LoaderCircle aria-hidden="true" className="size-4 animate-spin text-[#39b536]" />
                    </span>
                  )}
                  <span className="mt-1 block text-center text-2xs text-[#6b7280]">
                    {t.storyboard.characterPanel.sampleTag(version.version_number, version.tier === 'premium' ? 'premium' : 'standard')}
                  </span>
                </button>
              )
            })}
          </div>
        </div>
      )}

      {/* Cú máy có nhân vật (tập đang chọn) */}
      {shots.length > 0 && (
        <div className="mt-4">
          <p className="m-0 mb-2 text-xs font-semibold text-[#374151]">{t.storyboard.characterPanel.appearsIn}</p>
          <div className="flex flex-wrap gap-1.5">
            {shots.map((shot) => {
              const inShot = shot.characters.some((name) => nameKey(name) === nameKey(character.name))
              return (
                <button
                  aria-pressed={inShot}
                  className={cn(
                    'inline-flex h-7 items-center gap-1 rounded-md border px-2 text-xs font-medium tabular-nums transition-colors',
                    inShot ? 'border-[#39b536] bg-[#ecf8eb] text-[#198c22]' : 'border-[#e5e7eb] bg-white text-[#6b7280] hover:border-[#d1d5db]',
                  )}
                  key={shot.id}
                  onClick={() => onToggleShot(shot.number)}
                  title={`${shot.size} · ${shot.description}`}
                  type="button"
                >
                  {inShot && <Check aria-hidden="true" className="size-3" strokeWidth={3} />}
                  {t.storyboard.shotShort(shot.number)}
                </button>
              )
            })}
          </div>
        </div>
      )}

      <p className="mb-0 mt-4 flex items-center gap-1.5 text-xs text-[#9ca3af]">
        <Clock aria-hidden="true" className="size-3.5" />
        {t.storyboard.characterPanel.keepNote}
      </p>
    </div>
  )
}
