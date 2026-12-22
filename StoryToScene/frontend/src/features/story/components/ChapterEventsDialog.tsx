import { useEffect, useState } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { Camera, Clock, Film, MapPin, Package, RefreshCw, Sparkles, Users, X } from 'lucide-react'
import { toast } from 'sonner'
import { isApiError } from '@/lib/api'
import { storyService, type StoryEvent } from '@/services/storyService'
import type { StoryChapter } from '../lib/story-storage'
import { getT, useT } from '@/i18n'

type ChapterEventsDialogProps = {
  projectId: string
  chapter: StoryChapter | null
  onClose: () => void
  onReanalyze: (chapter: StoryChapter) => Promise<void>
}

type HookLevel = 'high' | 'medium' | 'low'
type Pacing = 'fast' | 'medium' | 'slow'

/** Nhãn lấy từ bản dịch `story.events.hook` / `story.events.pace`. */
const HOOK_CLASSES: Record<HookLevel, string> = {
  high: 'bg-red-50 text-red-700 border-red-200',
  medium: 'bg-amber-50 text-amber-700 border-amber-200',
  low: 'bg-slate-100 text-slate-600 border-slate-200',
}

const isHookLevel = (value: string | null | undefined): value is HookLevel => value === 'high' || value === 'medium' || value === 'low'
const isPacing = (value: string | null | undefined): value is Pacing => value === 'fast' || value === 'medium' || value === 'slow'

