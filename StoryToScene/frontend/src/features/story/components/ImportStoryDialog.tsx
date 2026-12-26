import { useDeferredValue, useMemo, useRef, useState, type DragEvent, type ReactNode } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { ChevronRight, CloudUpload, LoaderCircle, Sparkles, TriangleAlert, X } from 'lucide-react'
import { toast } from 'sonner'
import { isApiError } from '@/lib/api'
import { publishAiChatQuota } from '@/lib/ai-quota-store'
import { storyService } from '@/services/storyService'
import { parseChapters, type ParsedChapter } from '../lib/chapter-parser'
import { ACCEPTED_STORY_FILES, readStoryFile, StoryFileError } from '../lib/read-story-file'
import { defaultVolume } from '../lib/story-storage'
import { formatNumber, useT } from '@/i18n'

type ImportStoryDialogProps = {
  open: boolean
  projectId: string | number
  /** Bản gốc đã lưu trước đó – khôi phục khi mở lại modal. */
  savedSource: string
  /** Nội dung vừa đọc từ tệp (nút "Tải file" ngoài màn hình) – điền sẵn nhưng CHƯA lưu. */
  initialText?: string
  /** Số chương hiện có của dự án (để cảnh báo nhập lại sẽ thay thế). */
  existingChapterCount: number
  onClose: () => void
  onContextSaved?: () => void
  /** Bước 1 "Lưu & Tiếp tục": lưu bản gốc. Trả về false nếu lưu thất bại. */
  onSaveSource: (source: string) => Promise<boolean> | boolean
  /** Bước 2 "Lưu": lưu các chương đã chọn. Trả về false nếu lưu thất bại. */
  onConfirm: (source: string, chapters: ParsedChapter[]) => Promise<boolean> | boolean
}

/** Giới hạn tổng số chữ của các chương được chọn trong một lần nhập. */
export const MAX_IMPORT_WORDS = 200_000

/**
 * Modal "Tải lên bản gốc tiểu thuyết".
 * Nội dung chỉ được mount khi mở → đóng mà chưa lưu thì thay đổi bị bỏ,
 * mở lại sẽ bắt đầu từ bản gốc đã lưu.
 */
