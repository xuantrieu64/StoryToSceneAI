import { useEffect, useState, type FormEvent } from 'react'
import { Loader2, Sparkles } from 'lucide-react'
import { toast } from 'sonner'
import { getT, useT } from '@/i18n'
import { isApiError } from '@/lib/api'
import { publishAiChatQuota } from '@/lib/ai-quota-store'
import { projectService } from '@/services/projectService'
import type { ProjectContext, StorytellingStyle, VisualStyle } from '@/types/project'
import { settingFields } from '../data/project-setting-fields'
import { toDashboardSetting } from '../lib/project-api'
import type {
  AiLanguage,
  AspectRatio,
  CreateProjectInput,
  ProjectSetting,
  ProjectSettingKey,
  ProjectType,
} from '../types/project'

export type ProjectFormMode = 'create' | 'edit'

const PROJECT_NAME_MAX_LENGTH = 120
type CatalogOption<Id extends string | number> = {
  id: Id
  name: string
  description: string
  image: string | null
}

/* =========================================================================
 * Component
 * ========================================================================= */

type FormCreateStoryProps = {
  isOpen: boolean
  /** ID dự án đang chỉnh sửa (dùng cho tính năng AI đề xuất bối cảnh từ truyện). */
  projectId?: string
  /** 'create' = tạo dự án mới; 'edit' = chỉnh sửa dự án có sẵn (cần `initialValues`). */
  mode?: ProjectFormMode
  /** Dữ liệu đã lưu để điền sẵn vào form (chế độ chỉnh sửa). */
  initialValues?: CreateProjectInput
  onClose: () => void
  onContextSuggested?: (projectId: string, context: ProjectContext) => void
  onSubmit: (input: CreateProjectInput) => void | Promise<void>
}

type TabName = 'style' | 'storytelling' | 'context'

/**
 * Modal tạo mới / chỉnh sửa dự án. Phần nội dung chỉ được mount khi mở,
 * nên mỗi lần mở lại form đều bắt đầu từ dữ liệu trống (tạo mới) hoặc
 * từ dữ liệu đã lưu (chỉnh sửa) – thay đổi chưa lưu sẽ bị bỏ khi đóng.
 */
export function FormCreateStory({
  isOpen,
  projectId,
  mode = 'create',
  initialValues,
  onClose,
  onContextSuggested,
  onSubmit,
}: FormCreateStoryProps) {
  if (!isOpen) return null
  return (
    <CreateStoryDialog
      initialValues={initialValues}
      mode={mode}
      onClose={onClose}
      onContextSuggested={onContextSuggested}
      onSubmit={onSubmit}
      projectId={projectId}
    />
  )
}

/** Bỏ khoảng trắng; trả về null nếu rỗng. */
function cleanText(value: string) {
  const trimmed = value.trim()
  return trimmed.length > 0 ? trimmed : null
}

function buildSetting(values: Record<ProjectSettingKey, string>): ProjectSetting | null {
  const setting: ProjectSetting = {}
  for (const { key } of settingFields) {
    const value = cleanText(values[key])
    if (value) setting[key] = value
  }
  return Object.keys(setting).length > 0 ? setting : null
}

const emptySetting = Object.fromEntries(settingFields.map(({ key }) => [key, ''])) as Record<
  ProjectSettingKey,
  string
>

function toSettingValues(setting: ProjectSetting | null | undefined): Record<ProjectSettingKey, string> {
  return { ...emptySetting, ...setting }
}

function toCatalogOptions(styles: (VisualStyle | StorytellingStyle)[]): CatalogOption<number>[] {
  return styles.map((style) => ({
    id: style.id,
    name: style.name,
    description: style.description ?? '',
    image: style.image_url,
  }))
}

function catalogErrorMessage(error: unknown): string {
  if (isApiError(error)) return error.message
  return error instanceof Error ? error.message : getT().dashboard.form.stylesLoadFailed
}

