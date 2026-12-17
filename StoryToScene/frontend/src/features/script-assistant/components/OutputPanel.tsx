import { useState } from 'react'
import { ChevronDown, ChevronUp, FileText, PackageOpen, Pencil, Plus, Trash2 } from 'lucide-react'
import type { Project } from '@/features/Dashboard/types/project'
import { useT } from '@/i18n'
import type {
  AdaptationStrategy,
  AssistantEpisodeScript,
  OutlineEpisode,
  StoryOutline,
} from '@/services/scriptAssistantService'

type OutputTab = 'outline' | 'strategy' | 'scripts'

type OutputPanelProps = {
  project: Project
  outline: StoryOutline
  strategy: AdaptationStrategy | null
  scripts: AssistantEpisodeScript[]
  saving?: boolean
  onSaveOutline: (outline: StoryOutline) => Promise<void>
  onSaveStrategy: (strategy: AdaptationStrategy) => Promise<void>
  onSaveEpisodeScript: (episodeId: string, payload: { title: string; content: string }) => Promise<void>
  onDeleteEpisode: (episodeId: string) => Promise<void>
}

export function OutputPanel({
  project,
  outline,
  strategy,
  scripts,
  saving = false,
  onSaveOutline,
  onSaveStrategy,
  onSaveEpisodeScript,
  onDeleteEpisode,
}: OutputPanelProps) {
  const t = useT()
  const o = t.scriptAssistant.output
  const [activeTab, setActiveTab] = useState<OutputTab>('outline')
  const [editingOutline, setEditingOutline] = useState(false)
  const [editingStrategy, setEditingStrategy] = useState(false)

  const [draftLogline, setDraftLogline] = useState('')
  const [draftEpisodes, setDraftEpisodes] = useState<OutlineEpisode[]>([])

  const [draftStrategy, setDraftStrategy] = useState<AdaptationStrategy>({
    target_episode_count: 3,
    episode_min_seconds: 60,
    episode_max_seconds: 75,
    pacing: '',
    narrative_voice: '',
    retained_elements: '',
  })

  const [collapsedIds, setCollapsedIds] = useState<Set<string>>(new Set())
  const [editingEpisode, setEditingEpisode] = useState<{ id: string; title: string; content: string } | null>(null)

  const hasOutline = Boolean(outline.logline.trim() || outline.episodes.length > 0)
  const hasStrategy = Boolean(
    strategy &&
      (strategy.pacing || strategy.narrative_voice || strategy.retained_elements || strategy.target_episode_count),
  )
  const hasScripts = scripts.length > 0

  function startEditOutline() {
    setDraftLogline(outline.logline)
    setDraftEpisodes(
      outline.episodes.length > 0
        ? outline.episodes.map((ep) => ({ ...ep }))
        : [{ episode_number: 1, title: '', plot_twist: '', cliffhanger: '' }],
    )
    setEditingOutline(true)
  }

  function startEditStrategy() {
    setDraftStrategy({
      target_episode_count: strategy?.target_episode_count ?? (outline.episodes.length || 3),
      episode_min_seconds: strategy?.episode_min_seconds ?? 60,
      episode_max_seconds: strategy?.episode_max_seconds ?? 75,
      pacing: strategy?.pacing ?? '',
      narrative_voice: strategy?.narrative_voice ?? '',
      retained_elements: strategy?.retained_elements ?? '',
    })
    setEditingStrategy(true)
  }

  function handleHeaderEditClick() {
    if (activeTab === 'outline') {
      startEditOutline()
    } else if (activeTab === 'strategy') {
      startEditStrategy()
    } else if (scripts.length > 0) {
      const first = scripts[0]
      setEditingEpisode({ id: first.id, title: first.title, content: first.content })
    }
  }

  function toggleCollapse(id: string) {
    setCollapsedIds((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  const canHeaderEdit =
    (activeTab === 'outline' && hasOutline && !editingOutline) ||
    (activeTab === 'strategy' && hasStrategy && !editingStrategy) ||
    (activeTab === 'scripts' && hasScripts && !editingEpisode)

  return (
    <section aria-label={t.scriptAssistant.output.label} className="flex min-h-0 flex-1 flex-col">
      <div className="flex items-end justify-between gap-4 border-b border-[#eceef1]">
        <div aria-label={t.scriptAssistant.output.tabsLabel} className="-mb-px flex gap-10 overflow-x-auto max-[1100px]:gap-6" role="tablist">
          <TabButton active={activeTab === 'outline'} onClick={() => setActiveTab('outline')}>
            {t.scriptAssistant.output.tabs.outline}
          </TabButton>
          <TabButton active={activeTab === 'strategy'} onClick={() => setActiveTab('strategy')}>
            {t.scriptAssistant.output.tabs.strategy}
          </TabButton>
          <TabButton active={activeTab === 'scripts'} onClick={() => setActiveTab('scripts')}>
            {t.scriptAssistant.output.tabs.script}
          </TabButton>
        </div>

        <button
          className={`mb-2.5 inline-flex h-9 shrink-0 items-center gap-2 rounded-md px-4 text-[13px] font-medium transition-colors ${
            canHeaderEdit
              ? 'bg-[#ea580c] text-white shadow-sm hover:bg-[#dc4e07]'
              : 'cursor-not-allowed bg-[#f3f4f6] text-[#9ca3af]'
          }`}
          disabled={!canHeaderEdit}
          onClick={handleHeaderEditClick}
          type="button"
        >
          <FileText aria-hidden="true" className="size-4" />
          {t.scriptAssistant.output.edit}
        </button>
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto py-5" role="tabpanel">
        {activeTab === 'outline' && (
          editingOutline ? (
            <div className="space-y-4">
              <label className="block">
                <span className="text-xs font-bold text-[#374151]">{o.logline}</span>
                <textarea
                  className="mt-1.5 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm text-[#111827] outline-none focus:border-[#39b536]"
                  onChange={(e) => setDraftLogline(e.target.value)}
                  rows={2}
                  value={draftLogline}
                />
              </label>
              <div className="space-y-3">
                {draftEpisodes.map((ep, idx) => (
                  <div className="grid grid-cols-3 gap-2.5 rounded-lg border border-[#e5e7eb] bg-[#f9fafb] p-3 max-[760px]:grid-cols-1" key={idx}>
                    <input
                      className="rounded-md border border-[#d1d5db] bg-white px-2.5 py-1.5 text-sm"
                      onChange={(e) => {
                        const next = [...draftEpisodes]
                        next[idx] = { ...ep, title: e.target.value }
                        setDraftEpisodes(next)
                      }}
                      placeholder={o.episodeTitlePlaceholder(ep.episode_number)}
                      value={ep.title}
                    />
                    <input
                      className="rounded-md border border-[#d1d5db] bg-white px-2.5 py-1.5 text-sm"
                      onChange={(e) => {
                        const next = [...draftEpisodes]
                        next[idx] = { ...ep, plot_twist: e.target.value }
                        setDraftEpisodes(next)
                      }}
                      placeholder={o.twist}
                      value={ep.plot_twist ?? ''}
                    />
                    <input
                      className="rounded-md border border-[#d1d5db] bg-white px-2.5 py-1.5 text-sm"
                      onChange={(e) => {
                        const next = [...draftEpisodes]
                        next[idx] = { ...ep, cliffhanger: e.target.value }
                        setDraftEpisodes(next)
                      }}
                      placeholder={o.cliffhanger}
                      value={ep.cliffhanger ?? ''}
                    />
                  </div>
                ))}
                <button
                  className="inline-flex items-center gap-1 text-xs font-semibold text-[#39b536] hover:underline"
                  onClick={() =>
                    setDraftEpisodes([
                      ...draftEpisodes,
                      {
                        episode_number: draftEpisodes.length + 1,
                        title: '',
                        plot_twist: '',
                        cliffhanger: '',
                      },
                    ])
                  }
                  type="button"
                >
                  <Plus className="size-3.5" /> {o.addEpisode}
                </button>
              </div>
              <div className="flex justify-end gap-2">
                <button
                  className="h-9 rounded-lg border border-[#d1d5db] px-4 text-sm font-medium text-[#374151]"
                  onClick={() => setEditingOutline(false)}
                  type="button"
                >
                  {t.common.cancel}
                </button>
                <button
                  className="h-9 rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white hover:bg-[#32a92f] disabled:opacity-50"
                  disabled={saving}
                  onClick={async () => {
                    await onSaveOutline({
                      logline: draftLogline,
                      episodes: draftEpisodes.filter((ep) => ep.title.trim() !== ''),
                    })
                    setEditingOutline(false)
                  }}
                  type="button"
                >
                  {saving ? t.common.saving : o.saveOutline}
                </button>
              </div>
            </div>
          ) : !hasOutline ? (
            <EmptyOutput />
          ) : (
            <div className="space-y-4">
              {outline.logline && (
                <p className="m-0 text-[15px] leading-6 text-[#111827]">
                  <strong className="font-bold">{o.logline}:</strong> {outline.logline}
                </p>
              )}

              {outline.episodes.length > 0 && (
                <div className="overflow-hidden rounded-xl border border-[#e5e7eb]">
                  <table className="w-full border-collapse text-left text-sm leading-5">
                    <thead>
                      <tr className="border-b border-[#e5e7eb] bg-[#f9fafb] text-[#111827]">
                        <th className="w-[28%] border-r border-[#e5e7eb] px-4 py-3 font-bold">{o.episodeColumn}</th>
                        <th className="w-[36%] border-r border-[#e5e7eb] px-4 py-3 font-bold">{o.twist}</th>
                        <th className="px-4 py-3 font-bold">{o.cliffhanger}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {outline.episodes.map((ep, idx) => (
                        <tr
                          className={`border-b border-[#e5e7eb] last:border-b-0 ${idx % 2 === 1 ? 'bg-[#f1f5f9]/70' : 'bg-white'}`}
                          key={ep.id ?? ep.episode_number}
                        >
                          <td className="border-r border-[#e5e7eb] px-4 py-3 align-top font-medium text-[#111827]">
                            {o.episodeHeading(ep.episode_number, ep.title)}
                          </td>
                          <td className="border-r border-[#e5e7eb] px-4 py-3 align-top text-[#374151]">
                            {ep.plot_twist || '—'}
                          </td>
                          <td className="px-4 py-3 align-top text-[#374151]">
                            {ep.cliffhanger || '—'}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          )
        )}

        {activeTab === 'strategy' && (
          editingStrategy ? (
            <div className="space-y-3">
              <div className="grid grid-cols-3 gap-3 max-[640px]:grid-cols-1">
                <label className="text-xs font-bold text-[#374151]">
                  {o.targetEpisodes}
                  <input
                    className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                    min={1}
                    onChange={(e) => setDraftStrategy({ ...draftStrategy, target_episode_count: Number(e.target.value) || 1 })}
                    type="number"
                    value={draftStrategy.target_episode_count ?? 3}
                  />
                </label>
                <label className="text-xs font-bold text-[#374151]">
                  {o.minSeconds}
                  <input
                    className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                    min={10}
                    onChange={(e) => setDraftStrategy({ ...draftStrategy, episode_min_seconds: Number(e.target.value) || 60 })}
                    type="number"
                    value={draftStrategy.episode_min_seconds ?? 60}
                  />
                </label>
                <label className="text-xs font-bold text-[#374151]">
                  {o.maxSeconds}
                  <input
                    className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                    min={10}
                    onChange={(e) => setDraftStrategy({ ...draftStrategy, episode_max_seconds: Number(e.target.value) || 75 })}
                    type="number"
                    value={draftStrategy.episode_max_seconds ?? 75}
                  />
                </label>
              </div>
              <label className="block text-xs font-bold text-[#374151]">
                {o.pacing}
                <textarea
                  className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                  onChange={(e) => setDraftStrategy({ ...draftStrategy, pacing: e.target.value })}
                  rows={2}
                  value={draftStrategy.pacing ?? ''}
                />
              </label>
              <label className="block text-xs font-bold text-[#374151]">
                {o.narrativeVoice}
                <textarea
                  className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                  onChange={(e) => setDraftStrategy({ ...draftStrategy, narrative_voice: e.target.value })}
                  rows={2}
                  value={draftStrategy.narrative_voice ?? ''}
                />
              </label>
              <label className="block text-xs font-bold text-[#374151]">
                {o.retained}
                <textarea
                  className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                  onChange={(e) => setDraftStrategy({ ...draftStrategy, retained_elements: e.target.value })}
                  rows={2}
                  value={draftStrategy.retained_elements ?? ''}
                />
              </label>
              <div className="flex justify-end gap-2">
                <button
                  className="h-9 rounded-lg border border-[#d1d5db] px-4 text-sm font-medium text-[#374151]"
                  onClick={() => setEditingStrategy(false)}
                  type="button"
                >
                  {t.common.cancel}
                </button>
                <button
                  className="h-9 rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white hover:bg-[#32a92f] disabled:opacity-50"
                  disabled={saving}
                  onClick={async () => {
                    await onSaveStrategy(draftStrategy)
                    setEditingStrategy(false)
                  }}
                  type="button"
                >
                  {saving ? t.common.saving : o.saveStrategy}
                </button>
              </div>
            </div>
          ) : !hasStrategy || !strategy ? (
            <EmptyOutput />
          ) : (
            <ul className="m-0 list-disc space-y-3 pl-5 text-[15px] leading-6 text-[#1f2937]">
              <li>
                <strong className="font-bold text-[#111827]">{o.frameLabel}</strong>{' '}
                {o.frameSummary(
                  project.aspectRatio === '9:16',
                  strategy.episode_min_seconds ?? 60,
                  strategy.episode_max_seconds ?? 75,
                  strategy.target_episode_count ?? outline.episodes.length,
                )}
              </li>
              {strategy.pacing && (
                <li>
                  <strong className="font-bold text-[#111827]">{o.pacing}:</strong> {strategy.pacing}
                </li>
              )}
              {strategy.narrative_voice && (
                <li>
                  <strong className="font-bold text-[#111827]">{o.narrativeVoice}:</strong> {strategy.narrative_voice}
                </li>
              )}
              {strategy.retained_elements && (
                <li>
                  <strong className="font-bold text-[#111827]">{o.retained}:</strong> {strategy.retained_elements}
                </li>
              )}
            </ul>
          )
        )}

        {activeTab === 'scripts' && (
          !hasScripts ? (
            <EmptyOutput />
          ) : editingEpisode ? (
            <div className="space-y-3 rounded-xl border border-[#e5e7eb] bg-white p-4">
              <label className="block text-xs font-bold text-[#374151]">
                {o.episodeName}
                <input
                  className="mt-1 w-full rounded-lg border border-[#d1d5db] px-3 py-2 text-sm font-normal"
                  onChange={(e) => setEditingEpisode({ ...editingEpisode, title: e.target.value })}
                  value={editingEpisode.title}
                />
              </label>
              <label className="block text-xs font-bold text-[#374151]">
                {o.scriptContent}
                <textarea
                  className="mt-1 h-[340px] w-full rounded-lg border border-[#d1d5db] px-3 py-2 font-mono text-[13px] leading-6 font-normal"
                  onChange={(e) => setEditingEpisode({ ...editingEpisode, content: e.target.value })}
                  value={editingEpisode.content}
                />
              </label>
              <div className="flex justify-end gap-2">
                <button
                  className="h-9 rounded-lg border border-[#d1d5db] px-4 text-sm font-medium text-[#374151]"
                  onClick={() => setEditingEpisode(null)}
                  type="button"
                >
                  {t.common.cancel}
                </button>
                <button
                  className="h-9 rounded-lg bg-[#39b536] px-5 text-sm font-semibold text-white hover:bg-[#32a92f] disabled:opacity-50"
                  disabled={saving}
                  onClick={async () => {
                    await onSaveEpisodeScript(editingEpisode.id, {
                      title: editingEpisode.title,
                      content: editingEpisode.content,
                    })
                    setEditingEpisode(null)
                  }}
                  type="button"
                >
                  {saving ? t.common.saving : o.saveScript}
                </button>
              </div>
            </div>
          ) : (
            <div className="grid grid-cols-2 items-start gap-4 max-[1100px]:grid-cols-1">
              {scripts.map((ep) => {
                const collapsed = collapsedIds.has(ep.id)
                return (
                  <article className="overflow-hidden rounded-xl border border-[#e5e7eb] bg-white shadow-xs" key={ep.id}>
                    <header className="flex items-center justify-between gap-2 border-b border-[#f1f5f9] bg-[#f8fafc] px-4 py-2.5">
                      <h3 className="m-0 min-w-0 truncate text-sm font-bold text-[#111827]">
                        #{ep.episode} {o.episodeHeading(ep.episode, ep.title)}
                      </h3>
                      <div className="flex shrink-0 items-center gap-1.5">
                        <button
                          aria-label={collapsed ? o.expand : o.collapse}
                          className="grid size-7 place-items-center rounded-md border border-[#e5e7eb] bg-white text-[#4b5563] hover:bg-[#f3f4f6]"
                          onClick={() => toggleCollapse(ep.id)}
                          type="button"
                        >
                          {collapsed ? <ChevronDown className="size-4" /> : <ChevronUp className="size-4" />}
                        </button>
                        <button
                          aria-label={o.editEpisode(ep.episode)}
                          className="grid size-7 place-items-center rounded-md bg-[#ea580c] text-white hover:bg-[#dc4e07]"
                          onClick={() => setEditingEpisode({ id: ep.id, title: ep.title, content: ep.content })}
                          type="button"
                        >
                          <Pencil className="size-3.5" />
                        </button>
                        <button
                          aria-label={o.deleteEpisode(ep.episode)}
                          className="grid size-7 place-items-center rounded-md border border-[#fca5a5] bg-white text-[#dc2626] hover:bg-red-50"
                          onClick={() => void onDeleteEpisode(ep.id)}
                          type="button"
                        >
                          <Trash2 className="size-3.5" />
                        </button>
                      </div>
                    </header>

                    {!collapsed && (
                      <div className="space-y-2 p-4 text-[13px] leading-6 text-[#1f2937]">
                        {ep.scenes.length > 0 ? (
                          ep.scenes.map((scene) => (
                            <div className="space-y-1.5" key={scene.id}>
                              <p className="m-0 font-semibold text-[#111827]">
                                {o.sceneHeading(scene.scene_order, scene.title)}
                              </p>
                              {scene.lines.map((line) => (
                                <p className="m-0" key={line.id}>
                                  {line.line_type === 'dialogue' && line.speaker_name ? (
                                    <>
                                      <strong className="font-semibold text-[#111827]">{line.speaker_name}:</strong>{' '}
                                      {line.delivery ? <span className="text-[#6b7280]">({line.delivery}) </span> : null}
                                      {line.content}
                                    </>
                                  ) : line.line_type === 'narration' ? (
                                    <>
                                      <strong className="font-semibold text-[#198c22]">{o.narration}</strong> {line.content}
                                    </>
                                  ) : (
                                    <>△ {line.content}</>
                                  )}
                                </p>
                              ))}
                            </div>
                          ))
                        ) : (
                          <pre className="m-0 whitespace-pre-wrap font-sans">{ep.content}</pre>
                        )}
                      </div>
                    )}
                  </article>
                )
              })}
            </div>
          )
        )}
      </div>
    </section>
  )
}

function TabButton({ active, onClick, children }: { active: boolean; onClick: () => void; children: string }) {
  return (
    <button
      aria-selected={active}
      className={`shrink-0 whitespace-nowrap border-b-[3px] pb-3.5 pt-1 text-[15px] leading-6 transition-colors ${
        active ? 'border-[#ea580c] font-semibold text-[#111827]' : 'border-transparent text-[#6b7280] hover:text-[#111827]'
      }`}
      onClick={onClick}
      role="tab"
      type="button"
    >
      {children}
    </button>
  )
}

function EmptyOutput() {
  const t = useT()
  return (
    <div className="grid min-h-[260px] place-items-center py-10">
      <div className="flex flex-col items-center text-center">
        <PackageOpen aria-hidden="true" className="size-11 text-[#9ca3af]" strokeWidth={1.3} />
        <p className="m-0 mt-3 text-[13px] leading-5 text-[#9ca3af]">{t.scriptAssistant.output.emptyHint}</p>
      </div>
    </div>
  )
}
