import { Switch } from '@base-ui/react/switch'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import {
  BookOpenText,
  ImagePlus,
  LoaderCircle,
  Palette,
  Save,
  Sparkles,
  Trash2,
  Upload,
} from 'lucide-react'
import { useEffect, useId, useMemo, useRef, useState, type ChangeEvent, type DragEvent, type FormEvent } from 'react'
import { toast } from 'sonner'
import {
  adminStyleKeys,
  createAdminStyle,
  updateAdminStyle,
  type AdminStyle,
  type StyleFormPayload,
  type StyleKind,
} from '@/features/admin/api/styles-api'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from '@/features/admin/components/plans/AdminDialog'
import { useT } from '@/i18n'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { cn } from '@/lib/utils'

const MAX_IMAGE_BYTES = 5 * 1024 * 1024

type StyleFormDialogProps = {
  open: boolean
  kind: StyleKind
  style: AdminStyle | null
  defaultSortOrder: number
  isLastActive: boolean
  onClose: () => void
}

export function StyleFormDialog({
  open,
  kind,
  style,
  defaultSortOrder,
  isLastActive,
  onClose,
}: StyleFormDialogProps) {
  const s = useT().admin.styles
  const f = s.form
  const editing = style !== null
  const Icon = kind === 'visual' ? Palette : BookOpenText

  const title =
    kind === 'visual'
      ? editing
        ? f.editVisualTitle(style.name)
        : f.createVisualTitle
      : editing
        ? f.editStoryTitle(style.name)
        : f.createStoryTitle

  return (
    <AdminDialog
      open={open}
      size="xl"
      icon={<Icon aria-hidden="true" className="size-5" />}
      title={title}
      description={kind === 'visual' ? f.subtitleVisual : f.subtitleStory}
      onClose={onClose}
    >
      {open && (
        <StyleFormBody
          key={`${kind}-${style?.id ?? 'new'}`}
          kind={kind}
          style={style}
          defaultSortOrder={defaultSortOrder}
          isLastActive={isLastActive}
          onClose={onClose}
        />
      )}
    </AdminDialog>
  )
}