function CreateStoryDialog({
  initialValues,
  mode,
  onClose,
  onContextSuggested,
  onSubmit,
  projectId,
}: Omit<FormCreateStoryProps, 'isOpen' | 'mode'> & { mode: ProjectFormMode }) {
  const isEdit = mode === 'edit'
  const t = useT()
  const f = t.dashboard.form
  const [projectName, setProjectName] = useState(initialValues?.name ?? '')
  const [genre, setGenre] = useState(initialValues?.genre ?? '')
  const [projectType, setProjectType] = useState<ProjectType>(initialValues?.type ?? 'novel')
  const [aspectRatio, setAspectRatio] = useState<AspectRatio>(initialValues?.aspectRatio ?? '16:9')
  const [aiLanguage, setAiLanguage] = useState<AiLanguage>(initialValues?.aiLanguage ?? 'vi')
  const [activeTab, setActiveTab] = useState<TabName>('style')
  const [visualStyles, setVisualStyles] = useState<VisualStyle[]>([])
  const [storytellingStyles, setStorytellingStyles] = useState<StorytellingStyle[]>([])
  const [visualStyleId, setVisualStyleId] = useState<number | null>(initialValues?.visualStyleId ?? null)
  const [storytellingStyleId, setStorytellingStyleId] = useState<number | null>(
    initialValues?.storytellingStyleId ?? null,
  )
  const [setting, setSetting] = useState<Record<ProjectSettingKey, string>>(() => toSettingValues(initialValues?.setting))
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [isCatalogLoading, setIsCatalogLoading] = useState(true)
  const [catalogError, setCatalogError] = useState<string | null>(null)
  const [formError, setFormError] = useState<string | null>(null)
  const [isSuggestingContext, setIsSuggestingContext] = useState(false)
  const [suggestContextError, setSuggestContextError] = useState<string | null>(null)
  const [summary, setSummary] = useState(initialValues?.summary ?? '')

  useEffect(() => {
    let active = true

    Promise.all([
      projectService.getVisualStyles(),
      projectService.getStorytellingStyles(),
    ])
      .then(([allVisualStyles, allStorytellingStyles]) => {
        if (!active) return

        const availableVisualStyles = allVisualStyles.filter((style) => style.is_active)
        const availableStorytellingStyles = allStorytellingStyles.filter((style) => style.is_active)
        setVisualStyles(availableVisualStyles)
        setStorytellingStyles(availableStorytellingStyles)
      })
      .catch((error: unknown) => {
        if (active) setCatalogError(catalogErrorMessage(error))
      })
      .finally(() => {
        if (active) setIsCatalogLoading(false)
      })

    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    function handleKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape' && !isSubmitting) onClose()
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [isSubmitting, onClose])

  async function submitProject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const name = cleanText(projectName)
    if (!name) return

    if (!cleanText(genre)) {
      setFormError(f.genreRequired)
      return
    }

    if (visualStyleId === null || storytellingStyleId === null) {
      setActiveTab(visualStyleId === null ? 'style' : 'storytelling')
      setFormError(f.stylesRequired)
      return
    }

    setFormError(null)
    setIsSubmitting(true)
    try {
      await onSubmit({
        name: name.slice(0, PROJECT_NAME_MAX_LENGTH),
        type: projectType,
        genre: cleanText(genre) ?? '',
        visualStyleId,
        storytellingStyleId,
        aspectRatio,
        aiLanguage,
        summary,
        setting: buildSetting(setting),
      })
    } finally {
      setIsSubmitting(false)
    }
  }

  const settingConfigured = buildSetting(setting) !== null
  const styleName = visualStyles.find((style) => style.id === visualStyleId)?.name ?? null
  const storytellingStyleName = storytellingStyles.find((style) => style.id === storytellingStyleId)?.name ?? null
  const visualStyleOptions = toCatalogOptions(visualStyles)
  const storytellingStyleOptions = toCatalogOptions(storytellingStyles)
  const catalogUnavailable = !isCatalogLoading
    && !catalogError
    && (visualStyles.length === 0 || storytellingStyles.length === 0)

  return (
    <div
      className="fixed inset-0 z-50 grid place-items-center bg-slate-900/20 p-3 sm:p-6 max-[760px]:p-0"
      onMouseDown={(event) => {
        if (!isSubmitting && event.target === event.currentTarget) onClose()
      }}
    >
      <section
        aria-labelledby="create-story-title"
        aria-modal="true"
        className="flex h-[min(650px,calc(100vh-24px))] w-full max-w-[954px] flex-col overflow-hidden rounded-2xl border border-[rgba(226,232,240,0.8)] bg-white shadow-[0_25px_50px_-12px_rgba(0,0,0,0.25)] max-[760px]:h-[100dvh] max-[760px]:max-h-[100dvh] max-[760px]:rounded-none"
        data-node-id="58:155"
        role="dialog"
      >
        <form aria-busy={isSubmitting || isCatalogLoading} className="flex min-h-0 flex-1 flex-col" onSubmit={submitProject}>
          <header className="flex min-h-[85px] shrink-0 items-start justify-between gap-5 border-b border-[#f1f5f9] px-6 pb-[17px] pt-6 max-[760px]:px-[18px] max-[760px]:py-4">
            <div>
              <h2
                className="m-0 text-[22px] font-bold leading-[33px] tracking-[-0.55px] text-[#0f172a] max-[760px]:text-xl"
                id="create-story-title"
              >
                {isEdit ? f.editTitle : f.createTitle}
              </h2>
              <p className="mb-0 mt-1 text-xs leading-4 text-[#64748b] max-[760px]:max-w-[520px] max-[760px]:leading-[18px]">
                {f.descriptionStyles}
              </p>
            </div>
            <button
              aria-label={t.common.close}
              className="grid size-8 shrink-0 place-items-center rounded-lg p-1.5 text-[#94a3b8] hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:opacity-50"
              disabled={isSubmitting}
              onClick={onClose}
              type="button"
            >
              <CloseIcon />
            </button>
          </header>

          <div className="grid min-h-0 flex-1 grid-cols-[minmax(280px,1fr)_minmax(0,2fr)] max-[760px]:flex max-[760px]:flex-col max-[760px]:overflow-y-auto">
            <section
              aria-label={f.infoSection}
              className="flex min-h-0 flex-col gap-5 overflow-y-auto p-6 max-[1000px]:px-[18px] max-[760px]:shrink-0 max-[760px]:overflow-visible max-[760px]:p-[18px]"
            >
              <div className="flex flex-col gap-2">
                <FieldLabel>{f.projectType}</FieldLabel>
                <SegmentedControl
                  onChange={setProjectType}
                  options={[
                    { label: f.fromNovel, value: 'novel' },
                    { label: f.fromScript, value: 'script' },
                  ]}
                  selected={projectType}
                />
              </div>

              <TextField
                label={f.name}
                maxLength={PROJECT_NAME_MAX_LENGTH}
                onChange={setProjectName}
                placeholder={f.namePlaceholder}
                required
                value={projectName}
              />
              <TextField
                label={f.novelGenre}
                maxLength={255}
                onChange={(value) => {
                  setGenre(value)
                  setFormError(null)
                }}
                placeholder={f.genreNotePlaceholder}
                required
                value={genre}
              />

              <div className="flex flex-col gap-2">
                <FieldLabel>{f.aspectRatio}</FieldLabel>
                <div className="grid grid-cols-2 gap-2.5">
                  <RatioOption
                    active={aspectRatio === '16:9'}
                    label={f.landscape}
                    orientation="landscape"
                    onClick={() => setAspectRatio('16:9')}
                  />
                  <RatioOption
                    active={aspectRatio === '9:16'}
                    label={f.portrait}
                    orientation="portrait"
                    onClick={() => setAspectRatio('9:16')}
                  />
                </div>
              </div>

              <div className="flex flex-col gap-[7px]">
                <FieldLabel>{f.aiLanguage}</FieldLabel>
                <SegmentedControl
                  onChange={setAiLanguage}
                  options={[
                    { label: f.vietnamese, value: 'vi' },
                    { label: f.english, value: 'en' },
                  ]}
                  selected={aiLanguage}
                />
                <p className="mb-0 mt-0.5 text-[11px] leading-[17.88px] text-[#94a3b8]">
                  {f.aiLanguageHint}
                </p>
              </div>

              <div className="flex flex-col gap-2">
                <FieldLabel>{f.storySummary}</FieldLabel>
                <textarea
                  className="min-h-[100px] min-w-0 flex-1 rounded-md border px-2 py-1.5 text-xs leading-4 border-[#e2e8f0] p-px hover:border-[#cbd5e1] cursor-pointer resize-none"
                  placeholder={f.storySummaryPlaceholder}
                  value={summary}
                  onChange={(e) => setSummary(e.target.value)}
                />
              </div>
            </section>

            <section
              aria-label={f.optionsSection}
              className="flex min-h-0 min-w-0 flex-col overflow-hidden border-l border-[#f1f5f9] px-6 py-6 max-[1000px]:px-[18px] max-[760px]:min-h-[550px] max-[760px]:shrink-0 max-[760px]:overflow-visible max-[760px]:border-l-0 max-[760px]:border-t max-[760px]:p-[18px]"
            >
              <div aria-label={f.optionsTabs} className="flex min-h-[31px] shrink-0 items-stretch" role="tablist">
                <TabButton active={activeTab === 'style'} id="style" onClick={() => setActiveTab('style')}>
                  {f.tabs.style}
                </TabButton>
                <TabButton active={activeTab === 'storytelling'} id="storytelling" onClick={() => setActiveTab('storytelling')}>
                  {f.tabStorytelling}
                </TabButton>
                <TabButton active={activeTab === 'context'} id="context" onClick={() => setActiveTab('context')}>
                  {f.tabs.context}
                </TabButton>
              </div>

              {catalogError && (
                <p className="mb-0 mt-3 text-xs leading-5 text-[#dc2626]" role="alert">
                  {catalogError}
                </p>
              )}
              {catalogUnavailable && (
                <p className="mb-0 mt-3 text-xs leading-5 text-[#64748b]" role="alert">
                  {f.noActiveStyles}
                </p>
              )}

              {activeTab === 'context' ? (
                <ContextPanel
                  canSuggest={isEdit && Boolean(projectId)}
                  isSuggesting={isSuggestingContext}
                  onChange={(key, value) => setSetting((current) => ({ ...current, [key]: value }))}
                  onSuggest={() => {
                    if (!isEdit || !projectId || isSuggestingContext || isSubmitting) return
                    setIsSuggestingContext(true)
                    setSuggestContextError(null)
                    projectService
                      .suggestContext(projectId)
                      .then((res) => {
                        if (res.quota) {
                          publishAiChatQuota(res.quota)
                        }
                        setSetting(toSettingValues(toDashboardSetting(res.data)))
                        onContextSuggested?.(projectId, res.data)
                        toast.success(res.message ?? f.contextSuggested)
                      })
                      .catch((error: unknown) => {
                        const message = isApiError(error)
                          ? error.message
                          : error instanceof Error
                            ? error.message
                            : f.contextSuggestFailed
                        setSuggestContextError(message)
                        toast.error(f.contextSuggestFailedTitle, { description: message })
                      })
                      .finally(() => {
                        setIsSuggestingContext(false)
                      })
                  }}
                  suggestError={suggestContextError}
                  values={setting}
                />
              ) : isCatalogLoading ? (
                <p className="m-0 flex-1 py-6 text-center text-xs text-[#64748b]" role="status">
                  {f.stylesLoading}
                </p>
              ) : catalogError || catalogUnavailable ? null : activeTab === 'style' ? (
                <OptionPanel
                  onSelect={(id) => {
                    setVisualStyleId(id)
                    setFormError(null)
                  }}
                  options={visualStyleOptions}
                  selectedId={visualStyleId}
                  tab="style"
                />
              ) : activeTab === 'storytelling' ? (
                <OptionPanel
                  onSelect={(id) => {
                    setStorytellingStyleId(id)
                    setFormError(null)
                  }}
                  options={storytellingStyleOptions}
                  selectedId={storytellingStyleId}
                  tab="storytelling"
                />
              ) : null}
              {formError && (
                <p aria-live="polite" className="mb-0 mt-3 text-xs leading-5 text-[#dc2626]" role="alert">
                  {formError}
                </p>
              )}
            </section>
          </div>

          <footer className="flex min-h-[58px] shrink-0 items-center justify-between gap-5 border-t border-[#f1f5f9] bg-white px-7 py-3 max-[1000px]:gap-3 max-[760px]:items-end max-[760px]:px-4 max-[760px]:py-2.5 max-[520px]:items-center max-[520px]:gap-2">
            <div aria-live="polite" className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs leading-4 max-[1000px]:gap-x-2.5 max-[1000px]:text-[11px] max-[760px]:max-w-[55%] max-[760px]:flex-col max-[760px]:items-start max-[760px]:gap-y-0">
              <SummaryItem label={f.summaryImage} value={styleName ?? f.notSelected} />
              <SummaryItem label={f.summaryStorytelling} value={storytellingStyleName ?? f.notSelected} />
              <SummaryItem label={f.summaryContext} value={settingConfigured ? f.customized : f.aiFollowsStory} />
            </div>
            <div className="flex shrink-0 items-center gap-3 max-[520px]:gap-1.5">
              <button
                className="min-h-[34px] rounded-lg border border-[#e2e8f0] bg-white px-[21px] py-2 text-xs leading-4 text-[#334155] hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] disabled:cursor-not-allowed disabled:opacity-50 max-[520px]:px-2.5"
                disabled={isSubmitting}
                onClick={onClose}
                type="button"
              >
                {t.common.cancel}
              </button>
              <button
                className="min-h-[34px] rounded-lg bg-[#39b536] px-6 py-2 text-xs font-bold leading-4 text-white shadow-sm hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22] disabled:cursor-not-allowed disabled:opacity-60 max-[520px]:px-2.5"
                disabled={isSubmitting || isCatalogLoading || Boolean(catalogError) || catalogUnavailable}
                type="submit"
              >
                {isSubmitting ? t.common.saving : isEdit ? t.common.saveChanges : f.submitCreate}
              </button>
            </div>
          </footer>
        </form>
      </section>
    </div>
  )
}

