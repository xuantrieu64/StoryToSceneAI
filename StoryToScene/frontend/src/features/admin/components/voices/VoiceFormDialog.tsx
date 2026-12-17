import { useRef, useState, type ChangeEvent, type FormEvent } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Check, Copy, FolderOpen, Globe, LoaderCircle, Mic, Play, Save, X } from 'lucide-react'
import { toast } from 'sonner'
import {
  createAdminVoice,
  updateAdminVoice,
  uploadVoicePreview,
  voiceKeys,
  type AdminVoice,
  type VoiceGender,
  type VoiceProvider,
} from '@/features/admin/api/voices-api'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { VoiceGenderBadge } from './VoiceBadges'
import { VoiceWaveformPlayer } from './VoiceWaveformPlayer'

type VoiceFormDialogProps = {
  open: boolean
  voice: AdminVoice | null
  defaultSortOrder?: number
  onClose: () => void
}

const inputCls =
  'mt-1.5 h-10 w-full rounded-xl border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none transition focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15'

export function VoiceFormDialog({ open, voice, defaultSortOrder = 1, onClose }: VoiceFormDialogProps) {
  const f = useT().admin.voices.form
  const t = useT()
  const isEdit = voice !== null

  return (
    <Dialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/35 backdrop-blur-[1.5px]" />
        <Dialog.Popup className="fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100dvh-24px)] w-[min(calc(100vw-24px),920px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-admin-card font-sans shadow-2xl ring-1 ring-slate-200/80 outline-none max-[560px]:h-dvh max-[560px]:max-h-dvh max-[560px]:w-full max-[560px]:rounded-none">
          <header className="flex shrink-0 items-start gap-3 border-b border-slate-100 px-6 py-4 max-[560px]:px-4">
            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-admin-primary-light text-admin-primary-strong">
              <Mic aria-hidden="true" className="size-5" />
            </span>
            <div className="min-w-0 flex-1">
              <Dialog.Title className="m-0 text-lg leading-6 font-bold tracking-tight text-admin-fg">
                {isEdit && voice ? f.editTitle(voice.label) : f.createTitle}
              </Dialog.Title>
              <Dialog.Description className="m-0 mt-0.5 text-[13px] leading-5 text-admin-muted">
                {isEdit ? f.editDesc : f.createDesc}
              </Dialog.Description>
            </div>
            <Dialog.Close
              aria-label={t.common.close}
              className="grid size-8 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            >
              <X aria-hidden="true" className="size-5" />
            </Dialog.Close>
          </header>

          {open && (
            <VoiceFormBody
              key={voice ? `edit-${voice.id}` : `create-${defaultSortOrder}`}
              voice={voice}
              defaultSortOrder={defaultSortOrder}
              onClose={onClose}
            />
          )}
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

function VoiceFormBody({
  voice,
  defaultSortOrder,
  onClose,
}: {
  voice: AdminVoice | null
  defaultSortOrder: number
  onClose: () => void
}) {
  const v = useT().admin.voices
  const f = v.form
  const t = useT()
  const queryClient = useQueryClient()
  const fileInputRef = useRef<HTMLInputElement | null>(null)
  const isEdit = voice !== null

  const [providerVoiceId, setProviderVoiceId] = useState(voice?.provider_voice_id ?? '')
  const [provider, setProvider] = useState<VoiceProvider>(voice?.provider ?? 'resona')
  const [label, setLabel] = useState(voice?.label ?? '')
  const [description, setDescription] = useState(voice?.description ?? '')
  const [gender, setGender] = useState<VoiceGender>(voice?.gender ?? 'female')
  const [language, setLanguage] = useState(voice?.language ?? 'vi')
  const [previewUrl, setPreviewUrl] = useState(voice?.preview_url ?? '')
  const [sortOrder, setSortOrder] = useState(String(voice?.sort_order ?? defaultSortOrder))
  const [isActive, setIsActive] = useState(voice?.is_active ?? true)
  const [copiedId, setCopiedId] = useState(false)
  const [errors, setErrors] = useState<Record<string, string>>({})

  const uploadMutation = useMutation({
    mutationFn: (file: File) => uploadVoicePreview(file),
    onSuccess: (res) => {
      setPreviewUrl(res.url)
      toast.success(f.uploadedFile)
    },
    onError: (err) => toast.error(apiErrorMessage(err, f.uploadFailed)),
  })

  const saveMutation = useMutation({
    mutationFn: async () => {
      const payload = {
        provider_voice_id: providerVoiceId.trim(),
        provider,
        label: label.trim(),
        description: description.trim() || null,
        gender,
        language: language.trim() || 'vi',
        preview_url: previewUrl.trim() || null,
        sort_order: Math.max(0, Number(sortOrder) || 0),
        is_active: isActive,
      }

      return isEdit && voice ? updateAdminVoice(voice.id, payload) : createAdminVoice(payload)
    },
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: voiceKeys.all })
      toast.success(isEdit ? f.updated(saved.label) : f.created(saved.label))
      onClose()
    },
    onError: (err) => {
      const fieldErrs = apiFieldErrors(err)
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs)
      else toast.error(apiErrorMessage(err, f.saveFailed))
    },
  })

  const handleCopyId = async () => {
    if (!providerVoiceId.trim()) return
    await navigator.clipboard.writeText(providerVoiceId.trim()).catch(() => undefined)
    setCopiedId(true)
    toast.success(v.table.copiedVoiceId)
    window.setTimeout(() => setCopiedId(false), 1500)
  }

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    uploadMutation.mutate(file)
  }

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault()
    setErrors({})
    saveMutation.mutate()
  }

  const genderOptions: { value: VoiceGender; label: string; activeCls: string }[] = [
    { value: 'female', label: v.genders.female, activeCls: 'bg-pink-100 text-pink-800 ring-pink-300' },
    { value: 'male', label: v.genders.male, activeCls: 'bg-sky-100 text-sky-800 ring-sky-300' },
    { value: 'neutral', label: v.genders.neutral, activeCls: 'bg-amber-100 text-amber-800 ring-amber-300' },
  ]

  return (
    <form onSubmit={handleSubmit} className="min-h-0 flex-1 overflow-y-auto px-6 py-5 max-[560px]:px-4">
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-[1.2fr_0.95fr]">
        {/* Left: Form fields */}
        <div className="space-y-4">
          {/* Mã giọng * */}
          <div>
            <label htmlFor="voice-provider-id" className="block text-xs font-semibold text-slate-700">
              {f.voiceIdLabel} <span className="text-rose-500">*</span>
            </label>
            <div className="mt-1.5 flex gap-2">
              <input
                id="voice-provider-id"
                type="text"
                required
                maxLength={100}
                value={providerVoiceId}
                onChange={(e) => setProviderVoiceId(e.target.value)}
                placeholder={f.voiceIdPlaceholder}
                className="h-10 min-w-0 flex-1 rounded-xl border border-admin-border bg-white px-3 font-mono text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
              />
              <button
                type="button"
                onClick={handleCopyId}
                title={v.table.copyVoiceId}
                aria-label={v.table.copyVoiceId}
                className="grid size-10 shrink-0 place-items-center rounded-xl border border-admin-border bg-slate-50 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
              >
                {copiedId ? <Check aria-hidden="true" className="size-4 text-emerald-600" /> : <Copy aria-hidden="true" className="size-4" />}
              </button>
            </div>
            <p className="mt-1 text-2xs text-admin-muted">{f.voiceIdHint}</p>
            {errors.provider_voice_id && <p className="mt-1 text-xs text-rose-600">{errors.provider_voice_id}</p>}
          </div>

          {/* Tên hiển thị * & Mô tả ngắn */}
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="voice-label" className="block text-xs font-semibold text-slate-700">
                {f.labelField} <span className="text-rose-500">*</span>
              </label>
              <input
                id="voice-label"
                type="text"
                required
                minLength={2}
                maxLength={100}
                value={label}
                onChange={(e) => setLabel(e.target.value)}
                placeholder={f.labelPlaceholder}
                className={inputCls}
              />
              {errors.label && <p className="mt-1 text-xs text-rose-600">{errors.label}</p>}
            </div>

            <div>
              <label htmlFor="voice-provider" className="block text-xs font-semibold text-slate-700">
                {f.providerLabel}
              </label>
              <select
                id="voice-provider"
                value={provider}
                onChange={(e) => setProvider(e.target.value as VoiceProvider)}
                className={inputCls}
              >
                <option value="resona">{v.providers.resona}</option>
                <option value="elevenlabs">{v.providers.elevenlabs}</option>
                <option value="custom">{v.providers.custom}</option>
              </select>
            </div>
          </div>

          <div>
            <label htmlFor="voice-description" className="block text-xs font-semibold text-slate-700">
              {f.descriptionLabel}
            </label>
            <input
              id="voice-description"
              type="text"
              maxLength={255}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              placeholder={f.descriptionPlaceholder}
              className={inputCls}
            />
          </div>

          {/* Giới tính & Ngôn ngữ */}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-[1.2fr_1fr]">
            <div>
              <span className="block text-xs font-semibold text-slate-700">{f.genderLabel}</span>
              <div className="mt-2 flex flex-wrap gap-1.5">
                {genderOptions.map((opt) => {
                  const selected = gender === opt.value
                  return (
                    <button
                      key={opt.value}
                      type="button"
                      onClick={() => setGender(opt.value)}
                      className={cn(
                        'inline-flex h-8 items-center rounded-full px-3 text-xs font-semibold transition ring-1',
                        selected ? opt.activeCls : 'bg-white text-slate-600 ring-admin-border hover:bg-slate-50',
                      )}
                    >
                      {opt.label}
                    </button>
                  )
                })}
              </div>
            </div>

            <div>
              <label htmlFor="voice-language" className="block text-xs font-semibold text-slate-700">
                {f.languageLabel} <span className="text-rose-500">*</span>
              </label>
              <div className="relative mt-1.5">
                <Globe aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                <select
                  id="voice-language"
                  value={language}
                  onChange={(e) => setLanguage(e.target.value)}
                  className="h-10 w-full rounded-xl border border-admin-border bg-white pr-3 pl-9 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                >
                  <option value="vi">{v.languages.vi}</option>
                  <option value="en">{v.languages.en}</option>
                </select>
              </div>
              {errors.language && <p className="mt-1 text-xs text-rose-600">{errors.language}</p>}
            </div>
          </div>

          {/* File nghe thử */}
          <div>
            <label htmlFor="voice-preview-url" className="block text-xs font-semibold text-slate-700">
              {f.previewLabel}
            </label>
            <div className="mt-1.5 flex gap-2">
              <input
                id="voice-preview-url"
                type="text"
                maxLength={500}
                value={previewUrl}
                onChange={(e) => setPreviewUrl(e.target.value)}
                placeholder={f.previewPlaceholder}
                className="h-10 min-w-0 flex-1 rounded-xl border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
              />
              <input
                ref={fileInputRef}
                type="file"
                accept="audio/mpeg,audio/mp3,audio/wav,audio/ogg,audio/mp4,audio/aac,audio/webm,.mp3,.wav,.ogg,.m4a"
                onChange={handleFileChange}
                className="hidden"
              />
              <button
                type="button"
                disabled={uploadMutation.isPending}
                onClick={() => fileInputRef.current?.click()}
                className="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl border border-admin-border bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
              >
                {uploadMutation.isPending ? (
                  <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
                ) : (
                  <FolderOpen aria-hidden="true" className="size-4 text-slate-500" />
                )}
                {uploadMutation.isPending ? f.uploadingFile : f.chooseFile}
              </button>
            </div>
            <p className="mt-1 text-2xs text-admin-muted">{f.previewHint}</p>
            {errors.preview_url && <p className="mt-1 text-xs text-rose-600">{errors.preview_url}</p>}
          </div>

          {/* Thứ tự sắp xếp & Trạng thái */}
          <div className="flex flex-wrap items-end gap-5 pt-1">
            <div className="w-36">
              <label htmlFor="voice-sort-order" className="block text-xs font-semibold text-slate-700">
                {f.sortOrderLabel} <span className="text-rose-500">*</span>
              </label>
              <input
                id="voice-sort-order"
                type="number"
                required
                min={0}
                max={100000}
                value={sortOrder}
                onChange={(e) => setSortOrder(e.target.value)}
                className={inputCls}
              />
              {errors.sort_order && <p className="mt-1 text-xs text-rose-600">{errors.sort_order}</p>}
            </div>

            <div className="pb-1.5">
              <span className="block text-xs font-semibold text-slate-700">{f.statusLabel}</span>
              <button
                type="button"
                role="switch"
                aria-checked={isActive}
                onClick={() => setIsActive((prev) => !prev)}
                className="mt-2 inline-flex items-center gap-2.5 text-sm font-semibold text-admin-fg select-none"
              >
                <span
                  aria-hidden="true"
                  className={cn(
                    'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors',
                    isActive ? 'bg-admin-primary' : 'bg-slate-300',
                  )}
                >
                  <span
                    className={cn(
                      'inline-block size-4.5 rounded-full bg-white shadow-xs transition-transform',
                      isActive ? 'translate-x-5.5' : 'translate-x-1',
                    )}
                  />
                </span>
                <span className={isActive ? 'text-emerald-700' : 'text-slate-500'}>
                  {isActive ? f.statusActiveText : f.statusInactiveText}
                </span>
              </button>
            </div>
          </div>

          {/* Actions */}
          <div className="flex flex-wrap items-center gap-3 pt-3">
            <button
              type="button"
              onClick={onClose}
              disabled={saveMutation.isPending}
              className="inline-flex h-11 items-center gap-2 rounded-xl border border-admin-border bg-slate-50 px-5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100 disabled:opacity-50"
            >
              <X aria-hidden="true" className="size-4" />
              {t.common.cancel}
            </button>
            <button
              type="submit"
              disabled={saveMutation.isPending || uploadMutation.isPending}
              className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-admin-primary px-6 text-sm font-semibold text-white shadow-sm transition hover:bg-admin-primary-hover disabled:opacity-50"
            >
              {saveMutation.isPending ? (
                <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
              ) : (
                <Save aria-hidden="true" className="size-4" />
              )}
              {saveMutation.isPending ? f.saving : f.save}
            </button>
          </div>
        </div>

        {/* Right: Live Preview Card */}
        <aside className="flex flex-col justify-between rounded-2xl border border-admin-border bg-slate-50/70 p-5">
          <div>
            <div className="flex items-center gap-2 text-sm font-bold text-admin-fg">
              <span className="grid size-6 place-items-center rounded-full bg-emerald-600 text-white">
                <Play aria-hidden="true" className="ml-0.5 size-3" />
              </span>
              {f.previewCardTitle}
            </div>

            {/* Mic Artwork */}
            <div className="mt-6 flex flex-col items-center text-center">
              <div className="flex items-center gap-4">
                <div className="flex items-end gap-1" aria-hidden="true">
                  <span className="h-4 w-1 rounded-full bg-violet-300" />
                  <span className="h-7 w-1 rounded-full bg-violet-400" />
                  <span className="h-5 w-1 rounded-full bg-indigo-400" />
                  <span className="h-8 w-1 rounded-full bg-sky-400" />
                </div>
                <span className="grid size-16 place-items-center rounded-full bg-sky-100/80 text-blue-600 shadow-inner ring-8 ring-sky-50">
                  <Mic aria-hidden="true" className="size-8" />
                </span>
                <div className="flex items-end gap-1" aria-hidden="true">
                  <span className="h-8 w-1 rounded-full bg-emerald-400" />
                  <span className="h-5 w-1 rounded-full bg-teal-400" />
                  <span className="h-7 w-1 rounded-full bg-emerald-300" />
                  <span className="h-4 w-1 rounded-full bg-teal-200" />
                </div>
              </div>

              <h3 className="mt-5 text-base font-bold text-admin-fg">
                {label.trim() || f.previewDefaultName}
              </h3>

              <div className="mt-2.5 flex flex-wrap items-center justify-center gap-2">
                <VoiceGenderBadge gender={gender} />
                <span className="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-0.5 text-xs font-medium text-slate-700 ring-1 ring-slate-200">
                  <Globe aria-hidden="true" className="size-3 text-slate-400" />
                  {language || 'vi'}
                </span>
                <span className="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                  #{sortOrder || '1'}
                </span>
              </div>

              <div className="mt-5 w-full rounded-xl bg-white p-3 ring-1 ring-admin-border">
                <VoiceWaveformPlayer url={previewUrl.trim() || null} variant="card" />
              </div>
            </div>
          </div>

          <div className="mt-5 flex items-start gap-2 rounded-xl bg-emerald-50 px-3.5 py-3 text-xs leading-5 text-emerald-800 ring-1 ring-emerald-200/80">
            <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-emerald-600" />
            <span>{f.previewTip}</span>
          </div>
        </aside>
      </div>
    </form>
  )
}
