import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  ArrowDown,
  ArrowUp,
  ArrowUpDown,
  BookOpenText,
  Check,
  CheckCircle2,
  CirclePause,
  Copy,
  Eye,
  FolderGit2,
  GripVertical,
  ImageOff,
  LayoutGrid,
  List,
  Palette,
  Pencil,
  Plus,
  Power,
  PowerOff,
  RefreshCw,
  Sparkles,
  Trash2,
} from 'lucide-react'
import { toast } from 'sonner'
import {
  adminStyleKeys,
  deleteAdminStyle,
  fetchAdminStyles,
  fetchAdminStyleStats,
  reorderAdminStyles,
  toggleAdminStyle,
  type AdminStyle,
  type StyleKind,
} from '@/features/admin/api/styles-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { StyleDetailDialog } from '@/features/admin/components/styles/StyleDetailDialog'
import { StyleFormDialog } from '@/features/admin/components/styles/StyleFormDialog'
import { Badge, Button, Card, EmptyState, ErrorState, SearchInput, Skeleton } from '@/features/admin/components/ui'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { formatNumber, useT } from '@/i18n'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

type StatusFilter = '' | 'active' | 'inactive'
type ViewMode = 'grid' | 'table'

export default function AdminStyles() {
  const s = useT().admin.styles
  const queryClient = useQueryClient()

  const [kind, setKind] = useState<StyleKind>('visual')
  const [status, setStatus] = useState<StatusFilter>('')
  const [search, setSearch] = useState('')
  const [viewMode, setViewMode] = useState<ViewMode>('grid')
  const [reorderMode, setReorderMode] = useState(false)
  const [draggedId, setDraggedId] = useState<number | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)

  const [viewing, setViewing] = useState<AdminStyle | null>(null)
  const [formState, setFormState] = useState<{ open: false } | { open: true; style: AdminStyle | null }>({
    open: false,
  })
  const [toDelete, setToDelete] = useState<AdminStyle | null>(null)

  // Luôn prefetch stats cả 2 tab để badge đếm trên tab mượt mà
  const visualStatsQuery = useQuery({
    queryKey: adminStyleKeys.stats('visual'),
    queryFn: () => fetchAdminStyleStats('visual'),
  })
  const storyStatsQuery = useQuery({
    queryKey: adminStyleKeys.stats('storytelling'),
    queryFn: () => fetchAdminStyleStats('storytelling'),
  })

  const activeStats = kind === 'visual' ? visualStatsQuery.data : storyStatsQuery.data
  const statsLoading = kind === 'visual' ? visualStatsQuery.isPending : storyStatsQuery.isPending

  const listQuery = useQuery({
    queryKey: adminStyleKeys.list(kind, { q: search, status }),
    queryFn: () => fetchAdminStyles(kind, { q: search, status }),
  })

  const styles = useMemo(() => listQuery.data ?? [], [listQuery.data])
  const activeCountInTab = activeStats?.active ?? styles.filter((item) => item.is_active).length
  const hasFilter = Boolean(search.trim() || status)

  const invalidateStyles = () => {
    queryClient.invalidateQueries({ queryKey: adminStyleKeys.all })
  }

  const toggleMutation = useMutation({
    mutationFn: (style: AdminStyle) => toggleAdminStyle(style.kind, style.id, !style.is_active),
    onSuccess: (updated) => {
      invalidateStyles()
      toast.success(updated.is_active ? s.toast.activated(updated.name) : s.toast.deactivated(updated.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, s.toast.actionFailed)),
  })

  const deleteMutation = useMutation({
    mutationFn: (style: AdminStyle) => deleteAdminStyle(style.kind, style.id),
    onSuccess: (_, style) => {
      invalidateStyles()
      toast.success(s.toast.deleted(style.name))
      setToDelete(null)
    },
    onError: (err) => {
      toast.error(apiErrorMessage(err, s.toast.actionFailed))
      setToDelete(null)
    },
  })

  const reorderMutation = useMutation({
    mutationFn: (orderedIds: number[]) => reorderAdminStyles(kind, orderedIds),
    onSuccess: () => {
      invalidateStyles()
      toast.success(s.toast.reordered)
    },
    onError: (err) => toast.error(apiErrorMessage(err, s.toast.actionFailed)),
  })

  function handleTabChange(nextKind: StyleKind) {
    setKind(nextKind)
    setStatus('')
    setSearch('')
    setReorderMode(false)
    setDraggedId(null)
  }

  async function handleCopyPrompt(style: AdminStyle) {
    try {
      await navigator.clipboard.writeText(style.prompt)
      setCopiedId(style.id)
      toast.success(s.actions.copiedPrompt)
      window.setTimeout(() => setCopiedId((prev) => (prev === style.id ? null : prev)), 1600)
    } catch {
      toast.error(s.toast.actionFailed)
    }
  }

  function applyReorder(nextList: AdminStyle[]) {
    reorderMutation.mutate(nextList.map((item) => item.id))
  }

  function handleMoveStep(index: number, delta: -1 | 1) {
    const target = index + delta
    if (target < 0 || target >= styles.length || reorderMutation.isPending) return
    const copy = [...styles]
    const [moved] = copy.splice(index, 1)
    copy.splice(target, 0, moved)
    applyReorder(copy)
  }

  function handleDropOn(targetId: number) {
    if (draggedId === null || draggedId === targetId || reorderMutation.isPending) {
      setDraggedId(null)
      return
    }
    const fromIndex = styles.findIndex((item) => item.id === draggedId)
    const toIndex = styles.findIndex((item) => item.id === targetId)
    setDraggedId(null)
    if (fromIndex === -1 || toIndex === -1) return

    const copy = [...styles]
    const [moved] = copy.splice(fromIndex, 1)
    copy.splice(toIndex, 0, moved)
    applyReorder(copy)
  }

  function isLastActiveStyle(style: AdminStyle): boolean {
    return style.is_active && activeCountInTab <= 1
  }

  const addLabel = kind === 'visual' ? s.addVisual : s.addStorytelling

  return (
    <AdminPage
      title={s.title}
      description={s.description}
      actions={
        <Button onClick={() => setFormState({ open: true, style: null })}>
          <Plus aria-hidden="true" className="size-4" />
          {addLabel}
        </Button>
      }
    >
      {/* 2 Tab phân tách Visual & Storytelling Styles */}
      <div className="mb-5 grid grid-cols-1 gap-3 md:grid-cols-2">
        {(
          [
            {
              key: 'visual' as const,
              icon: Palette,
              count: visualStatsQuery.data?.total,
              copy: s.tabs.visual,
            },
            {
              key: 'storytelling' as const,
              icon: BookOpenText,
              count: storyStatsQuery.data?.total,
              copy: s.tabs.storytelling,
            },
          ] as const
        ).map((tab) => {
          const TabIcon = tab.icon
          const selected = kind === tab.key
          return (
            <button
              key={tab.key}
              type="button"
              onClick={() => handleTabChange(tab.key)}
              className={cn(
                'flex items-start gap-3.5 rounded-2xl border p-4 text-left transition-all',
                selected
                  ? 'border-admin-primary bg-admin-primary-light/65 shadow-sm ring-1 ring-admin-primary/30'
                  : 'border-admin-border bg-admin-card hover:border-slate-300 hover:bg-slate-50/70',
              )}
            >
              <span
                className={cn(
                  'grid size-11 shrink-0 place-items-center rounded-xl transition-colors',
                  selected ? 'bg-admin-primary text-white shadow-sm' : 'bg-slate-100 text-admin-muted',
                )}
              >
                <TabIcon aria-hidden="true" className="size-5" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="flex flex-wrap items-center gap-2">
                  <span className="text-sm font-bold text-admin-fg">{tab.copy.label}</span>
                  <span
                    className={cn(
                      'rounded-md px-2 py-0.5 text-[11px] font-semibold',
                      selected ? 'bg-white text-admin-primary-strong ring-1 ring-admin-primary-border' : 'bg-slate-100 text-slate-600',
                    )}
                  >
                    {tab.copy.badge}
                  </span>
                  {tab.count !== undefined && (
                    <span className="ml-auto rounded-full bg-white px-2 py-0.5 text-xs font-bold text-admin-fg ring-1 ring-admin-border tabular-nums">
                      {formatNumber(tab.count)}
                    </span>
                  )}
                </span>
                <span className="mt-1 block text-xs leading-5 text-admin-muted">{tab.copy.hint}</span>
              </span>
            </button>
          )
        })}
      </div>

      {/* KPI Cards */}
      <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <KpiCard
          icon={kind === 'visual' ? Palette : BookOpenText}
          label={s.stats.total}
          value={activeStats?.total}
          loading={statsLoading}
          tone="slate"
        />
        <KpiCard
          icon={CheckCircle2}
          label={s.stats.active}
          value={activeStats?.active}
          loading={statsLoading}
          tone="jade"
        />
        <KpiCard
          icon={CirclePause}
          label={s.stats.inactive}
          value={activeStats?.inactive}
          loading={statsLoading}
          tone="amber"
        />
        <KpiCard
          icon={FolderGit2}
          label={s.stats.projectsUsing}
          value={activeStats?.projects_using}
          loading={statsLoading}
          tone="indigo"
        />
      </div>

      {/* Toolbar */}
      <Card className="mb-5 p-3.5">
        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
          <div className="flex flex-1 flex-wrap items-center gap-2.5">
            <SearchInput
              value={search}
              onValueChange={(val) => {
                setSearch(val)
                if (val.trim()) setReorderMode(false)
              }}
              placeholder={s.filters.searchPlaceholder}
              className="w-full sm:w-72"
            />
            <div className="flex items-center gap-1 rounded-xl bg-admin-bg p-1 ring-1 ring-admin-border">
              {(
                [
                  { value: '' as const, label: s.filters.all },
                  { value: 'active' as const, label: s.filters.active },
                  { value: 'inactive' as const, label: s.filters.inactive },
                ] as const
              ).map((tab) => (
                <button
                  key={tab.value}
                  type="button"
                  onClick={() => {
                    setStatus(tab.value)
                    if (tab.value) setReorderMode(false)
                  }}
                  className={cn(
                    'rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors',
                    status === tab.value
                      ? 'bg-white text-admin-primary-strong shadow-xs ring-1 ring-admin-border'
                      : 'text-slate-600 hover:text-admin-fg',
                  )}
                >
                  {tab.label}
                </button>
              ))}
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {/* Chế độ xem */}
            <div className="flex items-center rounded-lg bg-admin-bg p-0.5 ring-1 ring-admin-border">
              <button
                type="button"
                title={s.filters.viewGrid}
                aria-label={s.filters.viewGrid}
                onClick={() => setViewMode('grid')}
                className={cn(
                  'grid size-8 place-items-center rounded-md transition-colors',
                  viewMode === 'grid' ? 'bg-white text-admin-primary-strong shadow-xs' : 'text-slate-500 hover:text-admin-fg',
                )}
              >
                <LayoutGrid aria-hidden="true" className="size-4" />
              </button>
              <button
                type="button"
                title={s.filters.viewTable}
                aria-label={s.filters.viewTable}
                onClick={() => setViewMode('table')}
                className={cn(
                  'grid size-8 place-items-center rounded-md transition-colors',
                  viewMode === 'table' ? 'bg-white text-admin-primary-strong shadow-xs' : 'text-slate-500 hover:text-admin-fg',
                )}
              >
                <List aria-hidden="true" className="size-4" />
              </button>
            </div>

            <Button
              variant={reorderMode ? 'primary' : 'secondary'}
              size="sm"
              disabled={hasFilter || styles.length < 2}
              onClick={() => {
                setReorderMode((prev) => !prev)
                setDraggedId(null)
              }}
            >
              <ArrowUpDown aria-hidden="true" className="size-3.5" />
              {reorderMode ? s.filters.reorderDone : s.filters.reorderOn}
            </Button>

            <Button
              variant="secondary"
              size="sm"
              onClick={() => {
                invalidateStyles()
              }}
            >
              <RefreshCw aria-hidden="true" className={cn('size-3.5', listQuery.isFetching && 'animate-spin')} />
              {s.filters.refresh}
            </Button>
          </div>
        </div>

        {reorderMode && (
          <p className="m-0 mt-3 flex items-center gap-2 rounded-xl bg-admin-primary-light px-3 py-2 text-xs font-medium text-admin-primary-strong ring-1 ring-admin-primary-border">
            <GripVertical aria-hidden="true" className="size-4 shrink-0" />
            {s.filters.reorderHint}
          </p>
        )}
      </Card>

      {/* Content */}
      {listQuery.isPending ? (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 6 }, (_, i) => (
            <Skeleton key={i} className="h-72 rounded-2xl" />
          ))}
        </div>
      ) : listQuery.isError ? (
        <Card className="p-6">
          <ErrorState
            title={s.empty.loadFailed}
            description={apiErrorMessage(listQuery.error)}
            onRetry={() => void listQuery.refetch()}
          />
        </Card>
      ) : styles.length === 0 ? (
        <Card className="p-6">
          <EmptyState
            title={hasFilter ? s.empty.filteredTitle : s.empty.title}
            description={hasFilter ? s.empty.filteredDescription : s.empty.description}
            action={
              hasFilter ? (
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => {
                    setSearch('')
                    setStatus('')
                  }}
                >
                  {s.empty.clearFilters}
                </Button>
              ) : (
                <Button size="sm" onClick={() => setFormState({ open: true, style: null })}>
                  <Plus aria-hidden="true" className="size-4" />
                  {addLabel}
                </Button>
              )
            }
          />
        </Card>
      ) : viewMode === 'grid' ? (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {styles.map((style, index) => {
            const disableToggle = isLastActiveStyle(style) || toggleMutation.isPending
            const disableDelete = style.projects_count > 0 || isLastActiveStyle(style)
            const deleteTitle =
              style.projects_count > 0
                ? s.actions.cannotDeleteInUse(style.projects_count)
                : isLastActiveStyle(style)
                  ? s.actions.cannotDisableLast
                  : s.actions.delete

            return (
              <article
                key={style.id}
                draggable={reorderMode}
                onDragStart={() => setDraggedId(style.id)}
                onDragOver={(e) => {
                  if (reorderMode) e.preventDefault()
                }}
                onDrop={() => handleDropOn(style.id)}
                className={cn(
                  'group flex flex-col overflow-hidden rounded-2xl border bg-admin-card shadow-xs transition-all',
                  reorderMode ? 'cursor-grab active:cursor-grabbing' : 'hover:border-slate-300 hover:shadow-md',
                  draggedId === style.id ? 'border-admin-primary opacity-60' : 'border-admin-border',
                  !style.is_active && 'opacity-85',
                )}
              >
                {/* Cover image */}
                <div className="relative aspect-[16/10] w-full overflow-hidden bg-slate-900">
                  {style.image_url ? (
                    <img
                      src={style.image_url}
                      alt={style.name}
                      onClick={() => setViewing(style)}
                      className="h-full w-full cursor-pointer object-cover transition-transform duration-300 group-hover:scale-[1.03]"
                    />
                  ) : (
                    <button
                      type="button"
                      onClick={() => setViewing(style)}
                      className="flex h-full w-full flex-col items-center justify-center gap-1.5 bg-linear-to-br from-slate-800 via-slate-900 to-emerald-950 text-slate-400"
                    >
                      {kind === 'visual' ? (
                        <Palette aria-hidden="true" className="size-7 opacity-70" />
                      ) : (
                        <BookOpenText aria-hidden="true" className="size-7 opacity-70" />
                      )}
                      <span className="text-[11px] font-medium">{s.badges.noImage}</span>
                    </button>
                  )}

                  <div className="pointer-events-none absolute inset-x-0 top-0 flex items-center justify-between gap-2 p-3">
                    <span className="inline-flex items-center gap-1 rounded-lg bg-slate-950/70 px-2 py-0.5 text-xs font-bold text-white backdrop-blur tabular-nums">
                      {reorderMode && <GripVertical aria-hidden="true" className="size-3.5 text-emerald-300" />}
                      {s.badges.sortOrder(style.sort_order)}
                    </span>
                    <Badge tone={style.is_active ? 'success' : 'neutral'}>
                      {style.is_active ? s.badges.active : s.badges.inactive}
                    </Badge>
                  </div>

                  {style.projects_count > 0 && (
                    <span className="pointer-events-none absolute right-3 bottom-3 inline-flex items-center gap-1 rounded-lg bg-black/65 px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur">
                      <FolderGit2 aria-hidden="true" className="size-3 text-emerald-300" />
                      {s.badges.projectsCount(style.projects_count)}
                    </span>
                  )}
                </div>

                {/* Body */}
                <div className="flex flex-1 flex-col p-4">
                  <button
                    type="button"
                    onClick={() => setViewing(style)}
                    className="text-left text-base font-bold text-admin-fg transition-colors hover:text-admin-primary-strong"
                  >
                    {style.name}
                  </button>
                  <p className="m-0 mt-1 line-clamp-2 min-h-[2.25rem] text-xs leading-4.5 text-admin-muted">
                    {style.description || s.detail.noDescription}
                  </p>

                  {/* Prompt snippet box */}
                  <div className="mt-3 flex items-start gap-2 rounded-xl bg-slate-50 p-2.5 ring-1 ring-admin-border">
                    <Sparkles aria-hidden="true" className="mt-0.5 size-3.5 shrink-0 text-admin-primary-strong" />
                    <p className="m-0 line-clamp-2 flex-1 font-mono text-[11px] leading-4 text-slate-700">
                      {style.prompt}
                    </p>
                    <button
                      type="button"
                      title={s.actions.copyPrompt}
                      aria-label={s.actions.copyPrompt}
                      onClick={() => void handleCopyPrompt(style)}
                      className="grid size-6 shrink-0 place-items-center rounded-md text-slate-500 hover:bg-white hover:text-admin-primary-strong"
                    >
                      {copiedId === style.id ? (
                        <Check aria-hidden="true" className="size-3.5 text-emerald-600" />
                      ) : (
                        <Copy aria-hidden="true" className="size-3.5" />
                      )}
                    </button>
                  </div>

                  {/* Card Footer */}
                  <div className="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                    {reorderMode ? (
                      <div className="flex items-center gap-1.5">
                        <Button
                          variant="secondary"
                          size="sm"
                          disabled={index === 0 || reorderMutation.isPending}
                          onClick={() => handleMoveStep(index, -1)}
                          aria-label={s.actions.moveUp}
                        >
                          <ArrowUp aria-hidden="true" className="size-3.5" />
                        </Button>
                        <Button
                          variant="secondary"
                          size="sm"
                          disabled={index === styles.length - 1 || reorderMutation.isPending}
                          onClick={() => handleMoveStep(index, 1)}
                          aria-label={s.actions.moveDown}
                        >
                          <ArrowDown aria-hidden="true" className="size-3.5" />
                        </Button>
                      </div>
                    ) : (
                      <button
                        type="button"
                        onClick={() => setViewing(style)}
                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-admin-primary-strong hover:underline"
                      >
                        <Eye aria-hidden="true" className="size-3.5" />
                        {s.actions.viewDetail}
                      </button>
                    )}

                    <div className="flex items-center gap-1">
                      <IconActionButton
                        title={s.actions.edit}
                        onClick={() => setFormState({ open: true, style })}
                      >
                        <Pencil aria-hidden="true" className="size-4" />
                      </IconActionButton>
                      <IconActionButton
                        disabled={disableToggle}
                        title={
                          isLastActiveStyle(style)
                            ? s.actions.cannotDisableLast
                            : style.is_active
                              ? s.actions.deactivate
                              : s.actions.activate
                        }
                        tone={style.is_active ? 'amber' : 'jade'}
                        onClick={() => toggleMutation.mutate(style)}
                      >
                        {style.is_active ? (
                          <PowerOff aria-hidden="true" className="size-4" />
                        ) : (
                          <Power aria-hidden="true" className="size-4" />
                        )}
                      </IconActionButton>
                      <IconActionButton
                        disabled={disableDelete}
                        title={deleteTitle}
                        tone="red"
                        onClick={() => setToDelete(style)}
                      >
                        <Trash2 aria-hidden="true" className="size-4" />
                      </IconActionButton>
                    </div>
                  </div>
                </div>
              </article>
            )
          })}
        </div>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full min-w-[820px] border-collapse text-left text-sm">
              <thead className="border-b border-admin-border bg-admin-bg text-xs font-semibold text-admin-muted uppercase">
                <tr>
                  <th className="w-16 py-3 pl-4">#</th>
                  <th className="px-3 py-3">{s.form.nameLabel.replace(' *', '')}</th>
                  <th className="px-3 py-3">Prompt AI</th>
                  <th className="px-3 py-3 text-right">{s.detail.projectsUsing}</th>
                  <th className="px-3 py-3">{s.form.activeLabel}</th>
                  <th className="py-3 pr-4 text-right">{s.actions.edit}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {styles.map((style, index) => {
                  const disableToggle = isLastActiveStyle(style) || toggleMutation.isPending
                  const disableDelete = style.projects_count > 0 || isLastActiveStyle(style)

                  return (
                    <tr
                      key={style.id}
                      draggable={reorderMode}
                      onDragStart={() => setDraggedId(style.id)}
                      onDragOver={(e) => {
                        if (reorderMode) e.preventDefault()
                      }}
                      onDrop={() => handleDropOn(style.id)}
                      className={cn(
                        'align-middle hover:bg-slate-50/70',
                        draggedId === style.id && 'opacity-50',
                      )}
                    >
                      <td className="py-3 pl-4 font-semibold text-slate-500 tabular-nums">
                        <div className="flex items-center gap-1.5">
                          {reorderMode && (
                            <GripVertical aria-hidden="true" className="size-4 cursor-grab text-admin-primary-strong" />
                          )}
                          <span>#{style.sort_order}</span>
                        </div>
                      </td>
                      <td className="px-3 py-3">
                        <div className="flex items-center gap-3">
                          {style.image_url ? (
                            <img
                              src={style.image_url}
                              alt={style.name}
                              onClick={() => setViewing(style)}
                              className="size-12 shrink-0 cursor-pointer rounded-xl object-cover ring-1 ring-admin-border"
                            />
                          ) : (
                            <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-400">
                              <ImageOff aria-hidden="true" className="size-4" />
                            </span>
                          )}
                          <div className="min-w-0">
                            <button
                              type="button"
                              onClick={() => setViewing(style)}
                              className="truncate font-semibold text-admin-fg hover:text-admin-primary-strong"
                            >
                              {style.name}
                            </button>
                            <p className="m-0 line-clamp-1 max-w-xs text-xs text-admin-muted">
                              {style.description || s.detail.noDescription}
                            </p>
                          </div>
                        </div>
                      </td>
                      <td className="max-w-sm px-3 py-3">
                        <div className="flex items-center gap-2">
                          <span className="line-clamp-2 font-mono text-xs text-slate-700">{style.prompt}</span>
                          <button
                            type="button"
                            title={s.actions.copyPrompt}
                            onClick={() => void handleCopyPrompt(style)}
                            className="grid size-7 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-admin-primary-strong"
                          >
                            {copiedId === style.id ? (
                              <Check aria-hidden="true" className="size-3.5 text-emerald-600" />
                            ) : (
                              <Copy aria-hidden="true" className="size-3.5" />
                            )}
                          </button>
                        </div>
                      </td>
                      <td className="px-3 py-3 text-right font-semibold text-slate-700 tabular-nums">
                        {formatNumber(style.projects_count)}
                      </td>
                      <td className="px-3 py-3">
                        <Badge tone={style.is_active ? 'success' : 'neutral'}>
                          {style.is_active ? s.badges.active : s.badges.inactive}
                        </Badge>
                      </td>
                      <td className="py-3 pr-4">
                        <div className="flex items-center justify-end gap-1">
                          {reorderMode && (
                            <>
                              <IconActionButton
                                disabled={index === 0 || reorderMutation.isPending}
                                title={s.actions.moveUp}
                                onClick={() => handleMoveStep(index, -1)}
                              >
                                <ArrowUp aria-hidden="true" className="size-4" />
                              </IconActionButton>
                              <IconActionButton
                                disabled={index === styles.length - 1 || reorderMutation.isPending}
                                title={s.actions.moveDown}
                                onClick={() => handleMoveStep(index, 1)}
                              >
                                <ArrowDown aria-hidden="true" className="size-4" />
                              </IconActionButton>
                            </>
                          )}
                          <IconActionButton title={s.actions.viewDetail} onClick={() => setViewing(style)}>
                            <Eye aria-hidden="true" className="size-4" />
                          </IconActionButton>
                          <IconActionButton
                            title={s.actions.edit}
                            onClick={() => setFormState({ open: true, style })}
                          >
                            <Pencil aria-hidden="true" className="size-4" />
                          </IconActionButton>
                          <IconActionButton
                            disabled={disableToggle}
                            title={
                              isLastActiveStyle(style)
                                ? s.actions.cannotDisableLast
                                : style.is_active
                                  ? s.actions.deactivate
                                  : s.actions.activate
                            }
                            tone={style.is_active ? 'amber' : 'jade'}
                            onClick={() => toggleMutation.mutate(style)}
                          >
                            {style.is_active ? (
                              <PowerOff aria-hidden="true" className="size-4" />
                            ) : (
                              <Power aria-hidden="true" className="size-4" />
                            )}
                          </IconActionButton>
                          <IconActionButton
                            disabled={disableDelete}
                            title={
                              style.projects_count > 0
                                ? s.actions.cannotDeleteInUse(style.projects_count)
                                : isLastActiveStyle(style)
                                  ? s.actions.cannotDisableLast
                                  : s.actions.delete
                            }
                            tone="red"
                            onClick={() => setToDelete(style)}
                          >
                            <Trash2 aria-hidden="true" className="size-4" />
                          </IconActionButton>
                        </div>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      <StyleDetailDialog
        style={viewing}
        onClose={() => setViewing(null)}
        onEdit={(style) => {
          setViewing(null)
          setFormState({ open: true, style })
        }}
      />

      <StyleFormDialog
        open={formState.open}
        kind={kind}
        style={formState.open ? formState.style : null}
        defaultSortOrder={activeStats?.next_sort_order ?? styles.length + 1}
        isLastActive={formState.open && formState.style ? isLastActiveStyle(formState.style) : false}
        onClose={() => setFormState({ open: false })}
      />

      <ConfirmDeleteDialog
        open={toDelete !== null}
        title={s.confirmDelete.title}
        description={toDelete ? s.confirmDelete.body(toDelete.name) : ''}
        confirmLabel={s.confirmDelete.submit}
        onCancel={() => setToDelete(null)}
        onConfirm={() => {
          if (toDelete) deleteMutation.mutate(toDelete)
        }}
      />
    </AdminPage>
  )
}

function KpiCard({
  icon: Icon,
  label,
  value,
  loading,
  tone,
}: {
  icon: typeof Palette
  label: string
  value?: number
  loading: boolean
  tone: 'slate' | 'jade' | 'amber' | 'indigo'
}) {
  const toneClasses = {
    slate: 'bg-slate-100 text-slate-600',
    jade: 'bg-admin-primary-light text-admin-primary-strong',
    amber: 'bg-amber-50 text-amber-700',
    indigo: 'bg-indigo-50 text-indigo-700',
  } as const

  return (
    <Card className="flex items-center gap-3.5 p-4">
      <span className={cn('grid size-11 shrink-0 place-items-center rounded-xl', toneClasses[tone])}>
        <Icon aria-hidden="true" className="size-5" />
      </span>
      <div className="min-w-0">
        <p className="m-0 truncate text-xs text-admin-muted">{label}</p>
        {loading || value === undefined ? (
          <Skeleton className="mt-1 h-7 w-12" />
        ) : (
          <p className="m-0 text-2xl font-bold tracking-tight text-admin-fg tabular-nums">
            {formatNumber(value)}
          </p>
        )}
      </div>
    </Card>
  )
}

function IconActionButton({
  title,
  disabled,
  tone = 'neutral',
  onClick,
  children,
}: {
  title: string
  disabled?: boolean
  tone?: 'neutral' | 'jade' | 'amber' | 'red'
  onClick: () => void
  children: React.ReactNode
}) {
  const toneHover = {
    neutral: 'hover:bg-slate-100 hover:text-admin-fg',
    jade: 'text-admin-primary-strong hover:bg-admin-primary-light',
    amber: 'hover:bg-amber-50 hover:text-amber-700',
    red: 'hover:bg-red-50 hover:text-admin-danger',
  }[tone]

  return (
    <button
      type="button"
      title={title}
      aria-label={title}
      disabled={disabled}
      onClick={onClick}
      className={cn(
        'inline-flex size-8 items-center justify-center rounded-lg text-admin-muted transition-colors disabled:cursor-not-allowed disabled:opacity-40',
        toneHover,
      )}
    >
      {children}
    </button>
  )
}