function FieldLabel({ children }: { children: string }) {
  return <span className="text-xs font-bold leading-4 text-[#334155]">{children}</span>
}

type SegmentedOption<Value extends string> = {
  label: string
  value: Value
}

type SegmentedControlProps<Value extends string> = {
  onChange: (value: Value) => void
  options: SegmentedOption<Value>[]
  selected: Value
}

function SegmentedControl<Value extends string>({ onChange, options, selected }: SegmentedControlProps<Value>) {
  return (
    <div className="flex gap-1 rounded-lg border border-[rgba(226,232,240,0.6)] bg-[rgba(241,245,249,0.9)] p-[5px]">
      {options.map((option) => (
        <button
          aria-pressed={selected === option.value}
          className={`min-h-[30px] min-w-0 flex-1 rounded-md border px-2 py-1.5 text-xs leading-4 ${selected === option.value
            ? 'border-[#39b536] bg-white font-bold text-[#006c0c] shadow-sm'
            : 'border-transparent bg-transparent text-[#475569] hover:bg-white/60'
            }`}
          key={option.value}
          onClick={() => onChange(option.value)}
          type="button"
        >
          {option.label}
        </button>
      ))}
    </div>
  )
}

type TextFieldProps = {
  label: string
  maxLength?: number
  onChange: (value: string) => void
  placeholder: string
  required?: boolean
  value: string
}