function StyleFormBody({
  kind,
  style,
  defaultSortOrder,
  isLastActive,
  onClose,
}: {
  kind: StyleKind
  style: AdminStyle | null
  defaultSortOrder: number
  isLastActive: boolean
  onClose: () => void
}) {
  const t = useT()
  const f = t.admin.styles.form
  const id = useId()
  const queryClient = useQueryClient()
  const fileInputRef = useRef<HTMLInputElement | null>(null)

  const [name, setName] = useState(style?.name ?? '')
  const [description, setDescription] = useState(style?.description ?? '')
  const [prompt, setPrompt] = useState(style?.prompt ?? '')
  const [sortOrder, setSortOrder] = useState<number>(style?.sort_order ?? defaultSortOrder)
  const [isActive, setIsActive] = useState<boolean>(style?.is_active ?? true)

  const [imageFile, setImageFile] = useState<File | null>(null)
  const [removeImage, setRemoveImage] = useState(false)
  const [isDragging, setIsDragging] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})

  const objectPreviewUrl = useMemo(() => (imageFile ? URL.createObjectURL(imageFile) : null), [imageFile])

  useEffect(() => {
    return () => {
      if (objectPreviewUrl) URL.revokeObjectURL(objectPreviewUrl)
    }
  }, [objectPreviewUrl])

  const activePreviewUrl = objectPreviewUrl ?? (!removeImage ? style?.image_url ?? null : null)
  const lockActiveOff = Boolean(style?.is_active && isLastActive)
  const isVisual = kind === 'visual'
  const chips = isVisual ? f.visualChips : f.storyChips

  const saveMutation = useMutation({
    mutationFn: (payload: StyleFormPayload) =>
      style ? updateAdminStyle(kind, style.id, payload) : createAdminStyle(kind, payload),
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: adminStyleKeys.all })
      toast.success(style ? f.updated(saved.name) : f.created(saved.name))
      onClose()
    },
    onError: (err) => {
      const serverErrors = apiFieldErrors(err)
      if (Object.keys(serverErrors).length > 0) {
        setFieldErrors(serverErrors)
      }
      toast.error(apiErrorMessage(err, f.saveFailed))
    },
  })

  function acceptImageFile(file: File | undefined) {
    if (!file) return
    if (!file.type.startsWith('image/')) {
      toast.error(f.invalidImageType)
      return
    }
    if (file.size > MAX_IMAGE_BYTES) {
      toast.error(f.imageTooLarge)
      return
    }
    setImageFile(file)
    setRemoveImage(false)
  }

  function handleFileChange(event: ChangeEvent<HTMLInputElement>) {
    acceptImageFile(event.target.files?.[0])
    event.target.value = ''
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setIsDragging(false)
    acceptImageFile(event.dataTransfer.files?.[0])
  }

  function handleClearImage() {
    setImageFile(null)
    setRemoveImage(true)
    if (fileInputRef.current) {
      fileInputRef.current.value = ''
    }
  }

  function handleAppendChip(snippet: string) {
    setPrompt((prev) => {
      const trimmed = prev.trim()
      if (!trimmed) return snippet
      if (trimmed.toLowerCase().includes(snippet.toLowerCase())) return prev
      const separator = isVisual && !trimmed.endsWith(',') && !trimmed.endsWith('.') ? ', ' : '\n'
      return `${trimmed}${separator}${snippet}`
    })
  }

  function handleSubmit(event: FormEvent) {
    event.preventDefault()
    const nextErrors: Record<string, string> = {}

    if (!name.trim()) nextErrors.name = f.nameRequired
    if (!prompt.trim()) nextErrors.prompt = f.promptRequired

    setFieldErrors(nextErrors)
    if (Object.keys(nextErrors).length > 0) return

    saveMutation.mutate({
      name: name.trim(),
      description: description.trim(),
      prompt: prompt.trim(),
      sort_order: Number.isFinite(sortOrder) ? Math.max(0, Math.trunc(sortOrder)) : 1,
      is_active: lockActiveOff ? true : isActive,
      image: imageFile,
      remove_image: removeImage && !imageFile,
    })
  }

  return (
    <form noValidate onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
      <AdminDialogBody>
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
          {/* Cột trái: Ảnh bìa + Xem trước thẻ hiển thị cho User + Thứ tự & Trạng thái */}
          <div className="flex flex-col gap-4 lg:col-span-5">
            <div>
              <label className="mb-1.5 block text-xs font-bold text-slate-700">{f.imageLabel}</label>
              <div
                onDragOver={(e) => {
                  e.preventDefault()
                  setIsDragging(true)
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={handleDrop}
                className={cn(
                  'group relative overflow-hidden rounded-xl border-2 border-dashed transition-colors',
                  isDragging
                    ? 'border-admin-primary bg-admin-primary-light/40'
                    : 'border-admin-border bg-admin-bg hover:border-admin-primary/60',
                )}
              >
                {activePreviewUrl ? (
                  <div className="relative">
                    <img
                      src={activePreviewUrl}
                      alt={name || f.previewEmptyName}
                      className="aspect-[16/10] w-full object-cover"
                    />
                    <div className="absolute inset-x-0 bottom-0 flex items-center justify-end gap-2 bg-linear-to-t from-slate-950/75 to-transparent p-2.5">
                      <button
                        type="button"
                        onClick={() => fileInputRef.current?.click()}
                        className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-white/90 px-2.5 text-xs font-semibold text-slate-800 shadow hover:bg-white"
                      >
                        <Upload aria-hidden="true" className="size-3.5" />
                        {f.changeImage}
                      </button>
                      <button
                        type="button"
                        onClick={handleClearImage}
                        className="inline-flex h-8 items-center gap-1 rounded-lg bg-red-600/90 px-2.5 text-xs font-semibold text-white shadow hover:bg-red-600"
                      >
                        <Trash2 aria-hidden="true" className="size-3.5" />
                        {f.removeImage}
                      </button>
                    </div>
                  </div>
                ) : (
                  <button
                    type="button"
                    onClick={() => fileInputRef.current?.click()}
                    className="flex aspect-[16/10] w-full flex-col items-center justify-center gap-2 px-4 text-center"
                  >
                    <span className="grid size-11 place-items-center rounded-xl bg-white text-admin-primary-strong shadow-sm ring-1 ring-admin-border">
                      <ImagePlus aria-hidden="true" className="size-5" />
                    </span>
                    <span className="text-xs font-medium text-slate-600">{f.imageDropHint}</span>
                  </button>
                )}

                <input
                  ref={fileInputRef}
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  className="sr-only"
                  onChange={handleFileChange}
                />
              </div>
            </div>

            {/* Live Preview Card */}
            <div className="rounded-xl bg-slate-900 p-3.5 text-white ring-1 ring-slate-800">
              <div className="mb-2 flex items-center justify-between gap-2">
                <span className="text-[11px] font-semibold tracking-wider text-emerald-300 uppercase">
                  {f.livePreviewTitle}
                </span>
                <span className="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold text-slate-200">
                  #{sortOrder}
                </span>
              </div>
              <div className="overflow-hidden rounded-xl border border-white/10 bg-slate-950/90">
                <div className="relative h-24 w-full overflow-hidden bg-linear-to-br from-slate-800 via-slate-900 to-emerald-950">
                  {activePreviewUrl ? (
                    <img src={activePreviewUrl} alt="" className="h-full w-full object-cover opacity-90" />
                  ) : (
                    <div className="flex h-full items-center justify-center text-slate-500">
                      {isVisual ? <Palette className="size-6" /> : <BookOpenText className="size-6" />}
                    </div>
                  )}
                  <div className="absolute inset-0 bg-linear-to-t from-slate-950 via-transparent to-transparent" />
                </div>
                <div className="p-2.5">
                  <p className="m-0 truncate text-sm font-bold text-white">
                    {name.trim() || f.previewEmptyName}
                  </p>
                  <p className="m-0 mt-0.5 line-clamp-2 text-xs leading-4 text-slate-300">
                    {description.trim() || f.previewEmptyDesc}
                  </p>
                </div>
              </div>
              <p className="m-0 mt-2 text-[11px] text-slate-400">{f.livePreviewHint}</p>
            </div>

            {/* Thứ tự & Trạng thái */}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1">
              <div>
                <label htmlFor={`${id}-sort`} className="mb-1.5 block text-xs font-bold text-slate-700">
                  {f.sortOrderLabel}
                </label>
                <input
                  id={`${id}-sort`}
                  type="number"
                  min={0}
                  max={999999}
                  value={sortOrder}
                  onChange={(e) => setSortOrder(Number(e.target.value) || 0)}
                  className={inputClass}
                />
              </div>

              <label
                htmlFor={`${id}-active`}
                className={cn(
                  'flex items-center justify-between gap-3 rounded-xl bg-admin-bg px-3.5 py-3 ring-1 ring-admin-border',
                  lockActiveOff ? 'cursor-not-allowed opacity-80' : 'cursor-pointer',
                )}
              >
                <span className="min-w-0">
                  <span className="block text-xs font-bold text-slate-800">{f.activeLabel}</span>
                  <span className="mt-0.5 block text-[11px] leading-4 text-admin-muted">
                    {lockActiveOff ? f.lastActiveHint : isActive ? f.activeOn : f.activeOff}
                  </span>
                </span>
                <Switch.Root
                  id={`${id}-active`}
                  disabled={lockActiveOff}
                  checked={lockActiveOff ? true : isActive}
                  onCheckedChange={(checked) => setIsActive(checked)}
                  className="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full bg-slate-300 p-0.5 transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none disabled:cursor-not-allowed data-[checked]:bg-admin-primary"
                >
                  <Switch.Thumb className="size-5 rounded-full bg-admin-card shadow transition-transform data-[checked]:translate-x-5" />
                </Switch.Root>
              </label>
            </div>
          </div>

          {/* Cột phải: Tên, Mô tả, và Prompt Editor */}
          <div className="flex flex-col gap-4 lg:col-span-7">
            <div>
              <label htmlFor={`${id}-name`} className="mb-1.5 block text-xs font-bold text-slate-700">
                {f.nameLabel}
              </label>
              <input
                id={`${id}-name`}
                type="text"
                maxLength={100}
                value={name}
                onChange={(e) => {
                  setName(e.target.value)
                  if (fieldErrors.name) setFieldErrors((prev) => ({ ...prev, name: '' }))
                }}
                placeholder={isVisual ? f.namePlaceholderVisual : f.namePlaceholderStory}
                aria-invalid={Boolean(fieldErrors.name)}
                className={inputClass}
              />
              {fieldErrors.name && (
                <p role="alert" className="m-0 mt-1 text-xs text-admin-danger">
                  {fieldErrors.name}
                </p>
              )}
            </div>

            <div>
              <label htmlFor={`${id}-desc`} className="mb-1.5 block text-xs font-bold text-slate-700">
                {f.descLabel}
              </label>
              <textarea
                id={`${id}-desc`}
                rows={3}
                maxLength={2000}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                placeholder={f.descPlaceholder}
                className={cn(inputClass, 'h-auto py-2.5 leading-5')}
              />
            </div>

            <div className="flex flex-1 flex-col">
              <div className="mb-1.5 flex items-center justify-between gap-2">
                <label htmlFor={`${id}-prompt`} className="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                  <Sparkles aria-hidden="true" className="size-3.5 text-admin-primary-strong" />
                  {isVisual ? f.promptLabelVisual : f.promptLabelStory}
                </label>
                <span className="font-mono text-[11px] text-admin-muted tabular-nums">{prompt.length} chars</span>
              </div>

              <textarea
                id={`${id}-prompt`}
                rows={8}
                maxLength={10000}
                value={prompt}
                onChange={(e) => {
                  setPrompt(e.target.value)
                  if (fieldErrors.prompt || fieldErrors.style_prompt || fieldErrors.narration_prompt) {
                    setFieldErrors((prev) => ({ ...prev, prompt: '', style_prompt: '', narration_prompt: '' }))
                  }
                }}
                placeholder={isVisual ? f.promptPlaceholderVisual : f.promptPlaceholderStory}
                aria-invalid={Boolean(fieldErrors.prompt || fieldErrors.style_prompt || fieldErrors.narration_prompt)}
                className={cn(
                  inputClass,
                  'min-h-[190px] flex-1 py-3 font-mono text-xs leading-6 bg-slate-50/70',
                )}
              />
              {(fieldErrors.prompt || fieldErrors.style_prompt || fieldErrors.narration_prompt) && (
                <p role="alert" className="m-0 mt-1 text-xs text-admin-danger">
                  {fieldErrors.prompt || fieldErrors.style_prompt || fieldErrors.narration_prompt}
                </p>
              )}

              {/* Prompt Quick Chips */}
              <div className="mt-2.5 rounded-xl bg-admin-bg p-3 ring-1 ring-admin-border">
                <p className="m-0 mb-2 text-[11px] font-semibold text-admin-muted">{f.promptChipsTitle}</p>
                <div className="flex flex-wrap gap-1.5">
                  {chips.map((chip) => (
                    <button
                      key={chip.label}
                      type="button"
                      onClick={() => handleAppendChip(chip.snippet)}
                      className="rounded-lg bg-white px-2.5 py-1 text-xs font-medium text-slate-700 ring-1 ring-admin-border transition-colors hover:bg-admin-primary-light hover:text-admin-primary-strong hover:ring-admin-primary-border"
                    >
                      {chip.label}
                    </button>
                  ))}
                </div>
              </div>
            </div>
          </div>
        </div>
      </AdminDialogBody>

      <AdminDialogFooter>
        <button type="button" onClick={onClose} disabled={saveMutation.isPending} className={dialogSecondaryButton}>
          {t.common.cancel}
        </button>
        <button type="submit" disabled={saveMutation.isPending} className={dialogPrimaryButton}>
          {saveMutation.isPending ? (
            <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
          ) : (
            <Save aria-hidden="true" className="size-4" />
          )}
          {saveMutation.isPending ? f.saving : f.save}
        </button>
      </AdminDialogFooter>
    </form>
  )
}

const inputClass =
  'h-10 w-full min-w-0 rounded-lg border border-admin-border bg-admin-card px-3 text-sm text-admin-fg outline-none placeholder:text-slate-400 focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 aria-[invalid=true]:border-red-400 aria-[invalid=true]:focus:ring-red-500/15'
