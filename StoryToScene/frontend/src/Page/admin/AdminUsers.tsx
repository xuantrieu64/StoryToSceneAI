import { useCallback, useEffect, useMemo, useState } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  Ban,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Coins,
  Eye,
  Lock,
  LogOut,
  MapPin,
  MoreHorizontal,
  Pencil,
  Plus,
  RotateCcw,
  RotateCw,
  Search,
  ShieldAlert,
  ShieldCheck,
  Trash2,
  Unlock,
  Users as UsersIcon,
  X,
} from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import {
  bulkAdminUserAction,
  deleteAdminUser,
  fetchAdminUsers,
  fetchAdminUserStats,
  restoreAdminUser,
  revokeAdminUserSessions,
  updateAdminUserStatus,
  userKeys,
  type AdminUser,
  type UserRole,
  type UserStatus,
  type UserStatusFilter,
} from '@/features/admin/api/users-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Dropdown, DropdownItem, DropdownSeparator, Skeleton } from '@/features/admin/components/ui'
import { AdjustCreditsDialog } from '@/features/admin/components/users/AdjustCreditsDialog'
import { UserAvatar } from '@/features/admin/components/users/UserAvatar'
import { GoogleBadge, UserPlanBadge, UserRoleBadge, UserStatusBadge } from '@/features/admin/components/users/UserBadges'
import { UserFormDialog } from '@/features/admin/components/users/UserFormDialog'
import { UserKpiCards } from '@/features/admin/components/users/UserKpiCards'
import { UserProfileModal } from '@/features/admin/components/users/UserProfileModal'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { formatNumber, intlLocale, useT } from '@/i18n'
import { cn } from '@/lib/utils'

const PER_PAGE = 15

type ConfirmState =
  | { type: 'softDelete'; user: AdminUser }
  | { type: 'forceDelete'; user: AdminUser }
  | { type: 'ban'; user: AdminUser }
  | null

function formatDateTime(iso: string | null): string {
  if (!iso) return '—'
  return new Intl.DateTimeFormat(intlLocale(), {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Asia/Ho_Chi_Minh',
  }).format(new Date(iso))
}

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

const VALID_STATUS_FILTERS: readonly UserStatusFilter[] = ['', 'Active', 'Suspended', 'Banned', 'trashed', 'restricted']

function parseStatusFilter(raw: string | null): UserStatusFilter {
  if (raw && (VALID_STATUS_FILTERS as readonly string[]).includes(raw)) {
    return raw as UserStatusFilter
  }
  return ''
}

