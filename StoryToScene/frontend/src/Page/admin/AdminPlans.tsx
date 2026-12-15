import { useMemo, useState, type ReactNode } from 'react'
import { Tooltip } from '@base-ui/react/tooltip'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  ChevronLeft,
  ChevronRight,
  CircleCheck,
  CirclePause,
  Eye,
  FlaskConical,
  Gauge,
  LoaderCircle,
  Package,
  PackageSearch,
  Pencil,
  Plus,
  Power,
  PowerOff,
  RotateCw,
  Search,
  Trash2,
  X,
  type LucideIcon,
} from 'lucide-react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { deletePlan, fetchAdminPlans, planKeys, setPlanActive, type AdminPlan } from '@/features/admin/api/plans-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { PlanDetailDialog } from '@/features/admin/components/plans/PlanDetailDialog'
import { PlanFormDialog } from '@/features/admin/components/plans/PlanFormDialog'
import { PlanStatusBadge } from '@/features/admin/components/plans/PlanStatusBadge'
import { aiLimitFields, formatDate, formatDuration, formatLimit, formatNumber, formatPrice, projectLimitFields } from '@/features/admin/lib/plan-format'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'
import { useT } from '@/i18n'

const PAGE_SIZE = 8

type StatusFilter = '' | 'active' | 'inactive'

const statusTabs: { value: StatusFilter; label: 'filterAll' | 'filterActive' | 'filterInactive' }[] = [
  { value: '', label: 'filterAll' },
  { value: 'active', label: 'filterActive' },
  { value: 'inactive', label: 'filterInactive' },
]

/** Bỏ dấu tiếng Việt để tìm "chuyen nghiep" vẫn ra "Chuyên nghiệp". */
const normalize = (text: string) =>
  text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .trim()

type FormState = { open: false } | { open: true; plan: AdminPlan | null }

