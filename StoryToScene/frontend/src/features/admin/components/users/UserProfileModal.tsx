import { useState, type ReactNode } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  BadgeCheck,
  Briefcase,
  CheckCircle2,
  Clock,
  Coins,
  FolderKanban,
  Globe,
  KeyRound,
  ListChecks,
  Lock,
  LogOut,
  Mail,
  Pencil,
  Shield,
  ShieldOff,
  User as UserIcon,
  X,
} from 'lucide-react'
import { toast } from 'sonner'
import {
  disableAdminUserTwoFactor,
  fetchAdminUserDetail,
  revokeAdminUserSessions,
  userKeys,
  type AdminUser,
  type AdminUserDetail,
} from '@/features/admin/api/users-api'
import { ErrorState, Skeleton } from '@/features/admin/components/ui'
import { ConfirmDeleteDialog } from '@/features/story/components/ConfirmDeleteDialog'
import { apiErrorMessage } from '@/lib/api'
import { formatNumber, intlLocale, useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { UserAvatar } from './UserAvatar'
import { UserPlanBadge, UserRoleBadge, UserStatusBadge } from './UserBadges'

type ProfileTab = 'security' | 'billing' | 'activity'

type UserProfileModalProps = {
  userId: number | null
  initialUser?: AdminUser | null
  onClose: () => void
  onEdit: (user: AdminUser) => void
  onAdjustCredits: (user: AdminUser) => void
}

function fmtDate(iso: string | null | undefined): string {
  if (!iso) return '—'
  return new Intl.DateTimeFormat(intlLocale(), {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'Asia/Ho_Chi_Minh',
  }).format(new Date(iso))
}

function fmtDateTime(iso: string | null | undefined): string {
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

function activityDotTone(action: string): string {
  const upper = action.toUpperCase()
  if (upper.includes('LOGIN') || upper.includes('CREATE') || upper.includes('RESTORE')) return 'bg-emerald-500'
  if (upper.includes('DELETE') || upper.includes('BAN') || upper.includes('SUSPEND')) return 'bg-rose-500'
  if (upper.includes('UPDATE') || upper.includes('STATUS') || upper.includes('CREDIT')) return 'bg-blue-500'
  return 'bg-violet-500'
}

export function UserProfileModal({ userId, initialUser, onClose, onEdit, onAdjustCredits }: UserProfileModalProps) {
  const t = useT()
  const u = t.admin.users
  const m = u.modal
  const queryClient = useQueryClient()

  const [tab, setTab] = useState<ProfileTab>('security')
  const [confirmDisable2fa, setConfirmDisable2fa] = useState(false)

  const detail = useQuery({
    queryKey: userId ? userKeys.detail(userId) : ['admin', 'users', 'detail', 'none'],
    queryFn: () => fetchAdminUserDetail(userId!),
    enabled: userId !== null,
  })

  const revokeMutation = useMutation({
    mutationFn: (id: number) => revokeAdminUserSessions(id),
    onSuccess: (updated) => {
      queryClient.invalidateQueries({ queryKey: userKeys.all })
      toast.success(u.toast.sessionsRevoked(updated.name))
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const disable2faMutation = useMutation({
    mutationFn: (id: number) => disableAdminUserTwoFactor(id),
    onSuccess: (updated) => {
      queryClient.invalidateQueries({ queryKey: userKeys.all })
      toast.success(u.toast.twoFaDisabled(updated.name))
      setConfirmDisable2fa(false)
    },
    onError: (err) => toast.error(apiErrorMessage(err, u.toast.actionFailed)),
  })

  const profile: AdminUserDetail | AdminUser | null | undefined = detail.data ?? initialUser

  const tabs: { id: ProfileTab; label: string; icon: ReactNode }[] = [
    { id: 'security', label: m.tabs.security, icon: <Lock aria-hidden="true" className="size-4" /> },
    { id: 'billing', label: m.tabs.billing, icon: <Briefcase aria-hidden="true" className="size-4" /> },
    { id: 'activity', label: m.tabs.activity, icon: <ListChecks aria-hidden="true" className="size-4" /> },
  ]

  return (
    <>
      <Dialog.Root
        open={userId !== null}
        onOpenChange={(next) => {
          if (!next) {
            setTab('security')
            onClose()
          }
        }}
      >
        <Dialog.Portal>
          <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/35 backdrop-blur-[1.5px]" />
          <Dialog.Popup className="fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100dvh-28px)] w-[min(calc(100vw-24px),860px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-admin-card font-sans shadow-2xl ring-1 ring-slate-200/80 outline-none max-[560px]:h-dvh max-[560px]:max-h-dvh max-[560px]:w-full max-[560px]:rounded-none">
            {/* Header */}
            <header className="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-6 py-4 max-[560px]:px-4">
              <div className="flex items-center gap-2.5">
                <span className="grid size-8 place-items-center rounded-lg bg-blue-50 text-blue-600">
                  <UserIcon aria-hidden="true" className="size-4" />
                </span>
                <Dialog.Title className="m-0 text-base font-bold text-admin-fg">{m.title}</Dialog.Title>
              </div>
              <Dialog.Close
                aria-label={t.common.close}
                className="grid size-8 place-items-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none"
              >
                <X aria-hidden="true" className="size-5" />
              </Dialog.Close>
            </header>

            {/* Body */}
            <div className="min-h-0 flex-1 overflow-y-auto px-6 py-5 max-[560px]:px-4">
              {profile ? (
                <>
                  {/* Hero Section */}
                  <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex min-w-0 items-center gap-4">
                      <UserAvatar name={profile.name} avatarUrl={profile.avatar_url} isOnline={profile.is_online} size="lg" />
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                          <h2 className="truncate text-xl font-bold tracking-tight text-admin-fg">{profile.name}</h2>
                          {profile.email_verified && (
                            <span title={u.table.verifiedTooltip} className="text-blue-500">
                              <BadgeCheck aria-hidden="true" className="size-5 fill-blue-500 text-white" />
                            </span>
                          )}
                          <UserRoleBadge role={profile.role} />
                          <UserStatusBadge status={profile.status} isTrashed={profile.is_trashed} />
                        </div>

                        <div className="mt-1.5 flex flex-wrap items-center gap-2">
                          <span className="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
                            <Mail aria-hidden="true" className="size-3.5 text-slate-400" />
                            {profile.email}
                          </span>
                          {profile.is_online && (
                            <span className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200/70">
                              <span className="size-1.5 rounded-full bg-emerald-500" />
                              {u.onlineBadge}
                            </span>
                          )}
                        </div>

                        <p className="mt-1.5 text-xs text-admin-muted">
                          {m.joined(fmtDate(profile.created_at))} · {m.updated(fmtDate(profile.updated_at))}
                        </p>
                      </div>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                      <button
                        type="button"
                        onClick={() => onEdit(profile)}
                        className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-admin-border bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                      >
                        <Pencil aria-hidden="true" className="size-3.5" />
                        {m.editProfile}
                      </button>
                    </div>
                  </div>

                  {/* 3 Tabs */}
                  <div
                    role="tablist"
                    aria-label={m.title}
                    className="mt-5 grid grid-cols-1 gap-2 sm:grid-cols-3"
                  >
                    {tabs.map((item) => {
                      const active = tab === item.id
                      return (
                        <button
                          key={item.id}
                          type="button"
                          role="tab"
                          aria-selected={active}
                          onClick={() => setTab(item.id)}
                          className={cn(
                            'flex items-center justify-center gap-2 rounded-xl px-3.5 py-2.5 text-xs font-semibold transition-all ring-1',
                            active
                              ? 'bg-sky-50 text-sky-900 ring-sky-200 shadow-2xs'
                              : 'bg-slate-50/70 text-slate-600 ring-slate-200/70 hover:bg-slate-100',
                          )}
                        >
                          {item.icon}
                          <span className="truncate">{item.label}</span>
                        </button>
                      )
                    })}
                  </div>

                  {/* Tab Contents */}
                  {detail.isPending && !detail.data ? (
                    <div className="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2">
                      <Skeleton className="h-56 w-full rounded-xl" />
                      <Skeleton className="h-56 w-full rounded-xl" />
                    </div>
                  ) : detail.isError ? (
                    <ErrorState
                      className="mt-4"
                      description={apiErrorMessage(detail.error)}
                      onRetry={() => detail.refetch()}
                    />
                  ) : detail.data ? (
                    <div className="mt-6">
                      {tab === 'security' && (
                        <SecurityTab
                          user={detail.data}
                          onRevokeSessions={() => revokeMutation.mutate(detail.data.id)}
                          revokingSessions={revokeMutation.isPending}
                          onRequestDisable2fa={() => setConfirmDisable2fa(true)}
                        />
                      )}
                      {tab === 'billing' && (
                        <BillingTab user={detail.data} onAdjustCredits={() => onAdjustCredits(detail.data)} />
                      )}
                      {tab === 'activity' && <ActivityTab user={detail.data} />}
                    </div>
                  ) : null}
                </>
              ) : (
                <div className="space-y-4">
                  <Skeleton className="h-20 w-full rounded-xl" />
                  <Skeleton className="h-52 w-full rounded-xl" />
                </div>
              )}
            </div>
          </Dialog.Popup>
        </Dialog.Portal>
      </Dialog.Root>

      <ConfirmDeleteDialog
        open={confirmDisable2fa}
        title={u.confirm.disable2faTitle}
        description={profile ? u.confirm.disable2faBody(profile.name) : ''}
        confirmLabel={u.confirm.disable2faBtn}
        onCancel={() => setConfirmDisable2fa(false)}
        onConfirm={() => {
          if (profile) disable2faMutation.mutate(profile.id)
        }}
      />
    </>
  )
}

function SecurityTab({
  user,
  onRevokeSessions,
  revokingSessions,
  onRequestDisable2fa,
}: {
  user: AdminUserDetail
  onRevokeSessions: () => void
  revokingSessions: boolean
  onRequestDisable2fa: () => void
}) {
  const u = useT().admin.users
  const m = u.modal

  const rows: { icon: ReactNode; label: string; value: ReactNode }[] = [
    {
      icon: <Mail aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.emailVerified,
      value: user.email_verified ? (
        <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-600">
          <CheckCircle2 aria-hidden="true" className="size-4 fill-emerald-500 text-white" />
          {m.yes}
        </span>
      ) : (
        <span className="font-medium text-amber-600">{m.no}</span>
      ),
    },
    {
      icon: <KeyRound aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.authMethod,
      value: <span className="font-medium text-admin-fg">{m.authMethods[user.auth_method]}</span>,
    },
    {
      icon: <Clock aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.passwordChanged,
      value: <span className="font-medium text-admin-fg tabular-nums">{fmtDateTime(user.password_changed_at)}</span>,
    },
    {
      icon: <LogOut aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.lastLogin,
      value: <span className="font-medium text-admin-fg tabular-nums">{fmtDateTime(user.last_login_at)}</span>,
    },
    {
      icon: <Globe aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.loginIp,
      value: <span className="font-mono text-xs font-medium text-admin-fg">{user.last_login_ip || '—'}</span>,
    },
    {
      icon: <Shield aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.twoFactor,
      value: user.two_factor_enabled ? (
        <span className="font-semibold text-emerald-600">{m.twoFactorOn}</span>
      ) : (
        <span className="font-medium text-amber-600">{m.twoFactorOff}</span>
      ),
    },
    {
      icon: <Lock aria-hidden="true" className="size-4 text-slate-400" />,
      label: m.activeSessions,
      value: <span className="font-medium text-admin-fg">{m.sessionsCount(user.active_tokens_count)}</span>,
    },
  ]

  return (
    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
      {/* Left: Security info */}
      <section>
        <h3 className="text-sm font-bold text-admin-fg">{m.securityInfo}</h3>
        <dl className="mt-3.5 space-y-3 text-sm">
          {rows.map((row) => (
            <div key={row.label} className="grid grid-cols-[minmax(150px,auto)_1fr] items-center gap-3">
              <dt className="flex items-center gap-2 text-[13px] text-admin-muted">
                {row.icon}
                <span>{row.label}</span>
              </dt>
              <dd className="text-[13px]">{row.value}</dd>
            </div>
          ))}
        </dl>

        <div className="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
          <button
            type="button"
            disabled={revokingSessions || user.active_tokens_count === 0}
            onClick={onRevokeSessions}
            className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-admin-border bg-white px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <LogOut aria-hidden="true" className="size-3.5" />
            {m.revokeAllSessions}
          </button>

          {user.two_factor_enabled && (
            <button
              type="button"
              onClick={onRequestDisable2fa}
              className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
            >
              <ShieldOff aria-hidden="true" className="size-3.5" />
              {m.disableTwoFactor}
            </button>
          )}
        </div>
      </section>

      {/* Right: Activity timeline */}
      <section className="md:border-l md:border-slate-100 md:pl-6">
        <h3 className="text-sm font-bold text-admin-fg">{m.recentActivity}</h3>
        {user.recent_activities.length === 0 ? (
          <p className="mt-3 text-xs text-admin-muted">{m.noActivities}</p>
        ) : (
          <ol className="relative mt-4 ml-2 space-y-4 border-l border-slate-200 pl-5">
            {user.recent_activities.slice(0, 6).map((act) => (
              <li key={act.id} className="relative">
                <span
                  aria-hidden="true"
                  className={cn(
                    'absolute top-1 -left-[25px] size-2.5 rounded-full ring-4 ring-white',
                    activityDotTone(act.action),
                  )}
                />
                <p className="text-[13px] font-semibold text-admin-fg">{act.action}</p>
                <p className="mt-0.5 text-xs text-admin-muted tabular-nums">
                  {fmtDateTime(act.created_at)}
                  {act.ip_address ? ` – ${act.ip_address}` : ''}
                </p>
              </li>
            ))}
          </ol>
        )}
      </section>
    </div>
  )
}

function BillingTab({ user, onAdjustCredits }: { user: AdminUserDetail; onAdjustCredits: () => void }) {
  const m = useT().admin.users.modal
  const plan = user.quota.plan

  const quotaBars = [
    { label: m.quotaProjects, used: user.quota.used_active_projects, limit: plan?.max_active_projects ?? 1 },
    { label: m.quotaChats, used: user.quota.used_ai_chats, limit: plan?.daily_ai_chats_limit ?? 10 },
    { label: m.quotaStdImages, used: user.quota.used_std_images_today, limit: plan?.daily_std_images_limit ?? 0 },
    { label: m.quotaPremImages, used: user.quota.used_prem_images_today, limit: plan?.daily_prem_images_limit ?? 0 },
    { label: m.quotaVoice, used: user.quota.used_voice_chars, limit: plan?.voice_chars_per_cycle ?? 0 },
  ]

  return (
    <div className="space-y-6">
      {/* Plan & Wallet summary */}
      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div className="rounded-2xl bg-admin-bg p-4 ring-1 ring-admin-border">
          <div className="flex items-center justify-between gap-2">
            <span className="text-xs font-semibold tracking-wide text-admin-muted uppercase">{m.currentPlan}</span>
            <UserPlanBadge code={plan?.code ?? user.plan.code} name={plan?.name ?? user.plan.name} />
          </div>
          <p className="mt-2 text-lg font-bold text-admin-fg">{plan?.name ?? user.plan.name}</p>
          <p className="mt-1 text-xs text-admin-muted">
            {user.quota.cycle_start_date && user.quota.cycle_end_date
              ? m.cycleDates(user.quota.cycle_start_date, user.quota.cycle_end_date)
              : m.noCycle}
          </p>

          <div className="mt-4 space-y-2.5">
            {quotaBars.map((item) => {
              const pct = item.limit > 0 ? Math.min(100, Math.round((item.used / item.limit) * 100)) : 0
              return (
                <div key={item.label}>
                  <div className="flex justify-between text-xs">
                    <span className="text-slate-600">{item.label}</span>
                    <span className="font-semibold text-admin-fg tabular-nums">
                      {formatNumber(item.used)} / {formatNumber(item.limit)}
                    </span>
                  </div>
                  <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200">
                    <div className="h-full rounded-full bg-admin-primary transition-all" style={{ width: `${pct}%` }} />
                  </div>
                </div>
              )
            })}
          </div>
        </div>

        <div className="flex flex-col justify-between rounded-2xl bg-admin-bg p-4 ring-1 ring-admin-border">
          <div>
            <div className="flex items-center justify-between gap-2">
              <span className="text-xs font-semibold tracking-wide text-admin-muted uppercase">{m.walletTitle}</span>
              <button
                type="button"
                onClick={onAdjustCredits}
                className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-admin-primary px-2.5 text-xs font-semibold text-white shadow-xs hover:bg-admin-primary-hover"
              >
                <Coins aria-hidden="true" className="size-3.5" />
                {m.adjustCreditsBtn}
              </button>
            </div>
            <p className="mt-2 text-2xl font-bold text-admin-fg tabular-nums">
              {formatNumber(user.wallet.available_credits)} <span className="text-sm font-medium text-admin-muted">credits</span>
            </p>
            <dl className="mt-4 grid grid-cols-2 gap-3 text-xs">
              <div className="rounded-xl bg-white p-2.5 ring-1 ring-admin-border">
                <dt className="text-admin-muted">{m.walletPlan}</dt>
                <dd className="mt-0.5 text-sm font-bold text-admin-fg tabular-nums">{formatNumber(user.wallet.plan_credits)}</dd>
              </div>
              <div className="rounded-xl bg-white p-2.5 ring-1 ring-admin-border">
                <dt className="text-admin-muted">{m.walletPurchased}</dt>
                <dd className="mt-0.5 text-sm font-bold text-admin-fg tabular-nums">{formatNumber(user.wallet.usable_credits)}</dd>
              </div>
              <div className="col-span-2 rounded-xl bg-white p-2.5 ring-1 ring-admin-border">
                <dt className="text-admin-muted">{m.walletHeld}</dt>
                <dd className="mt-0.5 text-sm font-bold text-amber-700 tabular-nums">
                  {formatNumber(user.wallet.held_credits + user.wallet.held_plan_credits)}
                </dd>
              </div>
            </dl>
          </div>
        </div>
      </div>

      {/* Subscriptions & Credit transactions */}
      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div className="rounded-2xl border border-admin-border p-4">
          <h4 className="text-xs font-bold tracking-wide text-admin-muted uppercase">{m.recentSubscriptions}</h4>
          {user.recent_subscriptions.length === 0 ? (
            <p className="mt-3 text-xs text-admin-muted">{m.noSubscriptions}</p>
          ) : (
            <ul className="mt-3 divide-y divide-slate-100 text-xs">
              {user.recent_subscriptions.map((sub) => (
                <li key={sub.id} className="flex items-center justify-between gap-2 py-2">
                  <div className="min-w-0">
                    <p className="truncate font-semibold text-admin-fg">{sub.plan_name ?? sub.plan_code ?? 'Plan'}</p>
                    <p className="text-admin-muted">{fmtDateTime(sub.created_at)}</p>
                  </div>
                  <div className="text-right">
                    <p className="font-semibold text-admin-fg tabular-nums">{formatNumber(sub.amount_paid)}đ</p>
                    <p className="text-2xs uppercase text-admin-muted">{sub.payment_status}</p>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>

        <div className="rounded-2xl border border-admin-border p-4">
          <h4 className="text-xs font-bold tracking-wide text-admin-muted uppercase">{m.recentTransactions}</h4>
          {user.recent_credit_transactions.length === 0 ? (
            <p className="mt-3 text-xs text-admin-muted">{m.noTransactions}</p>
          ) : (
            <ul className="mt-3 divide-y divide-slate-100 text-xs">
              {user.recent_credit_transactions.slice(0, 6).map((tx) => {
                const delta = tx.usable_credits_change + tx.plan_credits_change
                return (
                  <li key={tx.id} className="flex items-center justify-between gap-2 py-2">
                    <div className="min-w-0">
                      <p className="truncate font-semibold text-admin-fg">{tx.type}</p>
                      <p className="text-admin-muted">{fmtDateTime(tx.created_at)}</p>
                    </div>
                    <span className={cn('font-bold tabular-nums', delta >= 0 ? 'text-emerald-600' : 'text-rose-600')}>
                      {delta >= 0 ? `+${formatNumber(delta)}` : formatNumber(delta)}
                    </span>
                  </li>
                )
              })}
            </ul>
          )}
        </div>
      </div>
    </div>
  )
}

function ActivityTab({ user }: { user: AdminUserDetail }) {
  const m = useT().admin.users.modal

  return (
    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
      <section>
        <h3 className="flex items-center gap-2 text-sm font-bold text-admin-fg">
          <FolderKanban aria-hidden="true" className="size-4 text-admin-primary-strong" />
          {m.projectsTitle} ({user.projects_count})
        </h3>
        {user.recent_projects.length === 0 ? (
          <p className="mt-3 text-xs text-admin-muted">{m.noProjects}</p>
        ) : (
          <ul className="mt-3 space-y-2.5">
            {user.recent_projects.map((proj) => (
              <li key={proj.id} className="rounded-xl bg-admin-bg p-3 ring-1 ring-admin-border">
                <div className="flex items-start justify-between gap-2">
                  <p className="text-sm font-semibold text-admin-fg">{proj.title}</p>
                  <span className="rounded-md bg-white px-2 py-0.5 text-2xs font-medium text-slate-600 ring-1 ring-admin-border">
                    {proj.status}
                  </span>
                </div>
                <p className="mt-1 text-xs text-admin-muted">
                  {proj.project_type} · {m.wordsCount(formatNumber(proj.word_count))} · {fmtDate(proj.updated_at)}
                </p>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section>
        <h3 className="text-sm font-bold text-admin-fg">{m.activityLogTitle}</h3>
        {user.recent_activities.length === 0 ? (
          <p className="mt-3 text-xs text-admin-muted">{m.noActivities}</p>
        ) : (
          <ul className="mt-3 max-h-80 space-y-2 overflow-y-auto pr-1">
            {user.recent_activities.map((act) => (
              <li key={act.id} className="rounded-xl border border-admin-border px-3 py-2 text-xs">
                <div className="flex items-center justify-between gap-2">
                  <span className="font-semibold text-admin-fg">{act.action}</span>
                  <span className="text-admin-muted tabular-nums">{fmtDateTime(act.created_at)}</span>
                </div>
                <p className="mt-0.5 text-admin-muted">
                  {act.entity_name} #{act.entity_id}
                  {act.ip_address ? ` · IP ${act.ip_address}` : ''}
                </p>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  )
}