function TextField({ label, maxLength, onChange, placeholder, required = false, value }: TextFieldProps) {
  return (
    <label className="flex min-w-0 flex-col gap-1.5">
      <FieldLabel>{label}</FieldLabel>
      <input
        className="h-9 w-full min-w-0 rounded-lg border border-[#e2e8f0] bg-white px-[13px] text-xs leading-4 text-[#1e293b] outline-none placeholder:text-[#94a3b8] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15"
        maxLength={maxLength}
        onChange={(event) => onChange(event.target.value)}
        placeholder={placeholder}
        required={required}
        value={value}
      />
    </label>
  )
}

type RatioOptionProps = {
  active: boolean
  label: string
  onClick: () => void
  orientation: 'landscape' | 'portrait'
}

function RatioOption({ active, label, onClick, orientation }: RatioOptionProps) {
  return (
    <button
      aria-pressed={active}
      className={`flex min-h-[38px] min-w-0 items-center justify-center gap-2 rounded-lg border px-2 py-2 text-xs ${active
        ? 'border-[#39b536] bg-[#eff6e7] font-bold text-[#1e293b] shadow-sm'
        : 'border-[#e2e8f0] bg-white text-[#475569] hover:bg-slate-50'
        }`}
      onClick={onClick}
      type="button"
    >
      <span
        aria-hidden="true"
        className={`rounded-[2px] border-2 ${orientation === 'landscape' ? 'h-[10px] w-4' : 'h-4 w-[10px]'} ${active ? 'border-[#39b536]' : 'border-[#64748b]'
          }`}
      />
      {label}
    </button>
  )
}

