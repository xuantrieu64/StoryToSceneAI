import { useCallback, useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  Check,
  ChevronLeft,
  ChevronRight,
  Copy,
  GripVertical,
  Lock,
  Mic,
  Pencil,
  Plus,
  RefreshCw,
  RotateCw,
  Search,
  Trash2,
  Unlock,
  X,
} from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import {
  bulkAdminVoiceAction,
  deleteAdminVoice,
  fetchAdminVoices,
  fetchAdminVoiceStats,
  reorderAdminVoices,
  syncResonaVoices,
  toggleAdminVoice,
  voiceKeys,
  type AdminVoice,
  type VoiceGender,
  type VoiceProvider,
  type VoiceStatusFilter,
} from '@/features/admin/api/voices-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Skeleton } from '@/features/admin/components/ui'
import {
  VoiceGenderBadge,
  VoiceLanguageBadge,
  VoiceProviderBadge,
  VoiceStatusBadge,
} from '@/features/admin/components/voices/VoiceBadges'
import { VoiceFormDialog } from '@/features/admin/components/voices/VoiceFormDialog'
import { VoiceKpiCards } from '@/features/admin/components/voices/VoiceKpiCards'
import { VoiceWaveformPlayer } from '@/features/admin/components/voices/VoiceWaveformPlayer'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { formatNumber, useT } from '@/i18n'
import { cn } from '@/lib/utils'

const PER_PAGE = 15

function buildPageNumbers(current: number, last: number): (number | 'ellipsis')[] {
  if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1)
  const pages: (number | 'ellipsis')[] = [1]
  if (current > 3) pages.push('ellipsis')
  const start = Math.max(2, current - 1)
  const end = Math.min(last - 1, current + 1)
  for (let p = start; p <= end; p++) pages.push(p)
  if (current < last - 2) pages.push('ellipsis')
  pages.push(last)
  return pages
}