export function ChapterEventsDialog({ projectId, chapter, onClose, onReanalyze }: ChapterEventsDialogProps) {
  return (
    <Dialog.Root open={chapter !== null} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/30" />
        <Dialog.Popup className="fixed left-1/2 top-1/2 z-50 flex max-h-[calc(100dvh-24px)] w-[min(calc(100vw-24px),760px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-white font-sans shadow-[0_25px_50px_-12px_rgba(0,0,0,0.25)] outline-none max-[560px]:h-dvh max-[560px]:max-h-dvh max-[560px]:w-full max-[560px]:rounded-none">
          {chapter && (
            <ChapterEventsBody
              chapter={chapter}
              key={`${chapter.id}-${chapter.eventsAnalyzedAt ?? ''}`}
              onClose={onClose}
              onReanalyze={onReanalyze}
              projectId={projectId}
            />
          )}
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

function ChapterEventsBody({
  projectId,
  chapter,
  onClose,
  onReanalyze,
}: {
  projectId: string
  chapter: StoryChapter
  onClose: () => void
  onReanalyze: (chapter: StoryChapter) => Promise<void>
}) {
  const t = useT()
  const [events, setEvents] = useState<StoryEvent[]>([])
  const [summary, setSummary] = useState<string | null>(chapter.summary ?? null)
  const [loading, setLoading] = useState(true)
  const [reanalyzing, setReanalyzing] = useState(false)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    storyService
      .getChapterEvents(projectId, chapter.id)
      .then((res) => {
        if (cancelled) return
        setEvents(res.events)
        setSummary(res.chapter.summary ?? null)
      })
      .catch((error) => {
        if (cancelled) return
        toast.error(isApiError(error) ? error.message : getT().story.events.loadFailed)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [projectId, chapter.id, chapter.eventsAnalyzedAt])

  async function handleReanalyze() {
    setReanalyzing(true)
    try {
      await onReanalyze(chapter)
    } finally {
      setReanalyzing(false)
    }
  }

  return (
    <>
      <header className="flex shrink-0 items-start justify-between gap-4 border-b border-[#f1f5f9] px-7 py-5 max-[560px]:px-4">
        <div>
          <Dialog.Title className="m-0 text-xl font-bold leading-7 tracking-[-0.3px] text-[#111827]">
            {t.story.events.title}
          </Dialog.Title>
          <Dialog.Description className="mb-0 mt-0.5 text-xs leading-5 text-[#6b7280]">
            {chapter.label}
            {chapter.title ? `: ${chapter.title}` : ''} · {t.story.events.count(events.length)}
          </Dialog.Description>
        </div>
        <Dialog.Close
          aria-label={t.common.close}
          className="grid size-8 shrink-0 place-items-center rounded-lg text-[#9ca3af] hover:bg-gray-50 hover:text-[#4b5563] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#39b536]"
        >
          <X aria-hidden="true" className="size-5" />
        </Dialog.Close>
      </header>

      <div className="min-h-0 flex-1 overflow-y-auto px-7 py-5 max-[560px]:px-4">
        {summary && (
          <div className="mb-4 rounded-xl border border-[#d7efd5] bg-[#f3faf2] p-4">
            <p className="m-0 flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-[#198c22]">
              <Sparkles aria-hidden="true" className="size-3.5" />
              {t.story.events.summary}
            </p>
            <p className="mb-0 mt-1.5 text-sm leading-6 text-[#1f2937]">{summary}</p>
          </div>
        )}

        {loading ? (
          <p className="py-10 text-center text-sm text-[#6b7280]">{t.story.events.loading}</p>
        ) : events.length === 0 ? (
          <p className="py-10 text-center text-sm text-[#6b7280]">{t.story.events.empty}</p>
        ) : (
          <ol className="m-0 flex list-none flex-col gap-3 p-0">
            {events.map((event) => {
              const hookLevel: HookLevel = isHookLevel(event.hook_level) ? event.hook_level : 'low'
              const hook = { label: t.story.events.hook[hookLevel], className: HOOK_CLASSES[hookLevel] }
              const pacingLabel = t.story.events.pace[isPacing(event.pacing) ? event.pacing : 'medium']
              const meta = event.cinematic_meta ?? null
              const arcKey = (meta?.arc_phase ?? '') as keyof typeof t.story.events.arcPhase
              const arcLabel = arcKey && arcKey in t.story.events.arcPhase ? t.story.events.arcPhase[arcKey] : null
              const keyObjects = Array.isArray(meta?.key_objects) ? meta.key_objects : []
              return (
                <li className="rounded-xl border border-[#e5e7eb] bg-white p-4" key={event.id}>
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="grid size-6 place-items-center rounded-md bg-[#f3f4f6] text-xs font-bold text-[#111827]">
                        {event.event_order}
                      </span>
                      <span className={`inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold ${hook.className}`}>
                        {hook.label}
                      </span>
                      {arcLabel && (
                        <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                          {arcLabel}
                        </span>
                      )}
                      {meta?.emotion && (
                        <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                          {meta.emotion}
                        </span>
                      )}
                      <span className="text-xs text-[#6b7280]">{t.story.events.pacing(pacingLabel)}</span>
                    </div>
                    {event.estimated_seconds !== null && (
                      <span className="inline-flex items-center gap-1 text-xs text-[#6b7280]">
                        <Clock aria-hidden="true" className="size-3.5" />
                        ~{event.estimated_seconds}s
                      </span>
                    )}
                  </div>

                  <p className="mb-0 mt-2.5 text-sm leading-6 text-[#1f2937]">{event.description}</p>

                  {(meta?.visual_action || meta?.inner_voice_hook) && (
                    <div className="mt-2.5 grid gap-1.5 rounded-lg bg-[#f8fafc] p-3 text-xs leading-5 text-[#334155]">
                      {meta.visual_action && meta.visual_action !== event.description && (
                        <p className="m-0">
                          <span className="inline-flex items-center gap-1 font-semibold text-[#0f172a]">
                            <Film aria-hidden="true" className="size-3 text-[#39b536]" />
                            {t.story.events.visualActionLabel}:
                          </span>{' '}
                          {meta.visual_action}
                        </p>
                      )}
                      {meta.inner_voice_hook && (
                        <p className="m-0 italic text-[#475569]">
                          <span className="font-semibold not-italic text-[#0f172a]">{t.story.events.innerVoiceLabel}:</span>{' '}
                          {meta.inner_voice_hook}
                        </p>
                      )}
                    </div>
                  )}

                  {event.hook_note && (
                    <p className="mb-0 mt-1.5 text-xs text-[#6b7280]">{t.story.events.note(event.hook_note)}</p>
                  )}

                  <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-[#6b7280]">
                    {event.location_setting && (
                      <span className="inline-flex items-center gap-1">
                        <MapPin aria-hidden="true" className="size-3.5 text-[#9ca3af]" />
                        {event.location_setting}
                      </span>
                    )}
                    {meta?.suggested_shot_size && (
                      <span className="inline-flex items-center gap-1 font-medium text-[#15803d]">
                        <Camera aria-hidden="true" className="size-3.5 text-[#39b536]" />
                        {t.story.events.cameraLabel}: {meta.suggested_shot_size}
                        {meta.suggested_camera_movement ? ` · ${meta.suggested_camera_movement}` : ''}
                      </span>
                    )}
                    {event.characters.length > 0 && (
                      <span className="inline-flex items-center gap-1">
                        <Users aria-hidden="true" className="size-3.5 text-[#9ca3af]" />
                        {event.characters.join(', ')}
                      </span>
                    )}
                    {keyObjects.length > 0 && (
                      <span className="inline-flex items-center gap-1">
                        <Package aria-hidden="true" className="size-3.5 text-[#9ca3af]" />
                        {t.story.events.objectsLabel}: {keyObjects.join(', ')}
                      </span>
                    )}
                  </div>

                  {event.tags.length > 0 && (
                    <div className="mt-2.5 flex flex-wrap gap-1.5">
                      {event.tags.map((tag) => (
                        <span className="rounded-md bg-[#f3f4f6] px-2 py-0.5 text-[11px] font-medium text-[#4b5563]" key={tag}>
                          #{tag}
                        </span>
                      ))}
                    </div>
                  )}
                </li>
              )
            })}
          </ol>
        )}
      </div>

      <footer className="flex shrink-0 items-center justify-between gap-3 border-t border-[#f1f5f9] bg-[#f9fafb] px-7 py-4 max-[560px]:px-4">
        <button
          className="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-[#d1d5db] bg-white px-4 text-sm font-semibold text-[#374151] hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
          disabled={reanalyzing}
          onClick={() => void handleReanalyze()}
          type="button"
        >
          <RefreshCw aria-hidden="true" className={`size-4 ${reanalyzing ? 'animate-spin' : ''}`} />
          {reanalyzing ? t.story.events.analyzing : t.story.events.reanalyze}
        </button>
        <button
          className="min-h-10 rounded-lg bg-[#39b536] px-6 text-sm font-semibold text-white shadow-sm hover:bg-[#32a92f]"
          onClick={onClose}
          type="button"
        >
          {t.common.close}
        </button>
      </footer>
    </>
  )
}