type TabButtonProps = {
  active: boolean
  children: string
  id: TabName
  onClick: () => void
}

function TabButton({ active, children, id, onClick }: TabButtonProps) {
  return (
    <button
      aria-controls="create-story-options"
      aria-selected={active}
      className={`relative inline-flex min-h-[31px] shrink-0 items-center justify-center px-[14px] pb-2 text-xs ${active ? 'text-black' : 'text-[#949494] hover:text-[#4b5563]'
        }`}
      id={`create-story-tab-${id}`}
      onClick={onClick}
      role="tab"
      type="button"
    >
      {children}
      {active && <span className="absolute bottom-0 left-[14px] right-[14px] h-1 rounded-sm bg-[#5ae66f]" />}
    </button>
  )
}

type OptionPanelProps<Id extends string | number> = {
  onSelect: (id: Id | null) => void
  options: CatalogOption<Id>[]
  selectedId: Id | null
  tab: TabName
}

/** Lưới thẻ lựa chọn; bấm lại thẻ đang chọn để bỏ chọn (về null = AI tự quyết). */
function OptionPanel<Id extends string | number>({
  onSelect,
  options,
  selectedId,
  tab,
}: OptionPanelProps<Id>) {
  const f = useT().dashboard.form
  return (
    <div
      aria-labelledby={`create-story-tab-${tab}`}
      className="flex min-h-0 flex-1 flex-col max-[760px]:flex-none"
      id="create-story-options"
      role="tabpanel"
    >
      <p className="mb-0 shrink-0 pb-[14px] pt-[2px] text-[11px] leading-[16.5px] text-[#64748b]">
        {f.styleOptionHint}
      </p>
      <div className="min-h-0 flex-1 overflow-y-auto pr-1 max-[760px]:flex-none">
        <div className="grid auto-rows-fr grid-cols-3 gap-[14px] max-[1000px]:gap-2.5 max-[760px]:grid-cols-2">
          {options.map((option) => (
            <OptionCard
              key={option.id}
              option={option}
              selected={selectedId === option.id}
              onClick={() => onSelect(selectedId === option.id ? null : option.id)}
            />
          ))}
        </div>
      </div>
    </div>
  )
}

