import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { AlignJustify, BookOpen, Plus, Search, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { patchProject } from '@/features/Dashboard/lib/project-storage'
import type { Project } from '@/features/Dashboard/types/project'
import { isApiError } from '@/lib/api'
import { storyService } from '@/services/storyService'
import { normalizeStoryText, type ParsedChapter } from '../lib/chapter-parser'
import { ACCEPTED_STORY_FILES, readStoryFile, StoryFileError } from '../lib/read-story-file'
import {
  CHAPTER_PAGE_SIZES,
  defaultVolume,
  emptyStory,
  saveStory,
  type StoredStory,
  type StoryChapter,
} from '../lib/story-storage'
import { ChapterEventsDialog } from './ChapterEventsDialog'
import { ChapterTable } from './ChapterTable'
import { ConfirmDeleteDialog } from './ConfirmDeleteDialog'
import { EditChapterDialog } from './EditChapterDialog'
import { ImportStoryDialog } from './ImportStoryDialog'
import { getT, useT } from '@/i18n'

const byChapterNumber = (a: StoryChapter, b: StoryChapter) => a.index - b.index

type StoryWorkspaceProps = {
  project: Project
  /** Đọc lại dự án sau khi số chương thay đổi (cập nhật Sidebar / Tổng quan). */
  onProjectChange: () => void
}

/** Nội dung màn hình Truyện: thanh công cụ, trạng thái trống hoặc danh sách chương, modal nhập bản gốc. */
export function StoryWorkspace({ project, onProjectChange }: StoryWorkspaceProps) {
  const t = useT()
  const [story, setStory] = useState<StoredStory>(emptyStory)
  const [loading, setLoading] = useState(true)
  const [analyzing, setAnalyzing] = useState(false)
  const [dialogOpen, setDialogOpen] = useState(false)
  /** Nội dung đọc từ nút "Tải file" – điền sẵn vào modal nhưng chưa lưu. */
  const [fileText, setFileText] = useState<string | undefined>()
  const [queryInput, setQueryInput] = useState('')
  const [query, setQuery] = useState('')
  const fileInput = useRef<HTMLInputElement>(null)
  const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set())
  const [editing, setEditing] = useState<StoryChapter | null>(null)
  const [viewingEvents, setViewingEvents] = useState<StoryChapter | null>(null)
  /** Chương chờ xác nhận xóa (1 chương hoặc xóa hàng loạt). */
  const [pendingDelete, setPendingDelete] = useState<StoryChapter[] | null>(null)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState<number>(CHAPTER_PAGE_SIZES[0])
  const hasChapters = story.chapters.length > 0

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    storyService
      .getStory(project.id)
      .then((data) => {
        if (cancelled) return
        const next: StoredStory = {
          source: data.source,
          sourceSavedAt: data.source_saved_at,
          chapters: data.chapters,
          importedAt: data.imported_at,
        }
        setStory(next)
        saveStory(project.id, next)
      })
      .catch((error) => {
        if (cancelled) return
        toast.error(isApiError(error) ? error.message : getT().story.workspace.loadFailed)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [project.id])

  const visibleChapters = useMemo(() => {
    const keyword = normalizeStoryText(query).trim().toLocaleLowerCase('vi')
    const sorted = [...story.chapters].sort(byChapterNumber)
    if (!keyword) return sorted
    return sorted.filter((chapter) => `${chapter.label} ${chapter.title}`.toLocaleLowerCase('vi').includes(keyword))
  }, [query, story.chapters])

  const pageCount = Math.max(1, Math.ceil(visibleChapters.length / pageSize))
  const currentPage = Math.min(page, pageCount)
  const pageRows = visibleChapters.slice((currentPage - 1) * pageSize, currentPage * pageSize)
  // Chỉ tính các chương còn tồn tại (đã xóa thì bỏ khỏi lựa chọn)
  const selectedChapters = story.chapters.filter((chapter) => selectedIds.has(chapter.id))

  function syncLocal(next: StoredStory, chapterCountChanged: boolean) {
    setStory(next)
    saveStory(project.id, next)
    if (chapterCountChanged) {
      patchProject(project.id, { chapterCount: next.chapters.length })
      onProjectChange()
    }
  }

  function toggleSelection(ids: string[], checked: boolean) {
    setSelectedIds((current) => {
      const next = new Set(current)
      ids.forEach((id) => (checked ? next.add(id) : next.delete(id)))
      return next
    })
  }

  async function saveChapter(updated: StoryChapter): Promise<boolean> {
    try {
      const saved = await storyService.updateChapter(project.id, updated.id, {
        index: updated.index,
        volume: updated.volume,
        title: updated.title,
        content: updated.content,
      })
      const next: StoredStory = {
        ...story,
        chapters: story.chapters.map((chapter) => (chapter.id === updated.id ? saved : chapter)),
      }
      syncLocal(next, false)
      setEditing(null)
      toast.success(t.story.workspace.saved(saved.label))
      return true
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.workspace.chapterSaveFailed)
      return false
    }
  }

  async function deleteChapters(targets: StoryChapter[]) {
    const ids = new Set(targets.map((chapter) => chapter.id))
    setPendingDelete(null)
    try {
      if (targets.length === 1) {
        await storyService.deleteChapter(project.id, targets[0].id)
      } else {
        await storyService.bulkDeleteChapters(
          project.id,
          targets.map((chapter) => chapter.id),
        )
      }
      const next: StoredStory = {
        ...story,
        chapters: story.chapters.filter((chapter) => !ids.has(chapter.id)),
      }
      syncLocal(next, true)
      setSelectedIds((current) => new Set([...current].filter((id) => !ids.has(id))))
      toast.success(targets.length === 1 ? t.story.workspace.deletedOne(targets[0].label) : t.story.workspace.deletedMany(targets.length))
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.workspace.deleteFailed)
    }
  }

  function openDialog(text?: string) {
    setFileText(text)
    setDialogOpen(true)
  }

  async function handleFile(file: File | undefined) {
    if (!file) return
    try {
      const content = await readStoryFile(file)
      if (!content.trim()) throw new StoryFileError(t.story.file.empty)
      openDialog(content)
    } catch (error) {
      toast.error(error instanceof StoryFileError ? error.message : t.story.file.readFailed)
    } finally {
      if (fileInput.current) fileInput.current.value = ''
    }
  }

  async function saveSource(source: string): Promise<boolean> {
    try {
      const saved = await storyService.saveSource(project.id, {
        source,
        source_type: 'text',
      })
      const next: StoredStory = {
        ...story,
        source: saved.source,
        sourceSavedAt: saved.source_saved_at,
      }
      syncLocal(next, false)
      return true
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.workspace.sourceSaveFailed)
      return false
    }
  }

  async function confirmImport(source: string, chapters: ParsedChapter[]): Promise<boolean> {
    try {
      const result = await storyService.importChapters(project.id, {
        source,
        chapters: chapters.map((chapter) => ({
          index: chapter.index,
          volume: defaultVolume(),
          title: chapter.title,
          content: chapter.content,
        })),
      })
      const next: StoredStory = {
        source,
        sourceSavedAt: story.sourceSavedAt ?? new Date().toISOString(),
        chapters: result.chapters,
        importedAt: result.imported_at,
      }
      syncLocal(next, true)
      setSelectedIds(new Set())
      setPage(1)
      setDialogOpen(false)
      toast.success(t.story.workspace.imported(result.chapters.length))
      return true
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.workspace.chaptersSaveFailed)
      return false
    }
  }

  async function analyzeChapters(targets?: StoryChapter[]) {
    if (!hasChapters || analyzing) return
    setAnalyzing(true)
    const ids = targets?.map((chapter) => chapter.id)
    try {
      const updatedChapters = await storyService.analyzeEvents(project.id, ids)
      const next: StoredStory = { ...story, chapters: updatedChapters }
      syncLocal(next, false)
      if (viewingEvents) {
        const refreshed = updatedChapters.find((chapter) => chapter.id === viewingEvents.id)
        if (refreshed) setViewingEvents(refreshed)
      }
      const count = targets?.length ?? updatedChapters.length
      toast.success(t.story.workspace.analyzed(count))
    } catch (error) {
      toast.error(isApiError(error) ? error.message : t.story.workspace.analyzeFailed)
    } finally {
      setAnalyzing(false)
    }
  }

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setQuery(queryInput)
    setPage(1)
  }

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5">
          <button
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-[#39b536] px-3.5 text-[13px] font-medium text-white shadow-sm hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]"
            onClick={() => openDialog()}
            type="button"
          >
            <Plus aria-hidden="true" className="size-4" />
            {t.story.workspace.importSource}
          </button>
          <button
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-[#eaf7e9] px-3.5 text-[13px] font-medium text-[#39b536] hover:bg-[#dcf2da] disabled:cursor-not-allowed disabled:opacity-60"
            disabled={selectedChapters.length === 0}
            onClick={() => setPendingDelete(selectedChapters)}
            title={selectedChapters.length === 0 ? t.story.workspace.bulkDeleteHint : undefined}
            type="button"
          >
            <Trash2 aria-hidden="true" className="size-4" />
            {t.story.workspace.bulkDelete}
            {selectedChapters.length > 0 && <span className="rounded-full bg-white px-1.5 text-[11px] font-semibold">{selectedChapters.length}</span>}
          </button>
          <button
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-[#f3f4f6] px-3.5 text-[13px] font-medium text-[#374151] hover:bg-[#e5e7eb] disabled:cursor-not-allowed disabled:opacity-60"
            disabled={!hasChapters || analyzing}
            onClick={() => void analyzeChapters(selectedChapters.length > 0 ? selectedChapters : undefined)}
            title={!hasChapters ? t.story.workspace.analyzeNeedsChapters : selectedChapters.length > 0 ? t.story.workspace.analyzeSelected(selectedChapters.length) : t.story.workspace.analyzeAll}
            type="button"
          >
            <AlignJustify aria-hidden="true" className="size-4" />
            {analyzing
              ? t.story.workspace.analyzing
              : selectedChapters.length > 0
                ? t.story.workspace.analyzeCount(selectedChapters.length)
                : t.story.workspace.analyzeEvents}
          </button>
        </div>

        <form className="flex items-center gap-2 max-[560px]:w-full" onSubmit={submitSearch} role="search">
          <input
            aria-label={t.story.workspace.searchLabel}
            className="h-9 w-[230px] rounded-lg border border-[#e5e7eb] bg-white px-3 text-[13px] text-[#1f2937] outline-none placeholder:text-[#9ca3af] focus:border-[#39b536] focus:ring-2 focus:ring-[#39b536]/15 disabled:bg-[#f9fafb] max-[560px]:min-w-0 max-[560px]:flex-1"
            disabled={!hasChapters}
            onChange={(event) => {
              setQueryInput(event.target.value)
              if (!event.target.value) setQuery('')
            }}
            placeholder={t.story.workspace.searchPlaceholder}
            type="search"
            value={queryInput}
          />
          <button
            className="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg bg-[#39b536] px-3.5 text-[13px] font-medium text-white shadow-sm hover:bg-[#32a92f] disabled:cursor-not-allowed disabled:opacity-60 max-[420px]:w-9 max-[420px]:justify-center max-[420px]:px-0"
            disabled={!hasChapters}
            type="submit"
          >
            <Search aria-hidden="true" className="size-4" />
            <span className="max-[420px]:sr-only">{t.story.workspace.search}</span>
          </button>
        </form>
      </div>

      {loading ? (
        <div className="mt-5 rounded-xl border border-[#e5e7eb] bg-white px-5 py-12 text-center text-sm text-[#6b7280]" role="status">
          {t.story.workspace.loading}
        </div>
      ) : hasChapters ? (
        visibleChapters.length === 0 ? (
          <p className="mt-5 rounded-xl border border-[#e5e7eb] bg-white px-5 py-10 text-center text-sm text-[#6b7280]">
            {t.story.workspace.noMatch(query)}
          </p>
        ) : (
          <ChapterTable
            filteredIds={visibleChapters.map((chapter) => chapter.id)}
            onDelete={(chapter) => setPendingDelete([chapter])}
            onEdit={setEditing}
            onPageChange={setPage}
            onPageSizeChange={(size) => {
              setPageSize(size)
              setPage(1)
            }}
            onToggle={toggleSelection}
            onViewEvents={setViewingEvents}
            page={currentPage}
            pageSize={pageSize}
            rows={pageRows}
            selectedIds={selectedIds}
            total={visibleChapters.length}
          />
        )
      ) : (
        <section aria-labelledby="story-empty-title" className="grid min-h-[440px] place-items-center px-4 text-center">
          <div className="flex max-w-[420px] flex-col items-center">
            <span className="grid size-12 place-items-center rounded-xl border border-[#d7efd5] bg-[#f3faf2] text-[#39b536]">
              <BookOpen aria-hidden="true" className="size-6" strokeWidth={1.75} />
            </span>
            <h2 id="story-empty-title" className="mb-0 mt-4 text-base font-bold leading-6 text-[#111827]">
              {t.story.workspace.emptyTitle}
            </h2>
            <p className="mb-0 mt-1.5 text-[13px] leading-[22px] text-[#4b5563]">
              {t.story.workspace.emptyBody}
            </p>
            <div className="mt-5 flex gap-2.5">
              <button
                className="min-h-10 rounded-lg bg-[#39b536] px-5 text-[13px] font-medium text-white shadow-sm hover:bg-[#32a92f] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#198c22]"
                onClick={() => openDialog()}
                type="button"
              >
                {t.story.workspace.paste}
              </button>
              <button
                className="min-h-10 rounded-lg border border-[#d1d5db] bg-white px-6 text-[13px] font-medium text-[#111827] hover:bg-gray-50"
                onClick={() => fileInput.current?.click()}
                type="button"
              >
                {t.story.workspace.upload}
              </button>
            </div>
            <p className="mb-0 mt-3 text-[11px] leading-4 text-[#9ca3af]">{t.story.workspace.fileHint}</p>
          </div>
        </section>
      )}

      <input
        accept={ACCEPTED_STORY_FILES}
        aria-hidden="true"
        className="hidden"
        onChange={(event) => void handleFile(event.target.files?.[0])}
        ref={fileInput}
        tabIndex={-1}
        type="file"
      />

      <EditChapterDialog
        chapter={editing}
        onClose={() => setEditing(null)}
        onSave={saveChapter}
        otherChapters={editing ? story.chapters.filter((chapter) => chapter.id !== editing.id) : []}
      />

      <ChapterEventsDialog
        chapter={viewingEvents}
        onClose={() => setViewingEvents(null)}
        onReanalyze={(chapter) => analyzeChapters([chapter])}
        projectId={project.id}
      />

      <ConfirmDeleteDialog
        confirmLabel={pendingDelete && pendingDelete.length > 1 ? t.story.workspace.deleteMany(pendingDelete.length) : t.story.workspace.deleteOne}
        description={
          pendingDelete?.length === 1
            ? t.story.workspace.deleteOneBody(`${pendingDelete[0].label}${pendingDelete[0].title ? `: ${pendingDelete[0].title}` : ''}`)
            : t.story.workspace.deleteManyBody(pendingDelete?.length ?? 0)
        }
        onCancel={() => setPendingDelete(null)}
        onConfirm={() => pendingDelete && void deleteChapters(pendingDelete)}
        open={pendingDelete !== null}
        title={pendingDelete && pendingDelete.length > 1 ? t.story.workspace.deleteManyTitle : t.story.workspace.deleteOneTitle}
      />

      <ImportStoryDialog
        existingChapterCount={story.chapters.length}
        initialText={fileText}
        onClose={() => setDialogOpen(false)}
        onConfirm={confirmImport}
        onContextSaved={onProjectChange}
        onSaveSource={saveSource}
        open={dialogOpen}
        projectId={project.id}
        savedSource={story.source}
      />
    </>
  )
}