function AdminVoices() {
  const t = useT()
  const v = t.admin.voices
  const queryClient = useQueryClient()
  const [searchParams, setSearchParams] = useSearchParams()

  const q = searchParams.get('q') ?? ''
  const gender = (['female', 'male', 'neutral'].includes(searchParams.get('gender') ?? '') ? searchParams.get('gender') : '') as '' | VoiceGender
  const language = searchParams.get('language') ?? ''
  const provider = (['resona', 'elevenlabs', 'custom'].includes(searchParams.get('provider') ?? '') ? searchParams.get('provider') : '') as '' | VoiceProvider
  const status = (['active', 'inactive'].includes(searchParams.get('status') ?? '') ? searchParams.get('status') : '') as VoiceStatusFilter
  const page = Math.max(1, Number(searchParams.get('page')) || 1)

  const [searchDraft, setSearchDraft] = useState(q)
  const [selectedIds, setSelectedIds] = useState<number[]>([])
  const [playingVoiceId, setPlayingVoiceId] = useState<number | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)
  const [reorderMode, setReorderMode] = useState(false)
  const [draggedId, setDraggedId] = useState<number | null>(null)
  const [formState, setFormState] = useState<{ open: false } | { open: true; voice: AdminVoice | null }>({ open: false })
  const [toDelete, setToDelete] = useState<AdminVoice | null>(null)

  const updateParams = useCallback(
    (next: Record<string, string | undefined>, replace = false) => {
      setSelectedIds([])
      setSearchParams(
        (prev) => {
          const merged = new URLSearchParams(prev)
          for (const [key, value] of Object.entries(next)) {
            if (value) merged.set(key, value)
            else merged.delete(key)
          }
          return merged
        },
        { replace },
      )
    },
    [setSearchParams],
  )

  useEffect(() => {
    const trimmed = searchDraft.trim()
    if (trimmed === q) return
    const timer = window.setTimeout(() => {
      updateParams({ q: trimmed || undefined, page: undefined }, true)
    }, 300)
    return () => window.clearTimeout(timer)
  }, [searchDraft, q, updateParams])

  const listParams = useMemo(
    () =>
      reorderMode
        ? { per_page: 100, page: 1 }
        : {
            q: q || undefined,
            gender: gender || undefined,
            language: language || undefined,
            provider: provider || undefined,
            status: status || undefined,
            per_page: PER_PAGE,
            page,
          },
    [reorderMode, q, gender, language, provider, status, page],
  )

  const statsQuery = useQuery({
    queryKey: voiceKeys.stats,
    queryFn: fetchAdminVoiceStats,
  })

  const voicesQuery = useQuery({
    queryKey: voiceKeys.list(listParams),
    queryFn: () => fetchAdminVoices(listParams),
    placeholderData: keepPreviousData,
  })

  const rows = voicesQuery.data?.data ?? []
  const meta = voicesQuery.data?.meta

  const invalidateAll = () => {
    queryClient.invalidateQueries({ queryKey: voiceKeys.all })
  }

  const toggleMutation = useMutation({
    mutationFn: (voice: AdminVoice) => toggleAdminVoice(voice.id, !voice.is_active),
    onSuccess: (saved) => {
      invalidateAll()
      toast.success(saved.is_active ? v.toast.activated(saved.label) : v.toast.deactivated(saved.label))
    },
    onError: (err) => toast.error(apiErrorMessage(err, v.toast.actionFailed)),
  })

  const deleteMutation = useMutation({
    mutationFn: (voice: AdminVoice) => deleteAdminVoice(voice.id),
    onSuccess: (_, voice) => {
      invalidateAll()
      toast.success(v.toast.deleted(voice.label))
      setToDelete(null)
    },
    onError: (err) => toast.error(apiErrorMessage(err, v.toast.actionFailed)),
  })

  const reorderMutation = useMutation({
    mutationFn: (orderedIds: number[]) => reorderAdminVoices(orderedIds),
    onSuccess: () => {
      invalidateAll()
      toast.success(v.toast.reordered)
    },
    onError: (err) => toast.error(apiErrorMessage(err, v.toast.actionFailed)),
  })

  const bulkMutation = useMutation({
    mutationFn: (action: 'activate' | 'deactivate' | 'delete') => bulkAdminVoiceAction(selectedIds, action),
    onSuccess: (res) => {
      invalidateAll()
      setSelectedIds([])
      toast.success(v.bulk.done(res.affected, res.skipped))
    },
    onError: (err) => toast.error(apiErrorMessage(err, v.bulk.failed)),
  })

  const syncMutation = useMutation({
    mutationFn: () => syncResonaVoices(),
    onSuccess: (res) => {
      invalidateAll()
      toast.success(v.syncedToast(res.synced))
    },
    onError: (err) => toast.error(apiErrorMessage(err, v.toast.actionFailed)),
  })

  const handleCopyVoiceId = async (voice: AdminVoice) => {
    await navigator.clipboard.writeText(voice.provider_voice_id).catch(() => undefined)
    setCopiedId(voice.id)
    toast.success(v.table.copiedVoiceId)
    window.setTimeout(() => setCopiedId(null), 1500)
  }

  const moveOrder = (fromIdx: number, toIdx: number) => {
    if (toIdx < 0 || toIdx >= rows.length || fromIdx === toIdx) return
    const next = [...rows]
    const [moved] = next.splice(fromIdx, 1)
    next.splice(toIdx, 0, moved)
    reorderMutation.mutate(next.map((item) => item.id))
  }

  const allSelected = rows.length > 0 && rows.every((item) => selectedIds.includes(item.id))
  const toggleSelectAll = () => {
    setSelectedIds(allSelected ? [] : rows.map((item) => item.id))
  }
  const toggleRow = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]))
  }

  const hasFilters = Boolean(q || gender || language || provider || status)
  const fromIdx = meta && meta.total > 0 ? (meta.current_page - 1) * PER_PAGE + 1 : 0
  const toIdx = meta ? Math.min(meta.current_page * PER_PAGE, meta.total) : 0

  const genderPills: { value: '' | VoiceGender; label: string; dot?: string }[] = [
    { value: '', label: v.filters.allGenders },
    { value: 'female', label: v.genders.female, dot: 'bg-pink-500' },
    { value: 'male', label: v.genders.male, dot: 'bg-sky-500' },
    { value: 'neutral', label: v.genders.neutral, dot: 'bg-amber-500' },
  ]

  const headerActions = (
    <div className="flex flex-wrap items-center gap-2.5">
      {statsQuery.data?.resona_configured && (
        <button
          type="button"
          disabled={syncMutation.isPending}
          onClick={() => syncMutation.mutate()}
          className="inline-flex h-10 items-center gap-2 rounded-xl border border-admin-border bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:bg-slate-50 disabled:opacity-50"
        >
          <RefreshCw aria-hidden="true" className={cn('size-4', syncMutation.isPending && 'animate-spin')} />
          {syncMutation.isPending ? v.syncing : v.syncResona}
        </button>
      )}
      <button
        type="button"
        onClick={() => setFormState({ open: true, voice: null })}
        className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground shadow-sm transition hover:bg-admin-primary-hover"
      >
        <Plus aria-hidden="true" className="size-4" />
        {v.addVoice}
      </button>
    </div>
  )

  return (
    <AdminPage title={v.title} description={v.description} actions={headerActions}>
      {/* 3 KPI Summary Cards */}
      <VoiceKpiCards stats={statsQuery.data} loading={statsQuery.isPending} />

      {/* Filter Toolbar */}
      <div className="mt-4 flex flex-col gap-3 rounded-2xl bg-admin-card p-3.5 ring-1 ring-admin-border xl:flex-row xl:items-center xl:justify-between">
        <div className="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
          <div role="search" className="relative flex-1 sm:max-w-xs">
            <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input
              type="search"
              disabled={reorderMode}
              value={searchDraft}
              onChange={(e) => setSearchDraft(e.target.value)}
              placeholder={v.filters.searchPlaceholder}
              aria-label={v.filters.searchLabel}
              className="h-9 w-full rounded-xl border border-admin-border bg-white pr-8 pl-9 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 disabled:bg-slate-50 [&::-webkit-search-cancel-button]:hidden"
            />
            {searchDraft && !reorderMode && (
              <button
                type="button"
                aria-label={t.admin.ui.clearSearch}
                onClick={() => {
                  setSearchDraft('')
                  updateParams({ q: undefined, page: undefined }, true)
                }}
                className="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              >
                <X aria-hidden="true" className="size-3.5" />
              </button>
            )}
          </div>

          <select
            aria-label={v.form.providerLabel}
            disabled={reorderMode}
            value={provider}
            onChange={(e) => updateParams({ provider: e.target.value || undefined, page: undefined })}
            className="h-9 rounded-xl border border-admin-border bg-white px-2.5 text-xs font-medium text-slate-700 outline-none focus:border-admin-primary disabled:bg-slate-50"
          >
            <option value="">{v.filters.allProviders}</option>
            <option value="resona">{v.providers.resona}</option>
            <option value="elevenlabs">{v.providers.elevenlabs}</option>
            <option value="custom">{v.providers.custom}</option>
          </select>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {/* Gender pills */}
          <div className="flex flex-wrap items-center gap-1">
            {genderPills.map((pill) => {
              const active = gender === pill.value
              return (
                <button
                  key={pill.value || 'all'}
                  type="button"
                  disabled={reorderMode}
                  onClick={() => updateParams({ gender: pill.value || undefined, page: undefined })}
                  className={cn(
                    'inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium transition-colors disabled:opacity-50',
                    active
                      ? 'bg-admin-primary-light font-semibold text-admin-primary-strong ring-1 ring-admin-primary-border'
                      : 'text-slate-600 hover:bg-slate-100',
                  )}
                >
                  {pill.dot && <span aria-hidden="true" className={cn('size-2 rounded-full', pill.dot)} />}
                  {pill.label}
                </button>
              )
            })}
          </div>

          {/* Language select */}
          <select
            aria-label={v.form.languageLabel}
            disabled={reorderMode}
            value={language}
            onChange={(e) => updateParams({ language: e.target.value || undefined, page: undefined })}
            className="h-8 rounded-lg border border-admin-border bg-white px-2 text-xs font-medium text-slate-700 outline-none focus:border-admin-primary disabled:bg-slate-50"
          >
            <option value="">{v.filters.allLanguages}</option>
            {(statsQuery.data?.languages ?? ['vi', 'en']).map((lang) => (
              <option key={lang} value={lang}>
                {lang.toUpperCase()}
              </option>
            ))}
          </select>

          {/* Status select */}
          <select
            aria-label={v.form.statusLabel}
            disabled={reorderMode}
            value={status}
            onChange={(e) => updateParams({ status: e.target.value || undefined, page: undefined })}
            className="h-8 rounded-lg border border-admin-border bg-white px-2 text-xs font-medium text-slate-700 outline-none focus:border-admin-primary disabled:bg-slate-50"
          >
            <option value="">{v.filters.allStatuses}</option>
            <option value="active">{v.filters.statusActive}</option>
            <option value="inactive">{v.filters.statusInactive}</option>
          </select>

          {/* Reorder mode toggle */}
          <button
            type="button"
            onClick={() => {
              setSelectedIds([])
              setReorderMode((prev) => !prev)
            }}
            aria-pressed={reorderMode}
            className={cn(
              'inline-flex h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold transition ring-1',
              reorderMode
                ? 'bg-admin-primary text-white ring-admin-primary'
                : 'bg-white text-slate-700 ring-admin-border hover:bg-slate-50',
            )}
          >
            <ArrowUpDown aria-hidden="true" className="size-3.5" />
            {reorderMode ? v.filters.doneReordering : v.filters.reorderMode}
          </button>
        </div>
      </div>

      {reorderMode && (
        <p className="mt-3 flex items-center gap-2 rounded-xl bg-admin-primary-light/70 px-3.5 py-2.5 text-xs font-medium text-admin-primary-strong ring-1 ring-admin-primary-soft">
          <GripVertical aria-hidden="true" className="size-4 shrink-0" />
          {v.filters.reorderHint}
        </p>
      )}

      {/* Bulk Action Bar */}
      {selectedIds.length > 0 && !reorderMode && (
        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-900 px-4 py-2.5 text-white shadow-sm">
          <span className="text-xs font-semibold">{v.bulk.selected(selectedIds.length)}</span>
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              disabled={bulkMutation.isPending}
              onClick={() => bulkMutation.mutate('activate')}
              className="h-8 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
            >
              {v.bulk.activate}
            </button>
            <button
              type="button"
              disabled={bulkMutation.isPending}
              onClick={() => bulkMutation.mutate('deactivate')}
              className="h-8 rounded-lg bg-amber-500 px-3 text-xs font-semibold text-white hover:bg-amber-600"
            >
              {v.bulk.deactivate}
            </button>
            <button
              type="button"
              disabled={bulkMutation.isPending}
              onClick={() => bulkMutation.mutate('delete')}
              className="h-8 rounded-lg bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700"
            >
              {v.bulk.delete}
            </button>
            <button type="button" onClick={() => setSelectedIds([])} className="h-8 rounded-lg px-2.5 text-xs text-slate-300 hover:text-white">
              {v.bulk.clear}
            </button>
          </div>
        </div>
      )}

      {/* Main List Container */}
      <div className={cn('mt-4 overflow-hidden rounded-2xl bg-admin-card ring-1 ring-admin-border', voicesQuery.isPlaceholderData && 'opacity-70')}>
        {voicesQuery.isPending ? (
          <div className="space-y-3 p-5">
            {Array.from({ length: 5 }, (_, i) => (
              <Skeleton key={i} className="h-14 w-full rounded-xl" />
            ))}
          </div>
        ) : voicesQuery.isError ? (
          <div className="flex flex-col items-center px-6 py-12 text-center">
            <span className="grid size-11 place-items-center rounded-xl bg-rose-50 text-rose-600">
              <AlertTriangle aria-hidden="true" className="size-5" />
            </span>
            <p className="mt-3 text-sm font-semibold text-admin-fg">{v.table.loadFailed}</p>
            <p className="mt-1 text-xs text-admin-muted">{apiErrorMessage(voicesQuery.error)}</p>
            <button
              type="button"
              onClick={() => voicesQuery.refetch()}
              className="mt-4 inline-flex h-9 items-center gap-1.5 rounded-xl border border-admin-border bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <RotateCw aria-hidden="true" className={cn('size-3.5', voicesQuery.isFetching && 'animate-spin')} />
              {t.common.retry}
            </button>
          </div>
        ) : rows.length === 0 ? (
          <div className="flex flex-col items-center px-6 py-14 text-center">
            <span className="grid size-12 place-items-center rounded-2xl bg-slate-100 text-admin-muted">
              <Mic aria-hidden="true" className="size-6" />
            </span>
            <p className="mt-3 text-sm font-semibold text-admin-fg">
              {hasFilters ? v.table.noMatchTitle : v.table.emptyTitle}
            </p>
            <p className="mt-1 max-w-sm text-xs text-admin-muted">
              {hasFilters ? v.table.noMatchBody : v.table.emptyBody}
            </p>
            {hasFilters ? (
              <button
                type="button"
                onClick={() => {
                  setSearchDraft('')
                  setSearchParams(new URLSearchParams(), { replace: true })
                }}
                className="mt-4 text-xs font-semibold text-admin-primary-strong hover:underline"
              >
                {v.filters.clearFilters}
              </button>
            ) : (
              <button
                type="button"
                onClick={() => setFormState({ open: true, voice: null })}
                className="mt-4 inline-flex h-9 items-center gap-1.5 rounded-xl bg-admin-primary px-3.5 text-xs font-semibold text-white hover:bg-admin-primary-hover"
              >
                <Plus aria-hidden="true" className="size-4" /> {v.addVoice}
              </button>
            )}
          </div>
        ) : (
          <>
            {/* Desktop Table */}
            <div className="hidden overflow-x-auto lg:block">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-admin-border bg-admin-bg/80 text-xs font-semibold text-admin-muted">
                  <tr>
                    <th scope="col" className="w-14 px-4 py-3.5">
                      {!reorderMode && (
                        <input
                          type="checkbox"
                          checked={allSelected}
                          onChange={toggleSelectAll}
                          aria-label={v.table.selectAll}
                          className="size-4 rounded border-slate-300 text-admin-primary focus:ring-admin-primary/40"
                        />
                      )}
                    </th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colVoice}</th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colGender}</th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colLanguage}</th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colVoiceId}</th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colPreview}</th>
                    <th scope="col" className="px-4 py-3.5">{v.table.colStatus}</th>
                    <th scope="col" className="px-4 py-3.5 text-right">{v.table.colActions}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rows.map((voice, idx) => {
                    const checked = selectedIds.includes(voice.id)
                    return (
                      <tr
                        key={voice.id}
                        draggable={reorderMode}
                        onDragStart={() => setDraggedId(voice.id)}
                        onDragOver={(e) => {
                          if (reorderMode) e.preventDefault()
                        }}
                        onDrop={() => {
                          if (!reorderMode || draggedId === null || draggedId === voice.id) return
                          const from = rows.findIndex((r) => r.id === draggedId)
                          setDraggedId(null)
                          if (from !== -1) moveOrder(from, idx)
                        }}
                        className={cn(
                          'transition-colors hover:bg-slate-50/70',
                          checked && 'bg-admin-primary-light/30',
                          reorderMode && 'cursor-grab active:cursor-grabbing',
                        )}
                      >
                        <td className="px-4 py-3.5">
                          <div className="flex items-center gap-2">
                            {reorderMode ? (
                              <span className="text-slate-400">
                                <GripVertical aria-hidden="true" className="size-4" />
                              </span>
                            ) : (
                              <input
                                type="checkbox"
                                checked={checked}
                                onChange={() => toggleRow(voice.id)}
                                aria-label={v.table.selectRow(voice.label)}
                                className="size-4 rounded border-slate-300 text-admin-primary focus:ring-admin-primary/40"
                              />
                            )}
                            <span className="text-2xs font-semibold text-slate-400 tabular-nums">#{voice.sort_order}</span>
                          </div>
                        </td>

                        <td className="max-w-[230px] px-4 py-3.5">
                          <div className="flex items-center gap-2">
                            <span className="truncate font-semibold text-admin-fg">{voice.label}</span>
                            <VoiceProviderBadge provider={voice.provider} />
                          </div>
                          {voice.description ? (
                            <p className="mt-0.5 truncate text-xs text-admin-muted">{voice.description}</p>
                          ) : voice.usage_count > 0 ? (
                            <p className="mt-0.5 text-2xs text-slate-400">{v.table.inUseHint(voice.usage_count)}</p>
                          ) : null}
                        </td>

                        <td className="px-4 py-3.5">
                          <VoiceGenderBadge gender={voice.gender} />
                        </td>

                        <td className="px-4 py-3.5">
                          <VoiceLanguageBadge language={voice.language} />
                        </td>

                        <td className="px-4 py-3.5">
                          <button
                            type="button"
                            onClick={() => handleCopyVoiceId(voice)}
                            title={v.table.copyVoiceId}
                            className="inline-flex max-w-[165px] items-center gap-1.5 rounded-lg border border-admin-border bg-slate-50 px-2.5 py-1 font-mono text-xs text-slate-700 transition hover:bg-slate-100"
                          >
                            <span className="truncate">{voice.provider_voice_id}</span>
                            {copiedId === voice.id ? (
                              <Check aria-hidden="true" className="size-3.5 shrink-0 text-emerald-600" />
                            ) : (
                              <Copy aria-hidden="true" className="size-3.5 shrink-0 text-slate-400" />
                            )}
                          </button>
                        </td>

                        <td className="px-4 py-3.5">
                          <VoiceWaveformPlayer
                            url={voice.preview_url}
                            playing={playingVoiceId === voice.id}
                            onPlayToggle={(next) => setPlayingVoiceId(next ? voice.id : null)}
                          />
                        </td>

                        <td className="px-4 py-3.5">
                          <VoiceStatusBadge
                            active={voice.is_active}
                            disabled={toggleMutation.isPending}
                            onClick={() => toggleMutation.mutate(voice)}
                          />
                        </td>

                        <td className="px-4 py-3.5">
                          {reorderMode ? (
                            <div className="flex items-center justify-end gap-1">
                              <button
                                type="button"
                                disabled={idx === 0 || reorderMutation.isPending}
                                onClick={() => moveOrder(idx, idx - 1)}
                                aria-label={v.table.moveUp}
                                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 hover:bg-slate-50 disabled:opacity-35"
                              >
                                <ArrowUp aria-hidden="true" className="size-3.5" />
                              </button>
                              <button
                                type="button"
                                disabled={idx === rows.length - 1 || reorderMutation.isPending}
                                onClick={() => moveOrder(idx, idx + 1)}
                                aria-label={v.table.moveDown}
                                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 hover:bg-slate-50 disabled:opacity-35"
                              >
                                <ArrowDown aria-hidden="true" className="size-3.5" />
                              </button>
                            </div>
                          ) : (
                            <div className="flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                onClick={() => setFormState({ open: true, voice })}
                                title={v.table.edit}
                                aria-label={v.table.edit}
                                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800"
                              >
                                <Pencil aria-hidden="true" className="size-3.5" />
                              </button>
                              <button
                                type="button"
                                disabled={toggleMutation.isPending}
                                onClick={() => toggleMutation.mutate(voice)}
                                title={voice.is_active ? v.table.deactivate : v.table.activate}
                                aria-label={voice.is_active ? v.table.deactivate : v.table.activate}
                                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800"
                              >
                                {voice.is_active ? (
                                  <Lock aria-hidden="true" className="size-3.5" />
                                ) : (
                                  <Unlock aria-hidden="true" className="size-3.5 text-emerald-600" />
                                )}
                              </button>
                              <button
                                type="button"
                                onClick={() => setToDelete(voice)}
                                title={v.table.delete}
                                aria-label={v.table.delete}
                                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-rose-500 transition hover:border-rose-200 hover:bg-rose-50"
                              >
                                <Trash2 aria-hidden="true" className="size-3.5" />
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {/* Mobile & Tablet Cards */}
            <ul className="divide-y divide-slate-100 lg:hidden">
              {rows.map((voice, idx) => (
                <li key={voice.id} className="space-y-3 p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 items-start gap-2.5">
                      {!reorderMode && (
                        <input
                          type="checkbox"
                          checked={selectedIds.includes(voice.id)}
                          onChange={() => toggleRow(voice.id)}
                          aria-label={v.table.selectRow(voice.label)}
                          className="mt-1 size-4 shrink-0 rounded border-slate-300 text-admin-primary"
                        />
                      )}
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-1.5">
                          <span className="text-2xs font-bold text-slate-400">#{voice.sort_order}</span>
                          <span className="truncate text-sm font-semibold text-admin-fg">{voice.label}</span>
                          <VoiceProviderBadge provider={voice.provider} />
                        </div>
                        {voice.description && <p className="mt-0.5 text-xs text-admin-muted">{voice.description}</p>}
                      </div>
                    </div>
                    <VoiceStatusBadge active={voice.is_active} onClick={() => toggleMutation.mutate(voice)} />
                  </div>

                  <div className="flex flex-wrap items-center gap-2">
                    <VoiceGenderBadge gender={voice.gender} />
                    <VoiceLanguageBadge language={voice.language} />
                    <button
                      type="button"
                      onClick={() => handleCopyVoiceId(voice)}
                      className="inline-flex items-center gap-1 rounded-md border border-admin-border bg-slate-50 px-2 py-0.5 font-mono text-2xs text-slate-700"
                    >
                      {voice.provider_voice_id}
                      <Copy aria-hidden="true" className="size-3 text-slate-400" />
                    </button>
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <VoiceWaveformPlayer
                      url={voice.preview_url}
                      playing={playingVoiceId === voice.id}
                      onPlayToggle={(next) => setPlayingVoiceId(next ? voice.id : null)}
                    />
                    <div className="flex items-center gap-1.5">
                      {reorderMode ? (
                        <>
                          <button
                            type="button"
                            disabled={idx === 0}
                            onClick={() => moveOrder(idx, idx - 1)}
                            aria-label={v.table.moveUp}
                            className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 disabled:opacity-35"
                          >
                            <ArrowUp aria-hidden="true" className="size-3.5" />
                          </button>
                          <button
                            type="button"
                            disabled={idx === rows.length - 1}
                            onClick={() => moveOrder(idx, idx + 1)}
                            aria-label={v.table.moveDown}
                            className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 disabled:opacity-35"
                          >
                            <ArrowDown aria-hidden="true" className="size-3.5" />
                          </button>
                        </>
                      ) : (
                        <>
                          <button
                            type="button"
                            onClick={() => setFormState({ open: true, voice })}
                            aria-label={v.table.edit}
                            className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600"
                          >
                            <Pencil aria-hidden="true" className="size-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => setToDelete(voice)}
                            aria-label={v.table.delete}
                            className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-rose-500"
                          >
                            <Trash2 aria-hidden="true" className="size-3.5" />
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                </li>
              ))}
            </ul>
          </>
        )}
      </div>

      {/* Pagination Footer */}
      {meta && meta.total > 0 && !reorderMode && (
        <div className="mt-4 flex flex-col items-center justify-between gap-3 text-xs text-admin-muted sm:flex-row">
          <p className="font-medium">{v.table.showing(fromIdx, toIdx, formatNumber(meta.total))}</p>

          {meta.last_page > 1 && (
            <nav aria-label={t.admin.ui.pagination} className="flex items-center gap-1">
              <button
                type="button"
                disabled={meta.current_page <= 1}
                onClick={() => updateParams({ page: String(meta.current_page - 1) })}
                aria-label={t.admin.ui.prev}
                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
              >
                <ChevronLeft aria-hidden="true" className="size-4" />
              </button>

              {buildPageNumbers(meta.current_page, meta.last_page).map((item, idx) =>
                item === 'ellipsis' ? (
                  <span key={`e-${idx}`} className="px-1.5 text-slate-400">
                    …
                  </span>
                ) : (
                  <button
                    key={item}
                    type="button"
                    onClick={() => updateParams({ page: item === 1 ? undefined : String(item) })}
                    aria-current={item === meta.current_page ? 'page' : undefined}
                    className={cn(
                      'grid size-8 place-items-center rounded-lg text-xs font-semibold transition',
                      item === meta.current_page
                        ? 'bg-admin-primary text-white shadow-xs'
                        : 'border border-admin-border bg-white text-slate-600 hover:bg-slate-50',
                    )}
                  >
                    {item}
                  </button>
                ),
              )}

              <button
                type="button"
                disabled={meta.current_page >= meta.last_page}
                onClick={() => updateParams({ page: String(meta.current_page + 1) })}
                aria-label={t.admin.ui.next}
                className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
              >
                <ChevronRight aria-hidden="true" className="size-4" />
              </button>
            </nav>
          )}
        </div>
      )}

      {/* Add / Edit Voice Modal */}
      <VoiceFormDialog
        open={formState.open}
        voice={formState.open ? formState.voice : null}
        defaultSortOrder={statsQuery.data?.next_sort_order ?? 1}
        onClose={() => setFormState({ open: false })}
      />

      {/* Delete Confirmation */}
      <ConfirmDeleteDialog
        open={toDelete !== null}
        title={v.confirm.deleteTitle}
        description={toDelete ? v.confirm.deleteBody(toDelete.label) : ''}
        confirmLabel={v.confirm.deleteBtn}
        onCancel={() => setToDelete(null)}
        onConfirm={() => {
          if (toDelete) deleteMutation.mutate(toDelete)
        }}
      />
    </AdminPage>
  )
}

export default AdminVoices