type OptionCardProps = {
  onClick: () => void
  option: CatalogOption<string | number>
  selected: boolean
}

function OptionCard({ onClick, option, selected }: OptionCardProps) {
  return (
    <button
      aria-pressed={selected}
      className={`flex h-full w-full min-w-0 flex-col overflow-hidden rounded-xl bg-white text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536] ${selected ? 'border-2 border-[#39b536] p-0.5' : 'border border-[#e2e8f0] p-px hover:border-[#cbd5e1] cursor-pointer'
        }`}
      onClick={onClick}
      title={option.description || option.name}
      type="button"
    >
      {option.image ? (
        <img alt="" className="h-[102px] w-full shrink-0 object-cover" loading="lazy" src={option.image} />
      ) : (
        <span aria-hidden="true" className="h-[102px] w-full shrink-0 bg-slate-100" />
      )}
      <span className="flex w-full min-w-0 flex-1 flex-col gap-1 p-2.5">
        <strong className="line-clamp-1 text-xs font-bold leading-[16.5px] text-[#1e293b]">
          {option.name}
        </strong>
        <span className="line-clamp-2 min-h-[34px] text-2xs leading-[17px] text-[#94a3b8]">
          {option.description}
        </span>
      </span>
    </button>
  )
}

type ContextPanelProps = {
  canSuggest: boolean
  isSuggesting: boolean
  onChange: (key: ProjectSettingKey, value: string) => void
  onSuggest: () => void
  suggestError: string | null
  values: Record<ProjectSettingKey, string>
}