/** Quản trị – Quản lý gói cước (/admin/plans). */
function AdminPlans() {
  const t = useT()
  const p = t.admin.plans
  const queryClient = useQueryClient()
  const [searchParams, setSearchParams] = useSearchParams()
  const q = searchParams.get('q') ?? ''
  const rawStatus = searchParams.get('status')
  const status: StatusFilter = rawStatus === 'active' || rawStatus === 'inactive' ? rawStatus : ''
  const requestedPage = Math.max(1, Number(searchParams.get('page')) || 1)

  const [form, setForm] = useState<FormState>({ open: false })
  const [viewing, setViewing] = useState<AdminPlan | null>(null)
  const [toDelete, setToDelete] = useState<AdminPlan | null>(null)

  const plans = useQuery({ queryKey: planKeys.all, queryFn: fetchAdminPlans })

  const toggle = useMutation({
    mutationFn: (plan: AdminPlan) => setPlanActive(plan.id, !plan.is_active),
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: planKeys.all })
      toast.success(saved.is_active ? p.activated(saved.name) : p.deactivated(saved.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, p.toggleFailed)),
  })

  const remove = useMutation({
    mutationFn: (plan: AdminPlan) => deletePlan(plan.id),
    onSuccess: (_, plan) => {
      queryClient.invalidateQueries({ queryKey: planKeys.all })
      toast.success(p.deleted(plan.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, p.deleteFailed)),
  })

  const update = (next: Record<string, string | undefined>, replace = false) => {
    const merged = new URLSearchParams(searchParams)
    for (const [key, value] of Object.entries(next)) {
      if (value) merged.set(key, value)
      else merged.delete(key)
    }
    setSearchParams(merged, { replace })
  }

  const all = useMemo(() => [...(plans.data ?? [])].sort((a, b) => a.id - b.id), [plans.data])
  const stats = useMemo(() => {
    const active = all.filter((plan) => plan.is_active).length
    return { total: all.length, active, inactive: all.length - active }
  }, [all])

  const filtered = useMemo(() => {
    const needle = normalize(q)
    return all.filter((plan) => {
      if (status === 'active' && !plan.is_active) return false
      if (status === 'inactive' && plan.is_active) return false
      return !needle || normalize(plan.name).includes(needle) || normalize(plan.code).includes(needle)
    })
  }, [all, q, status])

  const lastPage = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE))
  const page = Math.min(requestedPage, lastPage)
  const rows = filtered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE)
  const hasFilter = Boolean(q || status)
  const togglingId = toggle.isPending ? toggle.variables?.id : undefined
  const deletingId = remove.isPending ? remove.variables?.id : undefined

  const actions = {
    onView: setViewing,
    onEdit: (plan: AdminPlan) => setForm({ open: true, plan }),
    onToggle: (plan: AdminPlan) => toggle.mutate(plan),
    onDelete: setToDelete,
  }

  const addButton = (
    <button
      type="button"
      onClick={() => setForm({ open: true, plan: null })}
      className="inline-flex h-10 items-center gap-2 rounded-xl bg-admin-primary px-4 text-sm font-semibold text-admin-primary-foreground shadow-sm hover:bg-admin-primary-hover"
    >
      <Plus aria-hidden="true" className="size-4" /> {p.add}
    </button>
  )

  return (
    <AdminPage
      title={p.title}
      description={p.description}
      actions={addButton}
    >
      {/* Chưa có API quản trị gói cước → đang chạy dữ liệu mẫu */}
      <p className="mb-4 flex items-start gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-[13px] leading-5 text-amber-800 ring-1 ring-amber-100">
        <FlaskConical aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
        <span>
          <strong className="font-semibold">{p.demoLead}</strong> {p.demoBody}
        </span>
      </p>

      {/* Thẻ thống kê */}
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <StatCard icon={Package} label={p.statTotal} value={stats.total} loading={plans.isPending} tone="slate" />
        <StatCard icon={CircleCheck} label={p.statActive} value={stats.active} loading={plans.isPending} tone="jade" />
        <StatCard icon={CirclePause} label={p.statInactive} value={stats.inactive} loading={plans.isPending} tone="amber" />
      </div>

      {/* Bộ lọc */}
      <div className="mt-4 flex flex-col gap-3 rounded-2xl bg-admin-card p-3 ring-1 ring-admin-border md:flex-row md:items-center md:justify-between">
        <div role="tablist" aria-label={p.filterLabel} className="flex gap-1 overflow-x-auto">
          {statusTabs.map((tab) => {
            const count = tab.value === 'active' ? stats.active : tab.value === 'inactive' ? stats.inactive : stats.total
            const selected = status === tab.value
            return (
              <button
                key={tab.value}
                type="button"
                role="tab"
                aria-selected={selected}
                onClick={() => update({ status: tab.value || undefined, page: undefined })}
                className={cn(
                  'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors',
                  selected ? 'bg-admin-primary-light text-admin-primary-strong' : 'text-slate-600 hover:bg-slate-100',
                )}
              >
                {p[tab.label]}
                {!plans.isPending && (
                  <span className={cn('rounded-full px-1.5 text-xs leading-5 font-semibold', selected ? 'bg-admin-primary-soft text-admin-primary-strong' : 'bg-slate-100 text-admin-muted')}>{count}</span>
                )}
              </button>
            )
          })}
        </div>
        <div role="search" className="relative md:w-72">
          <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
          <input
            type="search"
            value={q}
            onChange={(e) => update({ q: e.target.value || undefined, page: undefined }, true)}
            placeholder={p.searchPlaceholder}
            aria-label={p.searchLabel}
            className="h-9 w-full rounded-lg border border-admin-border pr-3 pl-9 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 [&::-webkit-search-cancel-button]:hidden"
          />
          {q && (
            <button type="button" onClick={() => update({ q: undefined, page: undefined }, true)} aria-label={p.clearSearch} className="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700">
              <X aria-hidden="true" className="size-3.5" />
            </button>
          )}
        </div>
      </div>

      {/* Danh sách */}
      <div className="mt-4 overflow-hidden rounded-2xl bg-admin-card ring-1 ring-admin-border">
        {plans.isPending ? (
          <TableSkeleton />
        ) : plans.isError ? (
          <StateMessage
            icon={<AlertTriangle aria-hidden="true" className="size-6" />}
            tone="rose"
            title={p.loadFailed}
            description={apiErrorMessage(plans.error)}
            action={
              <button type="button" onClick={() => plans.refetch()} disabled={plans.isFetching} className="inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-semibold text-slate-700 ring-1 ring-admin-border hover:bg-admin-bg disabled:opacity-50">
                <RotateCw aria-hidden="true" className={cn('size-4', plans.isFetching && 'animate-spin')} /> {t.common.retry}
              </button>
            }
          />
        ) : rows.length === 0 ? (
          hasFilter ? (
            <StateMessage
              icon={<PackageSearch aria-hidden="true" className="size-6" />}
              title={p.noMatchTitle}
              description={q ? p.noMatchQuery(q) : p.noMatchStatus}
              action={
                <button type="button" onClick={() => update({ q: undefined, status: undefined, page: undefined })} className="text-sm font-semibold text-admin-primary-strong hover:underline">
                  {p.clearFilters}
                </button>
              }
            />
          ) : (
            <StateMessage
              icon={<Package aria-hidden="true" className="size-6" />}
              title={p.emptyTitle}
              description={p.emptyBody}
              action={addButton}
            />
          )
        ) : (
          <>
            {/* Tablet & desktop: bảng (cột phụ ẩn bớt ở màn hẹp, xem đủ trong tooltip "Hạn mức") */}
            <div className="hidden overflow-x-auto md:block">
              <table className="w-full text-left text-sm">
                <thead className="border-b border-admin-border bg-admin-bg text-xs font-semibold tracking-[0.04em] whitespace-nowrap text-admin-muted uppercase">
                  <tr>
                    <th scope="col" className="w-12 px-3 py-3 pl-4">ID</th>
                    <th scope="col" className="hidden px-3 py-3 lg:table-cell">{p.colCode}</th>
                    <th scope="col" className="px-3 py-3">{p.colName}</th>
                    <th scope="col" className="px-3 py-3 text-right">{p.colPrice}</th>
                    <th scope="col" className="hidden px-3 py-3 text-right lg:table-cell">{p.colDuration}</th>
                    <th scope="col" className="px-3 py-3 text-right" title={p.colProjectsTitle}>{p.colProjects}</th>
                    <th scope="col" className="hidden px-3 py-3 text-right xl:table-cell" title={p.colWordsTitle}>{p.colWords}</th>
                    <th scope="col" className="px-3 py-3">{p.colStatus}</th>
                    <th scope="col" className="hidden px-3 py-3 xl:table-cell">{p.colCreated}</th>
                    <th scope="col" className="px-3 py-3 pr-4 text-right">{p.colActions}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rows.map((plan) => (
                    <tr key={plan.id} className={cn('hover:bg-admin-bg/60', deletingId === plan.id && 'pointer-events-none opacity-50')}>
                      <td className="px-3 py-3 pl-4 text-slate-400 tabular-nums">#{plan.id}</td>
                      <td className="hidden px-3 py-3 lg:table-cell">
                        <CodeChip code={plan.code} />
                      </td>
                      <td className="px-3 py-3">
                        <div className="flex items-center gap-1.5">
                          <button type="button" onClick={() => setViewing(plan)} className="truncate text-left font-semibold text-admin-fg hover:text-admin-primary-strong">
                            {plan.name}
                          </button>
                          <LimitsTooltip plan={plan} />
                        </div>
                        <div className="mt-0.5 lg:hidden">
                          <CodeChip code={plan.code} />
                        </div>
                      </td>
                      <td className="px-3 py-3 text-right whitespace-nowrap">
                        <span className={cn('font-semibold tabular-nums', plan.price_vnd === 0 ? 'text-admin-primary-strong' : 'text-admin-fg')}>{formatPrice(plan.price_vnd)}</span>
                        <p className="text-xs text-slate-400 lg:hidden">/ {formatDuration(plan.duration_days)}</p>
                      </td>
                      <td className="hidden px-3 py-3 text-right whitespace-nowrap text-slate-600 tabular-nums lg:table-cell">{formatDuration(plan.duration_days)}</td>
                      <td className="px-3 py-3 text-right text-slate-600 tabular-nums">{formatNumber(plan.max_active_projects)}</td>
                      <td className="hidden px-3 py-3 text-right whitespace-nowrap text-slate-600 tabular-nums xl:table-cell">{formatNumber(plan.max_story_words)}</td>
                      <td className="px-3 py-3">
                        <PlanStatusBadge active={plan.is_active} />
                      </td>
                      <td className="hidden px-3 py-3 whitespace-nowrap text-admin-muted xl:table-cell">{formatDate(plan.created_at)}</td>
                      <td className="px-3 py-3 pr-4">
                        <RowActions plan={plan} toggling={togglingId === plan.id} {...actions} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            {/* Điện thoại: thẻ */}
            <ul className="divide-y divide-slate-100 md:hidden">
              {rows.map((plan) => (
                <li key={plan.id} className={cn('p-4', deletingId === plan.id && 'opacity-50')}>
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <button type="button" onClick={() => setViewing(plan)} className="text-left font-semibold leading-6 text-admin-fg">
                        {plan.name}
                      </button>
                      <div className="mt-0.5 flex items-center gap-2 text-xs text-slate-400">
                        <span>#{plan.id}</span>
                        <CodeChip code={plan.code} />
                      </div>
                    </div>
                    <PlanStatusBadge active={plan.is_active} />
                  </div>
                  <p className="mt-2 text-sm">
                    <span className="font-bold text-admin-fg">{formatPrice(plan.price_vnd)}</span>
                    <span className="text-admin-muted"> / {formatDuration(plan.duration_days)}</span>
                  </p>
                  <p className="mt-1 text-xs text-admin-muted">
                    {p.rowSummary(formatNumber(plan.max_active_projects), formatNumber(plan.max_story_words), formatDate(plan.created_at))}
                  </p>
                  <RowActions plan={plan} toggling={togglingId === plan.id} {...actions} className="mt-3 justify-start" />
                </li>
              ))}
            </ul>
          </>
        )}
      </div>

      {!plans.isPending && filtered.length > 0 && (
        <nav aria-label={p.pagination} className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600">
          <span>
            {p.showing((page - 1) * PAGE_SIZE + 1, Math.min(page * PAGE_SIZE, filtered.length), filtered.length)}
          </span>
          {lastPage > 1 && (
            <div className="flex items-center gap-2">
              <button type="button" disabled={page <= 1} onClick={() => update({ page: page - 1 > 1 ? String(page - 1) : undefined })} className="inline-flex h-9 items-center gap-1 rounded-lg px-3 ring-1 ring-admin-border hover:bg-admin-card disabled:opacity-40">
                <ChevronLeft aria-hidden="true" className="size-4" /> {p.prev}
              </button>
              <span className="px-1 tabular-nums">
                {page}/{lastPage}
              </span>
              <button type="button" disabled={page >= lastPage} onClick={() => update({ page: String(page + 1) })} className="inline-flex h-9 items-center gap-1 rounded-lg px-3 ring-1 ring-admin-border hover:bg-admin-card disabled:opacity-40">
                {p.next} <ChevronRight aria-hidden="true" className="size-4" />
              </button>
            </div>
          )}
        </nav>
      )}

      <PlanFormDialog open={form.open} plan={form.open ? form.plan : null} onClose={() => setForm({ open: false })} />

      <PlanDetailDialog
        plan={viewing}
        onClose={() => setViewing(null)}
        onEdit={(plan) => {
          setViewing(null)
          setForm({ open: true, plan })
        }}
      />

      <ConfirmDeleteDialog
        open={toDelete !== null}
        title={p.confirmTitle}
        description={
          toDelete
            ? p.confirmBody(toDelete.name, toDelete.code)
            : ''
        }
        confirmLabel={p.confirmLabel}
        onCancel={() => setToDelete(null)}
        onConfirm={() => {
          if (toDelete) remove.mutate(toDelete)
          setToDelete(null)
        }}
      />
    </AdminPage>
  )
}

/* --------------------------------- Phụ trợ --------------------------------- */

const statTones = {
  slate: 'bg-slate-100 text-slate-600',
  jade: 'bg-admin-primary-light text-admin-primary-strong',
  amber: 'bg-amber-50 text-amber-700',
} as const

function StatCard({ icon: Icon, label, value, loading, tone }: { icon: LucideIcon; label: string; value: number; loading: boolean; tone: keyof typeof statTones }) {
  return (
    <div className="flex items-center gap-4 rounded-2xl bg-admin-card p-4 ring-1 ring-admin-border">
      <span className={cn('grid size-11 shrink-0 place-items-center rounded-xl', statTones[tone])}>
        <Icon aria-hidden="true" className="size-5" />
      </span>
      <div className="min-w-0">
        <p className="truncate text-[13px] text-admin-muted">{label}</p>
        {loading ? <span className="mt-1 block h-7 w-10 animate-pulse rounded-md bg-slate-100" /> : <p className="text-2xl leading-8 font-bold tracking-[-0.02em] text-admin-fg tabular-nums">{value}</p>}
      </div>
    </div>
  )
}

function CodeChip({ code }: { code: string }) {
  return <code className="inline-block max-w-40 truncate rounded-md bg-slate-100 px-1.5 py-0.5 align-middle font-mono text-xs text-slate-600">{code}</code>
}

/** Tooltip liệt kê đầy đủ hạn mức – tránh bảng quá rộng. */
function LimitsTooltip({ plan }: { plan: AdminPlan }) {
  const p = useT().admin.plans
  return (
    <Tooltip.Root>
      <Tooltip.Trigger
        delay={150}
        aria-label={p.viewLimits(plan.name)}
        className="grid size-6 shrink-0 place-items-center rounded-md text-slate-400 hover:bg-admin-primary-light hover:text-admin-primary-strong focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none"
      >
        <Gauge aria-hidden="true" className="size-3.5" />
      </Tooltip.Trigger>
      <Tooltip.Portal>
        <Tooltip.Positioner side="bottom" align="start" sideOffset={6} className="z-50">
          <Tooltip.Popup className="w-64 rounded-xl bg-slate-900 p-3 text-xs text-slate-200 shadow-xl">
            <p className="mb-2 font-semibold text-white">{p.limitsOf(plan.name)}</p>
            <dl className="flex flex-col gap-1.5">
              {[...projectLimitFields, ...aiLimitFields].map(({ key, label, unit, icon: Icon }) => (
                <div key={key} className="flex items-center gap-2">
                  <Icon aria-hidden="true" className="size-3.5 shrink-0 text-admin-primary-border" />
                  <dt className="min-w-0 flex-1 truncate text-slate-300">{label}</dt>
                  <dd className={cn('font-semibold tabular-nums', plan[key] === 0 ? 'text-admin-muted' : 'text-white')}>{formatLimit(plan[key], unit)}</dd>
                </div>
              ))}
            </dl>
          </Tooltip.Popup>
        </Tooltip.Positioner>
      </Tooltip.Portal>
    </Tooltip.Root>
  )
}

type RowActionsProps = {
  plan: AdminPlan
  toggling: boolean
  className?: string
  onView: (plan: AdminPlan) => void
  onEdit: (plan: AdminPlan) => void
  onToggle: (plan: AdminPlan) => void
  onDelete: (plan: AdminPlan) => void
}

function RowActions({ plan, toggling, className, onView, onEdit, onToggle, onDelete }: RowActionsProps) {
  const p = useT().admin.plans
  const icon = 'inline-flex size-8 items-center justify-center rounded-lg text-admin-muted transition-colors hover:bg-slate-100 hover:text-admin-fg disabled:opacity-50'
  const toggleLabel = plan.is_active ? p.deactivate : p.activate
  return (
    <div className={cn('flex items-center justify-end gap-0.5', className)}>
      <button type="button" onClick={() => onView(plan)} aria-label={p.viewDetailLabel(plan.name)} title={p.viewDetail} className={icon}>
        <Eye aria-hidden="true" className="size-4" />
      </button>
      <button type="button" onClick={() => onEdit(plan)} aria-label={p.editLabel(plan.name)} title={p.edit} className={icon}>
        <Pencil aria-hidden="true" className="size-4" />
      </button>
      <button
        type="button"
        onClick={() => onToggle(plan)}
        disabled={toggling}
        aria-label={`${toggleLabel} “${plan.name}”`}
        title={toggleLabel}
        className={cn(icon, plan.is_active ? 'hover:bg-amber-50 hover:text-amber-700' : 'text-admin-primary-strong hover:bg-admin-primary-light hover:text-admin-primary-strong')}
      >
        {toggling ? <LoaderCircle aria-hidden="true" className="size-4 animate-spin" /> : plan.is_active ? <PowerOff aria-hidden="true" className="size-4" /> : <Power aria-hidden="true" className="size-4" />}
      </button>
      <button type="button" onClick={() => onDelete(plan)} aria-label={p.deleteLabel(plan.name)} title={p.delete} className={cn(icon, 'hover:bg-red-50 hover:text-admin-danger')}>
        <Trash2 aria-hidden="true" className="size-4" />
      </button>
    </div>
  )
}

function TableSkeleton() {
  const p = useT().admin.plans
  return (
    <div aria-busy="true" aria-label={p.loadingList} className="divide-y divide-slate-100">
      <div className="h-11 bg-admin-bg" />
      {Array.from({ length: 5 }, (_, i) => (
        <div key={i} className="flex items-center gap-4 px-4 py-4">
          <span className="h-4 w-8 animate-pulse rounded bg-slate-100" />
          <span className="h-4 w-40 animate-pulse rounded bg-slate-100" />
          <span className="ml-auto h-4 w-20 animate-pulse rounded bg-slate-100" />
          <span className="hidden h-5 w-28 animate-pulse rounded-full bg-slate-100 sm:block" />
          <span className="hidden h-7 w-32 animate-pulse rounded-lg bg-slate-100 md:block" />
        </div>
      ))}
    </div>
  )
}

function StateMessage({ icon, title, description, action, tone = 'slate' }: { icon: ReactNode; title: string; description: string; action?: ReactNode; tone?: 'slate' | 'rose' }) {
  return (
    <div className="flex flex-col items-center px-6 py-12 text-center">
      <span className={cn('grid size-12 place-items-center rounded-2xl', tone === 'rose' ? 'bg-red-50 text-admin-danger' : 'bg-admin-primary-light text-admin-primary-strong')}>{icon}</span>
      <p className="mt-3 text-base font-semibold text-admin-fg">{title}</p>
      <p className="mt-1 max-w-md text-sm text-admin-muted">{description}</p>
      {action && <div className="mt-4">{action}</div>}
    </div>
  )
}

export default AdminPlans
