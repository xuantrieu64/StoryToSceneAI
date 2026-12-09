import { useState, type ReactNode } from 'react'
import { Check, ChevronLeft, PencilLine, RefreshCw, Sparkles, Trash2 } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { projectPaths } from '@/features/Dashboard/lib/project-display'
import type { Script } from '@/features/script/lib/script-storage'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { isApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import {
  characterService,
  type ApiProjectAsset,
  type ImageQuotaSummary,
} from '@/services/characterService'
import {
  CHARACTER_DESCRIPTION_LIMIT,
  findByName,
  KIND_LABELS,
  loadCharacters,
  saveCharacters,
  type Character,
} from '../lib/character-storage'
import { generationTierLabel, loadSelectedTier, saveSelectedTier } from '../lib/generation-usage'
import type { GenerationTierId } from '../types/generation-tier'
import { CharacterAvatar } from './CharacterAvatar'
import { CharacterFormDialog } from './CharacterFormDialog'
import { TierToggle } from './TierToggle'

type CharacterDetailProps = {
  projectId: string
  character: Character
  rawAsset: ApiProjectAsset
  initialQuota: ImageQuotaSummary | null
  imageAiConfigured?: boolean
  /** Các tập của dự án (để chọn tập xuất hiện). */
  scripts: Script[]
  onProjectChange?: () => void
}

const SectionTitle = ({ children }: { children: ReactNode }) => (
  <h3 className="mb-2.5 mt-0 text-[11px] font-semibold uppercase tracking-[1px] text-[#9ca3af]">{children}</h3>
)

/** Trang quản lý một nhân vật: xem trước phiên bản (giữa) + thông tin & thiết lập (panel phải). */
export function CharacterDetail({
  projectId,
  character: initial,
  rawAsset: initialRaw,
  initialQuota,
  imageAiConfigured = true,
  scripts,
  onProjectChange,
}: CharacterDetailProps) {
  const navigate = useNavigate()
  const [character, setCharacter] = useState(initial)
  const [rawAsset, setRawAsset] = useState(initialRaw)
  const [quota, setQuota] = useState<ImageQuotaSummary | null>(initialQuota)
  const [viewingId, setViewingId] = useState<string>(initial.activeVersionId || initial.versions.at(-1)?.id || '')
  const [tier, setTier] = useState<GenerationTierId>(loadSelectedTier)
  const [generating, setGenerating] = useState(false)
  const [approving, setApproving] = useState(false)
  const [saving, setSaving] = useState(false)
  const [editingDescription, setEditingDescription] = useState<string | null>(null)
  const [form, setForm] = useState({ open: false, key: 0 })
  const [confirmDelete, setConfirmDelete] = useState(false)

  const approvedImageId = rawAsset.approved_image_id
  const approvedVersion = character.versions.find((v) => v.id === approvedImageId) ?? null
  const viewing = character.versions.find((v) => v.id === viewingId) ?? approvedVersion ?? character.versions.at(-1) ?? null
  const kindLabel = KIND_LABELS[character.kind].toLocaleLowerCase('vi')
  const validEpisodes = scripts.filter((script) => character.episodeIds.includes(script.id))
  const remainingForTier = quota ? quota[tier].remaining : 0

  function syncLocalCharacter(nextChar: Character) {
    setCharacter(nextChar)
    const list = loadCharacters(projectId)
    const exists = list.some((c) => c.id === nextChar.id)
    saveCharacters(
      projectId,
      exists ? list.map((c) => (c.id === nextChar.id ? nextChar : c)) : [...list, nextChar],
    )
  }

  async function createVersion() {
    if (generating || (quota && remainingForTier === 0)) return
    setGenerating(true)
    try {
      const res = await characterService.generateImage(projectId, character.id, { tier })
      setRawAsset(res.rawAsset)
      syncLocalCharacter(res.character)
      setQuota(res.quota)
      setViewingId(res.image.id)
      toast.success(`Đã tạo ảnh v${res.image.version_number} bằng Cloudflare AI`)
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không thể tạo ảnh nhân vật.')
    } finally {
      setGenerating(false)
    }
  }

  async function approveViewingImage() {
    if (!viewing || approving) return
    setApproving(true)
    try {
      const res = await characterService.approveImage(projectId, character.id, viewing.id)
      setRawAsset(res.rawAsset)
      syncLocalCharacter(res.character)
      toast.success(`Đã duyệt ảnh v${viewing.number} (“Dùng ảnh này”)`)
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không thể duyệt ảnh.')
    } finally {
      setApproving(false)
    }
  }

  async function toggleLockAppearance() {
    if (saving) return
    if (!character.lockAppearance && !approvedImageId) {
      toast.info('Vui lòng bấm “Dùng ảnh này” để duyệt ảnh trước khi khóa ngoại hình.')
      return
    }
    setSaving(true)
    try {
      const res = await characterService.update(projectId, character.id, {
        is_locked: !character.lockAppearance,
      })
      setRawAsset(res.rawAsset)
      syncLocalCharacter(res.character)
      toast.success(
        res.character.lockAppearance
          ? `Đã khóa ngoại hình xuyên cảnh (v${approvedVersion?.number ?? ''})`
          : 'Đã mở khóa ngoại hình',
      )
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không thể cập nhật trạng thái khóa.')
    } finally {
      setSaving(false)
    }
  }

  async function toggleEpisode(scriptId: string) {
    const selected = character.episodeIds.includes(scriptId)
    if (selected && validEpisodes.length === 1) {
      toast.info('Nhân vật cần xuất hiện trong ít nhất một tập')
      return
    }
    const nextEpisodeIds = selected
      ? character.episodeIds.filter((id) => id !== scriptId)
      : [...character.episodeIds, scriptId]

    try {
      const res = await characterService.update(projectId, character.id, {
        episode_ids: nextEpisodeIds,
      })
      setRawAsset(res.rawAsset)
      syncLocalCharacter(res.character)
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không thể cập nhật tập xuất hiện.')
    }
  }

  async function handleSaveDescription() {
    if (editingDescription === null || !editingDescription.trim() || saving) return
    setSaving(true)
    try {
      const res = await characterService.update(projectId, character.id, {
        description: editingDescription.trim(),
      })
      setRawAsset(res.rawAsset)
      syncLocalCharacter(res.character)
      setEditingDescription(null)
      toast.success('Đã lưu mô tả')
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không lưu được mô tả.')
    } finally {
      setSaving(false)
    }
  }

  async function handleDeleteCharacter() {
    try {
      await characterService.delete(projectId, character.id)
      const rest = loadCharacters(projectId).filter((item) => item.id !== character.id)
      saveCharacters(projectId, rest)
      onProjectChange?.()
      toast.success(`Đã xóa “${character.name}”`)
      navigate(projectPaths.characters(projectId))
    } catch (error) {
      toast.error(isApiError(error) ? error.message : 'Không xóa được nhân vật.')
    }
  }

  const nextVersionNumber = (character.versions.at(-1)?.number ?? 0) + 1
  const isViewingApproved = Boolean(viewing && viewing.id === approvedImageId)

  return (
    <div className="flex h-[calc(100vh-152px)] min-h-[600px] overflow-hidden rounded-xl border border-[#eceef1] bg-white max-[900px]:h-auto max-[900px]:flex-col">
      {/* Xem trước (giữa) */}
      <section aria-label="Xem trước" className="flex min-w-0 flex-1 flex-col bg-[#f8f9fa] max-[900px]:min-h-[420px]">
        <div className="flex items-center justify-between gap-3 px-5 pt-4">
          <Link
            className="inline-flex items-center gap-1 rounded-md py-1 pr-1 text-[13px] text-[#4b5563] hover:text-[#39b536] focus-visible:outline-2 focus-visible:outline-[#39b536]"
            to={projectPaths.characters(projectId)}
          >
            <ChevronLeft aria-hidden="true" className="size-4" />
            Danh sách nhân vật
          </Link>
          <span className="text-xs text-[#9ca3af]">
            {viewing ? `Đang xem v${viewing.number}` : 'Chưa có ảnh mẫu'}
          </span>
        </div>

        <div className="grid flex-1 place-items-center px-6 py-8">
          <div className="flex flex-col items-center">
            <div className="relative flex aspect-[3/4] w-[280px] max-w-full flex-col items-center justify-center overflow-hidden rounded-2xl border border-[#e5e7eb] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04)]">
              {generating ? (
                <div className="flex flex-col items-center gap-4 px-5 text-center">
                  <CharacterAvatar className="size-24 animate-pulse" kind={character.kind} />
                  <span className="inline-flex items-center gap-1.5 rounded-full border border-[#fde68a] bg-[#fffbeb] px-3 py-1 text-xs font-medium text-[#b45309]">
                    <span className="size-1.5 animate-pulse rounded-full bg-[#f59e0b]" />
                    Đang tạo ảnh v{nextVersionNumber} bằng Cloudflare AI…
                  </span>
                </div>
              ) : viewing?.image ? (
                <>
                  <img
                    alt={`${character.name} v${viewing.number}`}
                    className="h-full w-full object-cover"
                    src={viewing.image}
                  />
                  <span
                    className={cn(
                      'absolute bottom-3 left-1/2 -translate-x-1/2 inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium shadow-sm',
                      isViewingApproved
                        ? 'border-[#b9e3b6] bg-[#eaf7e9] text-[#198c22]'
                        : 'border-[#e5e7eb] bg-white/95 text-[#4b5563]',
                    )}
                  >
                    <span className={cn('size-1.5 rounded-full', isViewingApproved ? 'bg-[#39b536]' : 'bg-[#9ca3af]')} />
                    {isViewingApproved ? `Đang dùng v${viewing.number}` : `Xem trước v${viewing.number}`}
                  </span>
                </>
              ) : (
                <div className="flex flex-col items-center gap-4 px-5 text-center">
                  <CharacterAvatar className="size-24" kind={character.kind} />
                  <p className="m-0 text-xs leading-5 text-[#6b7280]">
                    Chưa có ảnh mẫu. Hãy bấm tạo ảnh v1 bằng Cloudflare AI ở bảng bên phải.
                  </p>
                </div>
              )}
            </div>

            <p className="mb-0 mt-4 text-sm font-semibold text-[#111827]">{character.name}</p>
            {viewing && !isViewingApproved && !generating && (
              <button
                className="mt-2.5 inline-flex h-9 items-center gap-1.5 rounded-lg bg-[#39b536] px-4 text-xs font-semibold text-white shadow-sm hover:bg-[#32a92f] disabled:opacity-50"
                disabled={approving}
                onClick={() => void approveViewingImage()}
                type="button"
              >
                <Check aria-hidden="true" className="size-3.5" />
                {approving ? 'Đang duyệt…' : 'Dùng ảnh này'}
              </button>
            )}
          </div>
        </div>
      </section>

      {/* Thông tin & thiết lập (phải) */}
      <aside aria-label={`Thiết lập ${kindLabel}`} className="flex w-[380px] shrink-0 flex-col overflow-y-auto border-l border-[#eceef1] max-[1100px]:w-[340px] max-[900px]:w-full max-[900px]:border-l-0 max-[900px]:border-t">
        <div className="flex flex-col gap-6 p-5">
          {/* Tên */}
          <div className="flex items-start justify-between gap-3">
            <div className="min-w-0">
              <p className="m-0 text-[11px] font-semibold uppercase tracking-[1px] text-[#39b536]">{KIND_LABELS[character.kind]}</p>
              <h2 className="m-0 mt-0.5 break-words text-lg font-bold leading-7 text-[#111827]">{character.name}</h2>
            </div>
            <button
              className="inline-flex h-8 shrink-0 items-center gap-1 rounded-lg border border-[#e5e7eb] px-2.5 text-xs font-medium text-[#374151] hover:bg-gray-50"
              onClick={() => setForm((state) => ({ open: true, key: state.key + 1 }))}
              type="button"
            >
              <PencilLine aria-hidden="true" className="size-3.5" />
              Sửa
            </button>
          </div>

          {/* Phiên bản */}
          <section>
            <SectionTitle>Phiên bản ảnh</SectionTitle>
            {character.versions.length === 0 ? (
              <p className="m-0 text-[13px] text-[#6b7280]">Chưa có phiên bản ảnh nào. Tạo ảnh v1 ở bên dưới.</p>
            ) : (
              <>
                <div aria-label="Phiên bản" className="grid grid-cols-2 gap-2.5" role="listbox">
                  {character.versions.map((version) => {
                    const isViewing = viewing?.id === version.id
                    const isApprovedVersion = version.id === approvedImageId
                    return (
                      <button
                        aria-selected={isViewing}
                        className={cn(
                          'rounded-xl border px-3 py-2.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]',
                          isViewing ? 'border-[#39b536] bg-[#f3faf2] ring-1 ring-[#39b536]' : 'border-[#e5e7eb] bg-white hover:border-[#b9e3b6]',
                        )}
                        key={version.id}
                        onClick={() => setViewingId(version.id)}
                        role="option"
                        type="button"
                      >
                        <span className="block text-[13px] font-bold text-[#111827]">v{version.number}</span>
                        <span className={cn('block text-xs', isApprovedVersion ? 'font-medium text-[#2f9a2d]' : 'text-[#9ca3af]')}>
                          {isApprovedVersion ? 'đang dùng' : 'sẵn sàng'}
                          {version.tier === 'premium' && ' · cao cấp'}
                        </span>
                      </button>
                    )
                  })}
                </div>
                <p className="mb-0 mt-3 text-[13px] text-[#374151]">
                  {viewing ? `Đang xem v${viewing.number}` : ''}
                  {approvedVersion ? ` · đang dùng v${approvedVersion.number}` : ' · chưa duyệt ảnh'}
                </p>
                {viewing && !isViewingApproved && (
                  <button
                    className="mt-2 inline-flex h-8 items-center rounded-lg border border-[#39b536] bg-white px-3 text-xs font-semibold text-[#39b536] hover:bg-[#f3faf2] disabled:opacity-50"
                    disabled={approving}
                    onClick={() => void approveViewingImage()}
                    type="button"
                  >
                    {approving ? 'Đang duyệt…' : `Dùng ảnh này (v${viewing.number})`}
                  </button>
                )}
              </>
            )}
          </section>

          {/* Mô tả */}
          <section>
            <SectionTitle>Mô tả</SectionTitle>
            {editingDescription === null ? (
              <>
                <p className="m-0 whitespace-pre-wrap text-[13px] leading-[22px] text-[#1f2937]">{character.description}</p>
                <button
                  className="mt-1.5 inline-flex items-center gap-1 text-xs font-medium text-[#39b536] hover:underline"
                  onClick={() => setEditingDescription(character.description)}
                  type="button"
                >
                  <PencilLine aria-hidden="true" className="size-3.5" />
                  Sửa mô tả
                </button>
              </>
            ) : (
              <div className="flex flex-col gap-2">
                <textarea
                  aria-label="Mô tả"
                  autoFocus
                  className="h-28 w-full resize-y rounded-lg border border-[#e2e8f0] bg-white px-3 py-2 text-[13px] leading-[22px] text-[#1f2937] outline-none focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15"
                  maxLength={CHARACTER_DESCRIPTION_LIMIT}
                  onChange={(event) => setEditingDescription(event.target.value)}
                  value={editingDescription}
                />
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs tabular-nums text-[#9ca3af]">
                    {editingDescription.length}/{CHARACTER_DESCRIPTION_LIMIT} ký tự
                  </span>
                  <div className="flex gap-2">
                    <button className="h-8 rounded-lg bg-[#f3f4f6] px-3 text-xs font-medium text-[#374151] hover:bg-[#e5e7eb]" onClick={() => setEditingDescription(null)} type="button">
                      Hủy
                    </button>
                    <button
                      className="h-8 rounded-lg bg-[#39b536] px-3 text-xs font-semibold text-white hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:opacity-50"
                      disabled={!editingDescription.trim() || saving}
                      onClick={() => void handleSaveDescription()}
                      type="button"
                    >
                      Lưu
                    </button>
                  </div>
                </div>
              </div>
            )}
          </section>

          {/* Xuất hiện trong */}
          <section>
            <SectionTitle>Xuất hiện trong</SectionTitle>
            {scripts.length === 0 ? (
              <p className="m-0 text-[13px] text-[#9ca3af]">Dự án chưa có tập kịch bản.</p>
            ) : (
              <div className="flex flex-wrap gap-2">
                {scripts.map((script) => {
                  const selected = character.episodeIds.includes(script.id)
                  return (
                    <button
                      aria-pressed={selected}
                      className={cn(
                        'h-8 rounded-lg border px-3 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#39b536]',
                        selected ? 'border-[#b9e3b6] bg-[#eaf7e9] text-[#2f9a2d]' : 'border-[#e5e7eb] bg-white text-[#6b7280] hover:border-[#b9e3b6]',
                      )}
                      key={script.id}
                      onClick={() => void toggleEpisode(script.id)}
                      title={script.title}
                      type="button"
                    >
                      Tập {script.episode}
                    </button>
                  )
                })}
              </div>
            )}
          </section>

          {/* Khóa ngoại hình */}
          <section className={cn('flex items-start gap-3 rounded-xl border p-4', character.lockAppearance ? 'border-[#d7efd5] bg-[#f3faf2]' : 'border-[#e5e7eb] bg-[#f9fafb]')}>
            <button
              aria-checked={character.lockAppearance}
              aria-label="Khóa ngoại hình xuyên cảnh"
              className={cn(
                'relative mt-0.5 h-5 w-9 shrink-0 rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:opacity-50',
                character.lockAppearance ? 'bg-[#39b536]' : 'bg-[#d1d5db]',
              )}
              disabled={!approvedImageId || saving}
              onClick={() => void toggleLockAppearance()}
              role="switch"
              title={!approvedImageId ? 'Bấm “Dùng ảnh này” để duyệt ảnh trước khi khóa' : undefined}
              type="button"
            >
              <span className={cn('absolute top-0.5 size-4 rounded-full bg-white shadow transition-[left]', character.lockAppearance ? 'left-[18px]' : 'left-0.5')} />
            </button>
            <div>
              <p className="m-0 text-[13px] font-semibold text-[#111827]">Khóa ngoại hình xuyên cảnh</p>
              <p className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">
                {character.lockAppearance && approvedVersion
                  ? `Đã khóa v${approvedVersion.number} – hình cú máy mới gửi kèm đúng bản này.`
                  : 'Duyệt ảnh rồi bật khóa để giữ đồng nhất khuôn mặt qua các cảnh.'}
              </p>
            </div>
          </section>

          {/* Tạo ảnh mới bằng Gemini */}
          <section className="flex flex-col gap-2.5">
            <TierToggle
              full
              onChange={(next) => {
                setTier(next)
                saveSelectedTier(next)
              }}
              quota={quota}
              tier={tier}
            />
            <button
              className="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl border border-[#e5e7eb] bg-[#f3f4f6] text-[13px] font-semibold text-[#111827] transition-colors hover:border-[#b9e3b6] hover:bg-[#eaf7e9] disabled:cursor-not-allowed disabled:opacity-60 disabled:hover:border-[#e5e7eb] disabled:hover:bg-[#f3f4f6]"
              disabled={generating || (quota !== null && remainingForTier === 0)}
              onClick={() => void createVersion()}
              title={
                generating
                  ? 'Đang tạo ảnh bằng Cloudflare AI…'
                  : quota !== null && remainingForTier === 0
                    ? 'Đã hết lượt tạo ảnh hôm nay'
                    : undefined
              }
              type="button"
            >
              {character.versions.length === 0 ? (
                <Sparkles aria-hidden="true" className="size-4 text-[#39b536]" />
              ) : (
                <RefreshCw aria-hidden="true" className={cn('size-4 text-[#39b536]', generating && 'animate-spin')} />
              )}
              {generating
                ? `Đang tạo v${nextVersionNumber}…`
                : character.versions.length === 0
                  ? `Tạo ảnh v1 · 1 lượt ${generationTierLabel(tier).toLocaleLowerCase('vi')}`
                  : `Tạo ảnh v${nextVersionNumber} · 1 lượt ${generationTierLabel(tier).toLocaleLowerCase('vi')}`}
            </button>
            {!imageAiConfigured && (
              <p className="m-0 text-[11px] text-amber-600">
                Lưu ý: Backend chưa cấu hình <code>CLOUDFLARE_ACCOUNT_ID</code> hoặc <code>CLOUDFLARE_API_TOKEN</code> trong file <code>.env</code>.
              </p>
            )}
          </section>

          <button
            className="inline-flex items-center gap-1.5 self-start text-xs font-medium text-[#dc2626] hover:underline"
            onClick={() => setConfirmDelete(true)}
            type="button"
          >
            <Trash2 aria-hidden="true" className="size-3.5" />
            Xóa {kindLabel}
          </button>
        </div>
      </aside>

      <CharacterFormDialog
        initial={{ kind: character.kind, name: character.name, description: character.description }}
        key={form.key}
        mode="edit"
        onClose={() => setForm((state) => ({ ...state, open: false }))}
        onSubmit={async (values) => {
          try {
            const res = await characterService.update(projectId, character.id, {
              name: values.name,
              description: values.description,
            })
            setRawAsset(res.rawAsset)
            syncLocalCharacter(res.character)
            setForm((state) => ({ ...state, open: false }))
            toast.success('Đã lưu thay đổi')
            return true
          } catch (error) {
            toast.error(isApiError(error) ? error.message : 'Không lưu được thay đổi.')
            return false
          }
        }}
        open={form.open}
        validateName={(kind, name) => {
          const taken = findByName(loadCharacters(projectId), kind, name, character.id)
          return taken ? `Đã có “${taken.name}” trong dự án. Tên dùng để nhận diện nên không được trùng.` : null
        }}
      />

      <ConfirmDeleteDialog
        confirmLabel={`Xóa ${kindLabel}`}
        description={`“${character.name}” và ${character.versions.length} phiên bản ảnh sẽ bị xóa khỏi dự án. Không thể hoàn tác.`}
        onCancel={() => setConfirmDelete(false)}
        onConfirm={() => void handleDeleteCharacter()}
        open={confirmDelete}
        title={`Xóa ${kindLabel}?`}
      />
    </div>
  )
}