function ContextPanel({
  canSuggest,
  isSuggesting,
  onChange,
  onSuggest,
  suggestError,
  values,
}: ContextPanelProps) {
  const t = useT().dashboard
  const f = t.form
  return (
    <div
      aria-labelledby="create-story-tab-context"
      className="min-h-0 flex-1 overflow-y-auto pt-2 max-[760px]:flex-none"
      id="create-story-options"
      role="tabpanel"
    >
      <div className="mb-3 flex flex-wrap items-start justify-between gap-3 border-b border-[#e2e8f0] pb-3">
        <div className="min-w-[220px] flex-1">
          <p className="mb-0 text-xs leading-[19.5px] text-[#4b5563]">
            {f.contextIntro}
          </p>
          <p className="mb-0 mt-1 text-xs leading-[19.5px] text-[#6b7280]">
            {canSuggest
              ? f.contextHintCanSuggest
              : f.contextHint}
          </p>
        </div>

        <button
          className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-[#bbf7d0] bg-[#f0fdf4] px-3 py-2 text-xs font-semibold text-[#15803d] transition-colors hover:bg-[#dcfce7] disabled:cursor-not-allowed disabled:border-[#e2e8f0] disabled:bg-[#f8fafc] disabled:text-[#94a3b8]"
          disabled={!canSuggest || isSuggesting}
          onClick={onSuggest}
          title={
            canSuggest
              ? f.suggestTitle
              : f.suggestUnavailable
          }
          type="button"
        >
          {isSuggesting ? (
            <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
          ) : (
            <Sparkles aria-hidden="true" className="size-3.5" />
          )}
          <span>{isSuggesting ? f.suggesting : f.suggestFromStory}</span>
        </button>
      </div>

      {suggestError && (
        <p className="mb-3 rounded-lg border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-xs leading-5 text-[#b91c1c]" role="alert">
          {suggestError}
        </p>
      )}

      <div className="grid grid-cols-2 gap-x-4 gap-y-[14px] pt-1 max-[520px]:grid-cols-1">
        {settingFields.map((field) => (
          <TextField
            key={field.key}
            label={t.settingFields[field.key].label}
            onChange={(value) => onChange(field.key, value)}
            placeholder={t.settingFields[field.key].placeholder}
            value={values[field.key]}
          />
        ))}
      </div>
    </div>
  )
}

function SummaryItem({ label, value }: { label: string; value: string }) {
  return (
    <span className="whitespace-nowrap text-[#94a3b8]">
      {label}: <strong className="font-normal text-[#1e293b]">{value}</strong>
    </span>
  )
}

function CloseIcon() {
  return (
    <svg aria-hidden="true" className="size-5" fill="none" viewBox="0 0 24 24">
      <path d="m6 6 12 12M18 6 6 18" stroke="currentColor" strokeLinecap="round" strokeWidth="1.8" />
    </svg>
  )
}