export function ImportStoryDialog(props: ImportStoryDialogProps) {
  return (
    <Dialog.Root open={props.open} onOpenChange={(next) => !next && props.onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/30" />
        <Dialog.Popup className="fixed left-1/2 top-1/2 z-50 flex max-h-[calc(100dvh-24px)] w-[min(calc(100vw-24px),746px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-white font-sans shadow-[0_25px_50px_-12px_rgba(0,0,0,0.25)] outline-none max-[560px]:h-dvh max-[560px]:max-h-dvh max-[560px]:w-full max-[560px]:rounded-none">
          {props.open && <DialogBody {...props} />}
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

function DialogBody({ projectId, savedSource, initialText, existingChapterCount, onClose, onContextSaved, onSaveSource, onConfirm }: ImportStoryDialogProps) {
  const t = useT()
  const [step, setStep] = useState<1 | 2>(1)
  const [text, setText] = useState(initialText ?? savedSource)
  /** Nội dung tại lần "Lưu & Tiếp tục" gần nhất trong phiên này (Bước 2 chỉ mở khi khớp). */
  const [savedText, setSavedText] = useState<string | null>(null)
  const [idea, setIdea] = useState('')
  const [generatingIdea, setGeneratingIdea] = useState(false)
  const [dragging, setDragging] = useState(false)
  const [reading, setReading] = useState(false)
  const [saving, setSaving] = useState(false)
  const fileInput = useRef<HTMLInputElement>(null)

  /** Chương đã chọn ở Bước 2 (theo thứ tự `index`), gắn với bản gốc đã lưu tương ứng. */
  const [selection, setSelection] = useState<{ source: string | null; indexes: Set<number> }>({ source: null, indexes: new Set() })

  const deferredText = useDeferredValue(text)
  const parsed = useMemo(() => parseChapters(deferredText), [deferredText])
  const hasText = text.trim().length > 0
  const canOpenStep2 = savedText !== null && savedText === text

  // Bước 2 dùng đúng bản gốc đã lưu; lưu lại nội dung khác → danh sách & lựa chọn làm mới
  const savedChapters = useMemo(() => (savedText === null ? [] : parseChapters(savedText).chapters), [savedText])
  const selectedIndexes = selection.source === savedText ? selection.indexes : new Set<number>()
  const selectedChapters = savedChapters.filter((chapter) => selectedIndexes.has(chapter.index))
  const selectedWords = selectedChapters.reduce((sum, chapter) => sum + chapter.wordCount, 0)
  const overLimit = selectedWords > MAX_IMPORT_WORDS

  function toggleChapters(indexes: number[], checked: boolean) {
    const next = new Set(selectedIndexes)
    indexes.forEach((index) => (checked ? next.add(index) : next.delete(index)))
    setSelection({ source: savedText, indexes: next })
  }

  async function loadFile(file: File | undefined) {
    if (!file) return
    setReading(true)
    try {
      const content = await readStoryFile(file)
      if (!content.trim()) throw new StoryFileError(t.story.file.empty)
      setText(content)
      toast.success(t.story.import.fileRead(file.name), { description: t.story.import.fileReadHint })
    } catch (error) {
      toast.error(error instanceof StoryFileError ? error.message : t.story.file.readFailed)
    } finally {
      setReading(false)
      if (fileInput.current) fileInput.current.value = ''
    }
  }

  function handleDrop(event: DragEvent<HTMLDivElement>) {
    event.preventDefault()
    setDragging(false)
    void loadFile(event.dataTransfer.files[0])
  }

  async function saveAndContinue() {
    if (!hasText || saving) return
    setSaving(true)
    try {
      const ok = await onSaveSource(text)
      if (!ok) return
      setSavedText(text)
      setStep(2)
    } finally {
      setSaving(false)
    }
  }

  async function confirmImport() {
    if (savedText === null || selectedChapters.length === 0 || overLimit || saving) return
    setSaving(true)
    try {
      await onConfirm(savedText, selectedChapters)
    } finally {
      setSaving(false)
    }
  }

  async function generateStoryFromIdea() {
    const cleanIdea = idea.trim()
    if (cleanIdea.length < 10 || generatingIdea) return
    setGeneratingIdea(true)
    try {
      const res = await storyService.generateFromIdea(projectId, { idea: cleanIdea, target_seconds: 60 })
      setText(res.generated_text)
      publishAiChatQuota(res.quota)
      if (res.context_saved) {
        onContextSaved?.()
      }
      toast.success(t.story.import.ideaSuccess, {
        description: res.context_saved ? t.story.import.ideaContextSaved : t.story.import.ideaNextHint,
      })
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.import.ideaFailed)
    } finally {
      setGeneratingIdea(false)
    }
  }

  return (
    <>
      <header className="flex shrink-0 items-start justify-between gap-4 px-7 pt-6 max-[560px]:px-4 max-[560px]:pt-4">
        <Dialog.Title className="m-0 text-xl font-bold leading-7 tracking-[-0.3px] text-[#111827]">{t.story.import.title}</Dialog.Title>
        <Dialog.Close
          aria-label={t.common.close}
          className="grid size-8 shrink-0 place-items-center rounded-lg text-[#9ca3af] hover:bg-gray-50 hover:text-[#4b5563] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
        >
          <X aria-hidden="true" className="size-5" />
        </Dialog.Close>
      </header>

      <div aria-label={t.story.import.steps} className="flex shrink-0 gap-2 border-b border-[#f1f5f9] px-7 pt-4 max-[560px]:px-4" role="tablist">
        <StepTab active={step === 1} onClick={() => setStep(1)}>
          {t.story.import.step(1)}
        </StepTab>
        <StepTab
          active={step === 2}
          disabled={!canOpenStep2}
          onClick={() => setStep(2)}
          title={canOpenStep2 ? undefined : t.story.import.step2Locked}
        >
          {t.story.import.step(2)}
        </StepTab>
      </div>

      {step === 1 ? (
        <div className="min-h-0 flex-1 overflow-y-auto px-7 py-5 max-[560px]:px-4" role="tabpanel">
          <div
            className={`flex flex-col items-center rounded-2xl border-2 border-dashed px-6 py-6 text-center transition-colors ${
              dragging ? 'border-[#39b536] bg-[#eaf7e9]' : 'border-[#b9e3b6] bg-[#f3faf2]'
            }`}
            onDragLeave={() => setDragging(false)}
            onDragOver={(event) => {
              event.preventDefault()
              setDragging(true)
            }}
            onDrop={handleDrop}
          >
            <span className="grid size-12 place-items-center rounded-full bg-[#eaf7e9] text-[#39b536]">
              <CloudUpload aria-hidden="true" className="size-6" />
            </span>
            <p className="mb-0 mt-3 text-[15px] font-semibold leading-6 text-[#111827]">
              {reading ? (
                t.story.import.reading
              ) : (
                <>
                  {t.story.import.dropLead}{' '}
                  <button
                    className="font-semibold text-[#39b536] underline underline-offset-2 hover:text-[#2f9a2d] focus-visible:outline-2 focus-visible:outline-[#39b536]"
                    onClick={() => fileInput.current?.click()}
                    type="button"
                  >
                    {t.story.import.dropAction}
                  </button>
                </>
              )}
            </p>
            <p className="mb-0 mt-1 text-xs leading-5 text-[#9ca3af]">{t.story.import.formats}</p>
            <input
              accept={ACCEPTED_STORY_FILES}
              className="hidden"
              onChange={(event) => void loadFile(event.target.files?.[0])}
              ref={fileInput}
              type="file"
            />
          </div>

          <div aria-hidden="true" className="my-4 flex items-center gap-4 text-xs font-medium uppercase tracking-[1px] text-[#9ca3af]">
            <span className="h-px flex-1 bg-[#e5e7eb]" />
            {t.story.import.or}
            <span className="h-px flex-1 bg-[#e5e7eb]" />
          </div>

          <section aria-label={t.story.import.ideaTitle} className="mb-4 rounded-xl border border-[#d7efd5] bg-[#f8fcf7] p-3.5">
            <div className="flex items-center gap-2 text-xs font-bold text-[#166534]">
              <Sparkles aria-hidden="true" className="size-4 text-[#39b536]" />
              <span>{t.story.import.ideaTitle}</span>
            </div>
            <p className="mb-2 mt-1 text-xs leading-5 text-[#4b5563]">{t.story.import.ideaHint}</p>
            <div className="flex gap-2 max-[560px]:flex-col">
              <input
                className="h-9 min-w-0 flex-1 rounded-lg border border-[#d1d5db] bg-white px-3 text-xs text-[#111827] outline-none placeholder:text-[#9ca3af] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15"
                disabled={generatingIdea}
                onChange={(event) => setIdea(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === 'Enter' && idea.trim().length >= 10) {
                    event.preventDefault()
                    void generateStoryFromIdea()
                  }
                }}
                placeholder={t.story.import.ideaPlaceholder}
                type="text"
                value={idea}
              />
              <button
                className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#166534] px-3.5 text-xs font-semibold text-white transition-colors hover:bg-[#14532d] disabled:cursor-not-allowed disabled:opacity-50"
                disabled={idea.trim().length < 10 || generatingIdea}
                onClick={() => void generateStoryFromIdea()}
                type="button"
              >
                {generatingIdea ? <LoaderCircle aria-hidden="true" className="size-3.5 animate-spin" /> : <Sparkles aria-hidden="true" className="size-3.5" />}
                {generatingIdea ? t.story.import.ideaGenerating : t.story.import.ideaAction}
              </button>
            </div>
          </section>

          <label className="block" htmlFor="story-source">
            <span className="text-sm font-bold leading-5 text-[#111827]">{t.story.import.pasteTitle}</span>
          </label>
          <textarea
            aria-describedby="story-source-hint"
            className="mt-2.5 block h-[180px] w-full resize-y rounded-xl border border-[#39b536] bg-white px-4 py-3 text-sm leading-6 text-[#1f2937] outline-none placeholder:text-[#9ca3af] focus:ring-2 focus:ring-[#39b536]/20 max-[560px]:h-[240px]"
            id="story-source"
            onChange={(event) => setText(event.target.value)}
            placeholder={t.story.import.pastePlaceholder}
            spellCheck={false}
            value={text}
          />
          <div className="mt-2 flex items-center justify-between gap-4 text-xs leading-5 text-[#9ca3af]" id="story-source-hint">
            <span>{t.story.import.detectHint}</span>
            <span aria-live="polite" className={`shrink-0 ${parsed.chapters.length ? 'font-semibold text-[#39b536]' : ''}`}>
              {t.story.import.detected(parsed.chapters.length)}
            </span>
          </div>
        </div>
      ) : (
        <ChapterSelectTable
          chapters={savedChapters}
          existingChapterCount={existingChapterCount}
          onToggle={toggleChapters}
          overLimit={overLimit}
          selectedIndexes={selectedIndexes}
          selectedWords={selectedWords}
        />
      )}

      <footer className="flex shrink-0 items-center justify-end gap-3 border-t border-[#f1f5f9] bg-[#f9fafb] px-7 py-4 max-[560px]:px-4">
        {step === 1 ? (
          <>
            <button
              className="min-h-10 rounded-lg border border-[#d1d5db] bg-white px-5 text-sm font-semibold text-[#374151] hover:bg-gray-50"
              onClick={onClose}
              type="button"
            >
              {t.story.import.cancel}
            </button>
            <button
              className="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-[#39b536] px-6 text-sm font-semibold text-white shadow-sm hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:opacity-50"
              disabled={!hasText || reading || saving}
              onClick={() => void saveAndContinue()}
              type="button"
            >
              {saving ? t.common.saving : t.story.import.saveContinue}
              <ChevronRight aria-hidden="true" className="size-4" />
            </button>
          </>
        ) : (
          <>
            <button
              className="min-h-10 rounded-lg border border-[#d1d5db] bg-white px-5 text-sm font-semibold text-[#374151] hover:bg-gray-50 disabled:opacity-50"
              disabled={saving}
              onClick={() => setStep(1)}
              type="button"
            >
              {t.story.import.back}
            </button>
            <button
              className="min-h-10 rounded-lg bg-[#39b536] px-7 text-sm font-semibold text-white shadow-sm hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:opacity-50"
              disabled={selectedChapters.length === 0 || overLimit || saving}
              onClick={() => void confirmImport()}
              title={selectedChapters.length === 0 ? t.story.import.selectAtLeastOne : overLimit ? t.story.import.overLimit : undefined}
              type="button"
            >
              {saving ? t.common.saving : t.story.import.save}
            </button>
          </>
        )}
      </footer>
    </>
  )
}

function StepTab({
  active,
  children,
  disabled = false,
  onClick,
  title,
}: {
  active: boolean
  children: string
  disabled?: boolean
  onClick: () => void
  title?: string
}) {
  return (
    <button
      aria-selected={active}
      className={`relative pb-3 pr-4 text-[15px] font-semibold leading-6 ${
        active ? 'text-[#39b536]' : disabled ? 'cursor-not-allowed text-[#c4c9d1]' : 'text-[#9ca3af] hover:text-[#4b5563]'
      }`}
      disabled={disabled}
      onClick={onClick}
      role="tab"
      title={title}
      type="button"
    >
      {children}
      {active && <span className="absolute bottom-0 left-0 right-4 h-0.5 rounded-full bg-[#39b536]" />}
    </button>
  )
}

type ChapterSelectTableProps = {
  chapters: ParsedChapter[]
  existingChapterCount: number
  selectedIndexes: Set<number>
  selectedWords: number
  overLimit: boolean
  onToggle: (indexes: number[], checked: boolean) => void
}

/** Bước 2: bảng chọn chương (Chương · Tập · Tên chương · Nội dung chương) + tổng số chữ đã chọn. */
function ChapterSelectTable({ chapters, existingChapterCount, selectedIndexes, selectedWords, overLimit, onToggle }: ChapterSelectTableProps) {
  const t = useT()
  const allIndexes = chapters.map((chapter) => chapter.index)
  const selectedCount = allIndexes.filter((index) => selectedIndexes.has(index)).length
  const allSelected = chapters.length > 0 && selectedCount === chapters.length
  const someSelected = selectedCount > 0 && !allSelected

  return (
    <div className="flex min-h-[420px] flex-1 flex-col overflow-hidden px-7 pt-3 max-[560px]:min-h-0 max-[560px]:px-4" role="tabpanel">
      {existingChapterCount > 0 && (
        <Notice>{t.story.import.replaceNotice(existingChapterCount)}</Notice>
      )}

      <div className="mt-2 min-h-0 flex-1 overflow-auto">
        <table className="w-full min-w-[620px] border-collapse text-left text-sm leading-5">
          <thead className="sticky top-0 z-10 bg-white">
            <tr className="border-b border-[#e5e7eb] text-[#6b7280]">
              <th className="w-12 py-3 pl-3 pr-2 font-normal" scope="col">
                <input
                  aria-label={allSelected ? t.story.table.deselectAll : t.story.table.selectAll}
                  checked={allSelected}
                  className="size-4 cursor-pointer accent-[#39b536] disabled:cursor-not-allowed"
                  disabled={chapters.length === 0}
                  onChange={(event) => onToggle(allIndexes, event.target.checked)}
                  ref={(input) => {
                    if (input) input.indeterminate = someSelected
                  }}
                  type="checkbox"
                />
              </th>
              <th className="w-[96px] px-3 py-3 font-medium" scope="col">{t.story.table.chapter}</th>
              <th className="w-[112px] px-3 py-3 font-medium" scope="col">{t.story.table.volume}</th>
              <th className="w-[30%] px-3 py-3 font-medium" scope="col">{t.story.table.title}</th>
              <th className="px-3 py-3 font-medium" scope="col">{t.story.table.content}</th>
            </tr>
          </thead>
          <tbody>
            {chapters.length === 0 ? (
              <tr>
                <td className="px-3 py-12 text-center text-[13px] leading-5 text-[#6b7280]" colSpan={5}>
                  {t.story.import.noneDetected}
                </td>
              </tr>
            ) : (
              chapters.map((chapter) => {
                const checked = selectedIndexes.has(chapter.index)
                const name = chapter.title || chapter.label
                return (
                  <tr
                    className={`cursor-pointer border-b border-[#f1f5f9] transition-colors ${checked ? 'bg-[#f3faf2]' : 'hover:bg-[#f9fafb]'}`}
                    key={chapter.index}
                    onClick={() => onToggle([chapter.index], !checked)}
                  >
                    <td className="py-3.5 pl-3 pr-2 align-top">
                      <input
                        aria-label={t.story.table.select(chapter.label, chapter.title)}
                        checked={checked}
                        className="size-4 cursor-pointer accent-[#39b536]"
                        onChange={(event) => onToggle([chapter.index], event.target.checked)}
                        onClick={(event) => event.stopPropagation()}
                        type="checkbox"
                      />
                    </td>
                    <td className="px-3 py-3.5 align-top font-medium text-[#111827]" title={chapter.label}>
                      {chapter.index}
                    </td>
                    <td className="px-3 py-3.5 align-top font-medium text-[#111827]">{defaultVolume()}</td>
                    <td className="px-3 py-3.5 align-top font-medium text-[#111827]">
                      <span className="line-clamp-2 break-words">{name}</span>
                    </td>
                    <td className="px-3 py-3.5 align-top text-[13px] text-[#6b7280]">
                      <span className="line-clamp-2 break-words">{chapter.content || t.story.import.emptyChapter}</span>
                      <span className="mt-0.5 block text-xs text-[#9ca3af]">{t.story.words(formatNumber(chapter.wordCount))}</span>
                    </td>
                  </tr>
                )
              })
            )}
          </tbody>
        </table>
      </div>

      <p aria-live="polite" className={`mb-0 shrink-0 py-4 text-sm font-medium leading-5 ${overLimit ? 'text-[#dc2626]' : 'text-[#111827]'}`}>
        {t.story.import.selectedWords(formatNumber(selectedWords), overLimit, formatNumber(MAX_IMPORT_WORDS))}
        {selectedCount > 0 && <span className="font-normal text-[#6b7280]">{t.story.import.selectedCount(selectedCount, chapters.length)}</span>}
      </p>
    </div>
  )
}

function Notice({ children }: { children: ReactNode }) {
  return (
    <p className="mb-0 mt-3 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-5 text-amber-800 first:mt-0">
      <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
      <span>{children}</span>
    </p>
  )
}