function AdminUsers() {
  const t = useT()
  const u = t.admin.users
  const queryClient = useQueryClient()
  const [searchParams, setSearchParams] = useSearchParams()

  const q = searchParams.get('q') ?? ''
  const status = parseStatusFilter(searchParams.get('status'))
  const role = (searchParams.get('role') === 'user' || searchParams.get('role') === 'admin' ? searchParams.get('role') : '') as '' | UserRole
  const planCode = searchParams.get('plan') ?? ''
  const onlineOnly = searchParams.get('online') === '1'
  const page = Math.max(1, Number(searchParams.get('page')) || 1)

  const [searchDraft, setSearchDraft] = useState(q)
  const [selectedIds, setSelectedIds] = useState<number[]>([])
  const [profileUser, setProfileUser] = useState<AdminUser | null>(null)
  const [formState, setFormState] = useState<{ open: false } | { open: true; user: AdminUser | null }>({ open: false })
  const [creditsUser, setCreditsUser] = useState<AdminUser | null>(null)
  const [confirmAction, setConfirmAction] = useState<ConfirmState>(null)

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
    () => ({
      q: q || undefined,
      status: status || undefined,
      role: role || undefined,
      plan_code: planCode || undefined,
      online_only: onlineOnly || undefined,
      per_page: PER_PAGE,
      page,
    }),
    [q, status, role, planCode, onlineOnly, page],
  )

  const statsQuery = useQuery({
    queryKey: userKeys.stats,
    queryFn: fetchAdminUserStats,
    refetchInterval: 30_000,
  })

  const usersQuery = useQuery({
    queryKey: userKeys.list(listParams),
    queryFn: () => fetchAdminUsers(listParams),
    placeholderData: keepPreviousData,
    refetchInterval: 30_000,
  })

  const rows = usersQuery.data?.data ?? []
  const meta = usersQuery.data?.meta
  const plans = statsQuery.data?.plans ?? []

  const invalidateAll = () => {
    queryClient.invalidateQueries({ queryKey: userKeys.all })
  }

  const statusMutation = useMutation({
    mutationFn: ({ user, nextStatus }: { user: AdminUser; nextStatus: UserStatus }) =>
      updateAdminUserStatus(user.id, nextStatus),
    onSuccess: (updated) => {
      invalidateAll()
      toast.success(u.toast.statusChanged(updated.name, u.statusLabels[updated.status]))
      setConfirmAction(null)
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const deleteMutation = useMutation({
    mutationFn: ({ user, force }: { user: AdminUser; force: boolean }) => deleteAdminUser(user.id, force),
    onSuccess: (_, vars) => {
      invalidateAll()
      toast.success(vars.force ? u.toast.forceDeleted(vars.user.name) : u.toast.softDeleted(vars.user.name))
      setConfirmAction(null)
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const restoreMutation = useMutation({
    mutationFn: (user: AdminUser) => restoreAdminUser(user.id),
    onSuccess: (restored) => {
      invalidateAll()
      toast.success(u.toast.restored(restored.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const revokeMutation = useMutation({
    mutationFn: (user: AdminUser) => revokeAdminUserSessions(user.id),
    onSuccess: (updated) => {
      invalidateAll()
      toast.success(u.toast.sessionsRevoked(updated.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const bulkMutation = useMutation({
    mutationFn: (action: 'activate' | 'suspend' | 'ban' | 'delete' | 'restore') =>
      bulkAdminUserAction(selectedIds, action),
    onSuccess: (res) => {
      invalidateAll()
      setSelectedIds([])
      toast.success(u.bulk.done(res.affected))
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.bulk.failed)),
  })

  const allOnPageSelected = rows.length > 0 && rows.every((row) => selectedIds.includes(row.id))
  const toggleSelectAll = () => {
    if (allOnPageSelected) {
      setSelectedIds([])
    } else {
      setSelectedIds(rows.map((row) => row.id))
    }
  }
  const toggleRow = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]))
  }

  const hasFilters = Boolean(q || status || role || planCode || onlineOnly)
  const fromIdx = meta && meta.total > 0 ? (meta.current_page - 1) * PER_PAGE + 1 : 0
  const toIdx = meta ? Math.min(meta.current_page * PER_PAGE, meta.total) : 0

  const statusChips: { value: UserStatusFilter; label: string; dot?: string }[] = [
    { value: '', label: u.filters.allStatuses },
    { value: 'Active', label: u.filters.statusActive, dot: 'bg-emerald-500' },
    { value: 'Suspended', label: u.filters.statusSuspended, dot: 'bg-amber-500' },
    { value: 'Banned', label: u.filters.statusBanned, dot: 'bg-rose-500' },
    { value: 'trashed', label: u.filters.statusTrashed, dot: 'bg-slate-400' },
  ]

  const headerActions = (
    <div className="flex flex-wrap items-center gap-2.5">
      {statsQuery.data && (
        <span className="inline-flex h-10 items-center gap-2 rounded-xl bg-emerald-50 px-3.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200/80">
          <span className="size-2 rounded-full bg-emerald-500 animate-pulse" />
          {u.onlineNow(formatNumber(statsQuery.data.online_count))}
        </span>
      )}
      <button
        type="button"
        onClick={() => setFormState({ open: true, user: null })}
        className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground shadow-sm transition hover:bg-admin-primary-hover"
      >
        <Plus aria-hidden="true" className="size-4" />
        {u.addUser}
      </button>
    </div>
  )

  return (
    <AdminPage title={u.title} description={u.description} actions={headerActions}>
      {/* 4 KPI Summary Cards */}
      <UserKpiCards
        stats={statsQuery.data}
        loading={statsQuery.isPending}
        activeFilter={status}
        onSelectFilter={(next) => updateParams({ status: next || undefined, page: undefined })}
      />

      {/* Filter & Search Toolbar */}
      <div className="mt-4 flex flex-col gap-3 rounded-2xl bg-admin-card p-3.5 ring-1 ring-admin-border xl:flex-row xl:items-center xl:justify-between">
        <div className="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
          {/* Search */}
          <div role="search" className="relative flex-1 sm:max-w-sm">
            <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
            <input
              type="search"
              value={searchDraft}
              onChange={(e) => setSearchDraft(e.target.value)}
              placeholder={u.filters.searchPlaceholder}
              aria-label={u.filters.searchLabel}
              className="h-9 w-full rounded-xl border border-admin-border bg-white pr-8 pl-9 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 [&::-webkit-search-cancel-button]:hidden"
            />
            {searchDraft && (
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

          {/* Role & Plan dropdowns */}
          <div className="flex items-center gap-2">
            <select
              aria-label={u.filters.roleLabel}
              value={role}
              onChange={(e) => updateParams({ role: e.target.value || undefined, page: undefined })}
              className="h-9 rounded-xl border border-admin-border bg-white px-2.5 text-xs font-medium text-slate-700 outline-none focus:border-admin-primary"
            >
              <option value="">{u.filters.allRoles}</option>
              <option value="user">{u.roles.user}</option>
              <option value="admin">{u.roles.admin}</option>
            </select>

            <select
              aria-label={u.filters.planLabel}
              value={planCode}
              onChange={(e) => updateParams({ plan: e.target.value || undefined, page: undefined })}
              className="h-9 rounded-xl border border-admin-border bg-white px-2.5 text-xs font-medium text-slate-700 outline-none focus:border-admin-primary"
            >
              <option value="">{u.filters.allPlans}</option>
              {plans.map((plan) => (
                <option key={plan.id} value={plan.code.toLowerCase()}>
                  {plan.name}
                </option>
              ))}
            </select>
          </div>
        </div>

        {/* Status pills + Online toggle */}
        <div className="flex flex-wrap items-center justify-between gap-3 xl:justify-end">
          <div className="flex flex-wrap items-center gap-1.5">
            {statusChips.map((chip) => {
              const active = status === chip.value
              return (
                <button
                  key={chip.value || 'all'}
                  type="button"
                  onClick={() => updateParams({ status: chip.value || undefined, page: undefined })}
                  className={cn(
                    'inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium transition-colors',
                    active
                      ? 'bg-admin-primary-light font-semibold text-admin-primary-strong ring-1 ring-admin-primary-border'
                      : 'text-slate-600 hover:bg-slate-100',
                  )}
                >
                  {chip.dot && <span aria-hidden="true" className={cn('size-2 rounded-full', chip.dot)} />}
                  {chip.label}
                </button>
              )
            })}
          </div>

          <span aria-hidden="true" className="hidden h-5 w-px bg-slate-200 sm:inline-block" />

          {/* Online toggle switch */}
          <button
            type="button"
            role="switch"
            aria-checked={onlineOnly}
            onClick={() => updateParams({ online: onlineOnly ? undefined : '1', page: undefined })}
            className="inline-flex items-center gap-2.5 rounded-xl px-1 py-1 text-xs font-semibold text-slate-700 select-none"
          >
            <span className={cn('inline-flex items-center gap-1.5', onlineOnly ? 'text-emerald-700' : 'text-slate-600')}>
              {u.filters.onlineOnly}
            </span>
            <span
              aria-hidden="true"
              className={cn(
                'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors',
                onlineOnly ? 'bg-emerald-500' : 'bg-slate-300',
              )}
            >
              <span
                className={cn(
                  'inline-block size-4.5 rounded-full bg-white shadow-xs transition-transform',
                  onlineOnly ? 'translate-x-5.5' : 'translate-x-1',
                )}
              />
            </span>
          </button>
        </div>
      </div>

      {/* Bulk action bar */}
      {selectedIds.length > 0 && (
        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-slate-900 px-4 py-2.5 text-white shadow-sm">
          <span className="text-xs font-semibold">{u.bulk.selected(selectedIds.length)}</span>
          <div className="flex flex-wrap items-center gap-2">
            {status === 'trashed' ? (
              <button
                type="button"
                disabled={bulkMutation.isPending}
                onClick={() => bulkMutation.mutate('restore')}
                className="h-8 rounded-lg bg-emerald-500 px-3 text-xs font-semibold text-white hover:bg-emerald-600"
              >
                {u.bulk.restore}
              </button>
            ) : (
              <>
                <button
                  type="button"
                  disabled={bulkMutation.isPending}
                  onClick={() => bulkMutation.mutate('activate')}
                  className="h-8 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                >
                  {u.bulk.activate}
                </button>
                <button
                  type="button"
                  disabled={bulkMutation.isPending}
                  onClick={() => bulkMutation.mutate('suspend')}
                  className="h-8 rounded-lg bg-amber-500 px-3 text-xs font-semibold text-white hover:bg-amber-600"
                >
                  {u.bulk.suspend}
                </button>
                <button
                  type="button"
                  disabled={bulkMutation.isPending}
                  onClick={() => bulkMutation.mutate('ban')}
                  className="h-8 rounded-lg bg-rose-600 px-3 text-xs font-semibold text-white hover:bg-rose-700"
                >
                  {u.bulk.ban}
                </button>
                <button
                  type="button"
                  disabled={bulkMutation.isPending}
                  onClick={() => bulkMutation.mutate('delete')}
                  className="h-8 rounded-lg bg-white/15 px-3 text-xs font-semibold text-white hover:bg-white/25"
                >
                  {u.bulk.delete}
                </button>
              </>
            )}
            <button
              type="button"
              onClick={() => setSelectedIds([])}
              className="h-8 rounded-lg px-2.5 text-xs text-slate-300 hover:text-white"
            >
              {u.bulk.clear}
            </button>
          </div>
        </div>
      )}

      {/* Main Table Container */}
      <div className={cn('mt-4 overflow-hidden rounded-2xl bg-admin-card ring-1 ring-admin-border', usersQuery.isPlaceholderData && 'opacity-70')}>
        {usersQuery.isPending ? (
          <div className="space-y-3 p-5">
            {Array.from({ length: 5 }, (_, i) => (
              <Skeleton key={i} className="h-14 w-full rounded-xl" />
            ))}
          </div>
        ) : usersQuery.isError ? (
          <div className="flex flex-col items-center px-6 py-12 text-center">
            <span className="grid size-11 place-items-center rounded-xl bg-rose-50 text-rose-600">
              <AlertTriangle aria-hidden="true" className="size-5" />
            </span>
            <p className="mt-3 text-sm font-semibold text-admin-fg">{u.table.loadFailed}</p>
            <p className="mt-1 text-xs text-admin-muted">{apiErrorMessage(usersQuery.error)}</p>
            <button
              type="button"
              onClick={() => usersQuery.refetch()}
              className="mt-4 inline-flex h-9 items-center gap-1.5 rounded-xl border border-admin-border bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <RotateCw aria-hidden="true" className={cn('size-3.5', usersQuery.isFetching && 'animate-spin')} />
              {t.common.retry}
            </button>
          </div>
        ) : rows.length === 0 ? (
          <div className="flex flex-col items-center px-6 py-14 text-center">
            <span className="grid size-12 place-items-center rounded-2xl bg-slate-100 text-admin-muted">
              <UsersIcon aria-hidden="true" className="size-6" />
            </span>
            <p className="mt-3 text-sm font-semibold text-admin-fg">
              {hasFilters ? u.table.noMatchTitle : u.table.emptyTitle}
            </p>
            <p className="mt-1 max-w-sm text-xs text-admin-muted">
              {hasFilters ? u.table.noMatchBody : u.table.emptyBody}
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
                {u.filters.clearFilters}
              </button>
            ) : (
              <button
                type="button"
                onClick={() => setFormState({ open: true, user: null })}
                className="mt-4 inline-flex h-9 items-center gap-1.5 rounded-xl bg-admin-primary px-3.5 text-xs font-semibold text-white hover:bg-admin-primary-hover"
              >
                <Plus aria-hidden="true" className="size-4" /> {u.addUser}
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
                    <th scope="col" className="w-11 px-4 py-3.5">
                      <input
                        type="checkbox"
                        checked={allOnPageSelected}
                        onChange={toggleSelectAll}
                        aria-label={u.table.selectAll}
                        className="size-4 rounded border-slate-300 text-admin-primary focus:ring-admin-primary/40"
                      />
                    </th>
                    <th scope="col" className="px-4 py-3.5">{u.table.colUser}</th>
                    <th scope="col" className="px-4 py-3.5">{u.table.colRoleSecurity}</th>
                    <th scope="col" className="px-4 py-3.5">{u.table.colPlanWallet}</th>
                    <th scope="col" className="px-4 py-3.5">{u.table.colLastLogin}</th>
                    <th scope="col" className="px-4 py-3.5">{u.table.colStatus}</th>
                    <th scope="col" className="px-4 py-3.5 text-right">{u.table.colActions}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rows.map((user) => {
                    const checked = selectedIds.includes(user.id)
                    return (
                      <tr key={user.id} className={cn('transition-colors hover:bg-slate-50/70', checked && 'bg-admin-primary-light/30')}>
                        <td className="px-4 py-3.5">
                          <input
                            type="checkbox"
                            checked={checked}
                            onChange={() => toggleRow(user.id)}
                            aria-label={u.table.selectRow(user.name)}
                            className="size-4 rounded border-slate-300 text-admin-primary focus:ring-admin-primary/40"
                          />
                        </td>

                        {/* User cell with Avatar + Online Green Dot + Verified + Google */}
                        <td className="px-4 py-3.5">
                          <div className="flex items-center gap-3">
                            <UserAvatar name={user.name} avatarUrl={user.avatar_url} isOnline={user.is_online} size="md" />
                            <div className="min-w-0 flex-1">
                              <div className="flex items-center gap-2">
                                <button
                                  type="button"
                                  onClick={() => setProfileUser(user)}
                                  className="truncate font-semibold text-admin-fg hover:text-admin-primary-strong"
                                >
                                  {user.name}
                                </button>
                                <div className="flex shrink-0 items-center gap-1">
                                  {user.email_verified && (
                                    <span title={u.table.verifiedTooltip}>
                                      <CheckCircle2 aria-hidden="true" className="size-4 fill-emerald-500 text-white" />
                                    </span>
                                  )}
                                  {user.has_google && <GoogleBadge title={u.table.googleLinked} />}
                                </div>
                              </div>
                              <p className="truncate text-xs text-admin-muted">{user.email}</p>
                            </div>
                          </div>
                        </td>

                        {/* Role & 2FA */}
                        <td className="px-4 py-3.5">
                          <div className="flex flex-col items-start gap-1">
                            <UserRoleBadge role={user.role} />
                            {user.two_factor_enabled ? (
                              <span className="inline-flex items-center gap-1 text-xs font-medium text-slate-600">
                                <ShieldCheck aria-hidden="true" className="size-3.5 text-slate-500" />
                                {u.table.twoFaOn}
                              </span>
                            ) : (
                              <span className="inline-flex items-center gap-1 text-xs font-medium text-amber-600">
                                <ShieldAlert aria-hidden="true" className="size-3.5" />
                                {u.table.twoFaOff}
                              </span>
                            )}
                          </div>
                        </td>

                        {/* Plan & Credits */}
                        <td className="px-4 py-3.5">
                          <div className="flex flex-col items-start gap-1">
                            <UserPlanBadge code={user.plan.code} name={user.plan.name} />
                            <span className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700 tabular-nums">
                              <span
                                aria-hidden="true"
                                className={cn(
                                  'size-1.5 rounded-full',
                                  user.credits.available > 0 ? 'bg-violet-500' : 'bg-slate-300',
                                )}
                              />
                              {u.table.creditsCount(formatNumber(user.credits.available))}
                            </span>
                          </div>
                        </td>

                        {/* Last Login & IP */}
                        <td className="px-4 py-3.5 whitespace-nowrap">
                          <div className="flex flex-col gap-0.5">
                            <span className="text-xs font-semibold text-admin-fg tabular-nums">
                              {user.last_login_at ? formatDateTime(user.last_login_at) : u.table.noLoginYet}
                            </span>
                            <span className="inline-flex items-center gap-1 font-mono text-2xs text-admin-muted">
                              <MapPin aria-hidden="true" className="size-3 text-slate-400" />
                              {user.last_login_ip || u.table.noIp}
                            </span>
                          </div>
                        </td>

                        {/* Status */}
                        <td className="px-4 py-3.5">
                          <UserStatusBadge status={user.status} isTrashed={user.is_trashed} />
                        </td>

                        {/* Actions */}
                        <td className="px-4 py-3.5">
                          <UserRowActions
                            user={user}
                            onView={() => setProfileUser(user)}
                            onEdit={() => setFormState({ open: true, user })}
                            onAdjustCredits={() => setCreditsUser(user)}
                            onRestore={() => restoreMutation.mutate(user)}
                            onToggleSuspend={() =>
                              statusMutation.mutate({
                                user,
                                nextStatus: user.status === 'Active' ? 'Suspended' : 'Active',
                              })
                            }
                            onBan={() => setConfirmAction({ type: 'ban', user })}
                            onRevokeSessions={() => revokeMutation.mutate(user)}
                            onDelete={() =>
                              setConfirmAction({
                                type: user.is_trashed ? 'forceDelete' : 'softDelete',
                                user,
                              })
                            }
                          />
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {/* Mobile & Tablet Cards */}
            <ul className="divide-y divide-slate-100 lg:hidden">
              {rows.map((user) => (
                <li key={user.id} className="p-4">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                      <input
                        type="checkbox"
                        checked={selectedIds.includes(user.id)}
                        onChange={() => toggleRow(user.id)}
                        aria-label={u.table.selectRow(user.name)}
                        className="size-4 shrink-0 rounded border-slate-300 text-admin-primary"
                      />
                      <UserAvatar name={user.name} avatarUrl={user.avatar_url} isOnline={user.is_online} size="md" />
                      <div className="min-w-0">
                        <div className="flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => setProfileUser(user)}
                            className="truncate text-sm font-semibold text-admin-fg"
                          >
                            {user.name}
                          </button>
                          {user.email_verified && <CheckCircle2 aria-hidden="true" className="size-3.5 shrink-0 fill-emerald-500 text-white" />}
                          {user.has_google && <GoogleBadge title={u.table.googleLinked} />}
                        </div>
                        <p className="truncate text-xs text-admin-muted">{user.email}</p>
                      </div>
                    </div>
                    <UserStatusBadge status={user.status} isTrashed={user.is_trashed} />
                  </div>

                  <div className="mt-3 flex flex-wrap items-center gap-2 text-xs">
                    <UserRoleBadge role={user.role} />
                    <UserPlanBadge code={user.plan.code} name={user.plan.name} />
                    <span className="font-medium text-slate-700 tabular-nums">
                      {u.table.creditsCount(formatNumber(user.credits.available))}
                    </span>
                    <span className="text-admin-muted">·</span>
                    <span className={user.two_factor_enabled ? 'text-slate-600' : 'text-amber-600'}>
                      {user.two_factor_enabled ? u.table.twoFaOn : u.table.twoFaOff}
                    </span>
                  </div>

                  <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-admin-muted">
                    <span>
                      {user.last_login_at ? formatDateTime(user.last_login_at) : u.table.noLoginYet}
                      {user.last_login_ip ? ` · ${user.last_login_ip}` : ''}
                    </span>
                  </div>

                  <div className="mt-3 flex items-center justify-end">
                    <UserRowActions
                      user={user}
                      onView={() => setProfileUser(user)}
                      onEdit={() => setFormState({ open: true, user })}
                      onAdjustCredits={() => setCreditsUser(user)}
                      onRestore={() => restoreMutation.mutate(user)}
                      onToggleSuspend={() =>
                        statusMutation.mutate({
                          user,
                          nextStatus: user.status === 'Active' ? 'Suspended' : 'Active',
                        })
                      }
                      onBan={() => setConfirmAction({ type: 'ban', user })}
                      onRevokeSessions={() => revokeMutation.mutate(user)}
                      onDelete={() =>
                        setConfirmAction({
                          type: user.is_trashed ? 'forceDelete' : 'softDelete',
                          user,
                        })
                      }
                    />
                  </div>
                </li>
              ))}
            </ul>
          </>
        )}
      </div>

      {/* Pagination Footer */}
      {meta && meta.total > 0 && (
        <div className="mt-4 flex flex-col items-center justify-between gap-3 text-xs text-admin-muted sm:flex-row">
          <p className="font-medium">
            {u.table.showing(fromIdx, toIdx, formatNumber(meta.total))}
          </p>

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

      {/* Profile Modal (3 tabs) */}
      <UserProfileModal
        userId={profileUser?.id ?? null}
        initialUser={profileUser}
        onClose={() => setProfileUser(null)}
        onEdit={(target) => setFormState({ open: true, user: target })}
        onAdjustCredits={(target) => setCreditsUser(target)}
      />

      {/* Create / Edit Modal */}
      <UserFormDialog
        open={formState.open}
        user={formState.open ? formState.user : null}
        plans={plans}
        onClose={() => setFormState({ open: false })}
        onSaved={(saved) => {
          if (profileUser && profileUser.id === saved.id) setProfileUser(saved)
        }}
      />

      {/* Adjust Credits Modal */}
      <AdjustCreditsDialog user={creditsUser} onClose={() => setCreditsUser(null)} />

      {/* Confirmations */}
      <ConfirmDeleteDialog
        open={confirmAction !== null}
        title={
          confirmAction?.type === 'forceDelete'
            ? u.confirm.forceDeleteTitle
            : confirmAction?.type === 'ban'
              ? u.confirm.banTitle
              : u.confirm.softDeleteTitle
        }
        description={
          confirmAction
            ? confirmAction.type === 'forceDelete'
              ? u.confirm.forceDeleteBody(confirmAction.user.name)
              : confirmAction.type === 'ban'
                ? u.confirm.banBody(confirmAction.user.name)
                : u.confirm.softDeleteBody(confirmAction.user.name)
            : ''
        }
        confirmLabel={
          confirmAction?.type === 'forceDelete'
            ? u.confirm.forceDeleteBtn
            : confirmAction?.type === 'ban'
              ? u.confirm.banBtn
              : u.confirm.softDeleteBtn
        }
        onCancel={() => setConfirmAction(null)}
        onConfirm={() => {
          if (!confirmAction) return
          if (confirmAction.type === 'ban') {
            statusMutation.mutate({ user: confirmAction.user, nextStatus: 'Banned' })
          } else {
            deleteMutation.mutate({ user: confirmAction.user, force: confirmAction.type === 'forceDelete' })
          }
        }}
      />
    </AdminPage>
  )
}

function UserRowActions({
  user,
  onView,
  onEdit,
  onAdjustCredits,
  onRestore,
  onToggleSuspend,
  onBan,
  onRevokeSessions,
  onDelete,
}: {
  user: AdminUser
  onView: () => void
  onEdit: () => void
  onAdjustCredits: () => void
  onRestore: () => void
  onToggleSuspend: () => void
  onBan: () => void
  onRevokeSessions: () => void
  onDelete: () => void
}) {
  const u = useT().admin.users

  return (
    <div className="flex items-center justify-end gap-1.5">
      {user.is_trashed ? (
        <button
          type="button"
          onClick={onRestore}
          className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700"
        >
          <RotateCcw aria-hidden="true" className="size-3.5" />
          {u.table.restore}
        </button>
      ) : (
        <button
          type="button"
          onClick={onView}
          className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white shadow-xs transition hover:bg-slate-800"
        >
          <Eye aria-hidden="true" className="size-3.5" />
          {u.table.viewProfile}
        </button>
      )}

      {!user.is_trashed && (
        <button
          type="button"
          onClick={onToggleSuspend}
          title={user.status === 'Active' ? u.table.suspend : u.table.activate}
          aria-label={user.status === 'Active' ? u.table.suspend : u.table.activate}
          className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800"
        >
          {user.status === 'Active' ? <Lock aria-hidden="true" className="size-3.5" /> : <Unlock aria-hidden="true" className="size-3.5 text-emerald-600" />}
        </button>
      )}

      <button
        type="button"
        onClick={onDelete}
        title={user.is_trashed ? u.table.forceDelete : u.table.softDelete}
        aria-label={user.is_trashed ? u.table.forceDelete : u.table.softDelete}
        className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-rose-500 transition hover:border-rose-200 hover:bg-rose-50"
      >
        <Trash2 aria-hidden="true" className="size-3.5" />
      </button>

      <Dropdown
        trigger={
          <button
            type="button"
            aria-label={u.table.moreActions(user.name)}
            className="grid size-8 place-items-center rounded-lg border border-admin-border bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-800"
          >
            <MoreHorizontal aria-hidden="true" className="size-4" />
          </button>
        }
      >
        <DropdownItem onClick={onView}>
          <Eye aria-hidden="true" /> {u.table.viewProfile}
        </DropdownItem>
        <DropdownItem onClick={onEdit}>
          <Pencil aria-hidden="true" /> {u.table.edit}
        </DropdownItem>
        <DropdownItem onClick={onAdjustCredits}>
          <Coins aria-hidden="true" /> {u.table.adjustCredits}
        </DropdownItem>
        <DropdownSeparator />
        {!user.is_trashed && (
          <>
            <DropdownItem onClick={onRevokeSessions}>
              <LogOut aria-hidden="true" /> {u.table.revokeSessions}
            </DropdownItem>
            {user.status !== 'Banned' && (
              <DropdownItem tone="danger" onClick={onBan}>
                <Ban aria-hidden="true" /> {u.table.ban}
              </DropdownItem>
            )}
          </>
        )}
        {user.is_trashed ? (
          <DropdownItem onClick={onRestore}>
            <RotateCcw aria-hidden="true" /> {u.table.restore}
          </DropdownItem>
        ) : (
          <DropdownItem tone="danger" onClick={onDelete}>
            <Trash2 aria-hidden="true" /> {u.table.softDelete}
          </DropdownItem>
        )}
      </Dropdown>
    </div>
  )
}

export default AdminUsers
