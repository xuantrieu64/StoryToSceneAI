import { useEffect, useRef } from 'react'
import { useQuery } from '@tanstack/react-query'
import { CalendarClock, Check, Coins, Crown, FolderKanban, Minus, Sparkles, Zap } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { Sidebar } from '@/features/Dashboard/Sidebar/Sidebar'
import { PlanCTA } from '@/features/home/components/shared/PlanCTA'
import { homeButton } from '@/features/home/components/shared/button-styles'
import { BillingHistory } from '@/features/subscription/components/BillingHistory'
import { usePlans } from '@/hooks/usePlans'
import { formatDate, formatNumber, useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import { getCreditPackages } from '@/services/subscriptionService'

function Upgrade() {
  const { user, refreshCurrentUser } = useAuth()
  const { data: plans, isPending, isError, error } = usePlans()
  const { data: creditPackages } = useQuery({
    queryKey: ['credit-packages'],
    queryFn: getCreditPackages,
  })
  const t = useT().subscription
  const p = t.plans
  const refreshRef = useRef(refreshCurrentUser)

  useEffect(() => {
    refreshRef.current = refreshCurrentUser
  }, [refreshCurrentUser])

  useEffect(() => {
    void refreshRef.current()
  }, [])

  const activeSub = user?.active_subscription ?? null
  const currentPlanCode = (activeSub?.plan_code ?? user?.ai_quota?.plan_code ?? 'free').toLowerCase()
  const currentPlanName = activeSub?.plan_name ?? user?.ai_quota?.plan_name ?? 'Miễn phí'
  const matchedPlanPrice = plans?.find((item) => item.code.toLowerCase() === currentPlanCode)?.price_vnd ?? 0
  const currentPlanPrice = Number(activeSub?.price_vnd ?? matchedPlanPrice) || 0
  const hasActivePaidSub = activeSub !== null && currentPlanPrice > 0

  const availableCredits =
    user?.wallet?.available_credits ??
    ((user?.wallet?.plan_credits ?? 0) + (user?.wallet?.usable_credits ?? 0))
  const usedProjects = user?.project_quota?.used_active_projects ?? 0
  const maxProjects = user?.project_quota?.max_active_projects ?? 1
  const usedAiChats = user?.ai_quota?.used_ai_chats ?? 0
  const maxAiChats = user?.ai_quota?.daily_ai_chats_limit ?? 10

  return (
    <div className="flex h-dvh w-full overflow-hidden bg-[#f8f9fa] font-sans text-slate-900">
      <Sidebar activeItem={null} />
      <main className="app-scrollbar min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-y-contain px-8 pt-8 pb-10 max-lg:px-6 max-sm:px-4 max-sm:pt-5">
        <div className="mx-auto flex max-w-[1440px] flex-col gap-6">
          <header className="flex flex-wrap items-start justify-between gap-4">
            <div className="flex items-start gap-4">
              <span className="mt-0.5 grid size-12 shrink-0 place-items-center rounded-full bg-jade-50 text-jade-500 max-sm:size-10">
                <Crown aria-hidden="true" className="size-6 fill-current max-sm:size-5" strokeWidth={1.75} />
              </span>
              <div className="min-w-0">
                <h1 className="m-0 text-[28px] leading-9 font-bold tracking-[-0.02em] text-slate-900 max-sm:text-2xl max-sm:leading-8">{t.header.title}</h1>
                <p className="mt-1 mb-0 text-sm leading-5 text-slate-500">{t.header.description}</p>
              </div>
            </div>
          </header>

          {/* Thẻ tóm tắt gói hiện tại & hạn dùng */}
          <section aria-label={t.current.title} className="rounded-2xl border border-jade-200/80 bg-white p-5 shadow-xs sm:p-6">
            <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
              <div className="flex items-start gap-3.5">
                <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-jade-50 text-jade-600 ring-1 ring-jade-100">
                  <Crown aria-hidden="true" className="size-5 fill-current" strokeWidth={1.75} />
                </span>
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-medium text-slate-500">{t.current.title}</span>
                    <span className="text-lg font-bold text-slate-900">{currentPlanName}</span>
                    <span
                      className={cn(
                        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold',
                        hasActivePaidSub
                          ? 'border-jade-200 bg-jade-50 text-jade-700'
                          : 'border-slate-200 bg-slate-100 text-slate-600',
                      )}
                    >
                      {hasActivePaidSub ? t.summary.badgeActive : t.summary.badgeFree}
                    </span>
                  </div>
                  <p className="mt-1 mb-0 flex items-center gap-1.5 text-xs text-slate-500">
                    <CalendarClock aria-hidden="true" className="size-3.5 text-slate-400" />
                    {activeSub?.end_date
                      ? t.summary.activeUntil(formatDate(activeSub.end_date))
                      : t.current.noExpiry}
                  </p>
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div className="rounded-xl border border-slate-200/70 bg-slate-50/70 px-4 py-2.5">
                  <p className="m-0 flex items-center gap-1.5 text-xs text-slate-500">
                    <Coins aria-hidden="true" className="size-3.5 text-jade-600" />
                    {t.summary.creditsLabel}
                  </p>
                  <p className="mt-1 mb-0 text-base font-bold text-slate-900 tabular-nums">
                    {t.summary.creditsValue(formatNumber(availableCredits))}
                  </p>
                </div>
                <div className="rounded-xl border border-slate-200/70 bg-slate-50/70 px-4 py-2.5">
                  <p className="m-0 flex items-center gap-1.5 text-xs text-slate-500">
                    <FolderKanban aria-hidden="true" className="size-3.5 text-jade-600" />
                    {t.summary.projectsLabel}
                  </p>
                  <p className="mt-1 mb-0 text-base font-bold text-slate-900 tabular-nums">
                    {usedProjects} / {maxProjects}
                  </p>
                </div>
                <div className="rounded-xl border border-slate-200/70 bg-slate-50/70 px-4 py-2.5">
                  <p className="m-0 flex items-center gap-1.5 text-xs text-slate-500">
                    <Sparkles aria-hidden="true" className="size-3.5 text-jade-600" />
                    {t.summary.aiChatsLabel}
                  </p>
                  <p className="mt-1 mb-0 text-base font-bold text-slate-900 tabular-nums">
                    {usedAiChats} / {maxAiChats}
                  </p>
                </div>
              </div>
            </div>
          </section>

          <section aria-labelledby="choose-plan-title" className="rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
            <h2 id="choose-plan-title" className="m-0 flex items-center gap-3 text-xl leading-7 font-bold text-slate-900">
              <Crown aria-hidden="true" className="size-6 text-jade-500" strokeWidth={2} />
              {p.sectionTitle}
            </h2>

            {isPending && <p className="mb-0 mt-6 text-sm text-slate-500" role="status">{p.loading}</p>}
            {isError && (
              <p className="mb-0 mt-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
                {p.loadFailed(error instanceof Error ? error.message : p.unknownError)}
              </p>
            )}
            {!isPending && !isError && plans?.length === 0 && (
              <p className="mb-0 mt-6 text-sm text-slate-500">{p.empty}</p>
            )}

            {plans && plans.length > 0 && (
              <div className="mt-6 grid grid-cols-1 gap-5 xl:grid-cols-3">
                {plans.map((plan) => {
                  const planCodeLower = plan.code.toLowerCase()
                  const planPrice = Number(plan.price_vnd) || 0
                  const isCurrentPlan = planCodeLower === currentPlanCode
                  const isLowerThanActivePaid = hasActivePaidSub && planPrice < currentPlanPrice

                  let ctaLabel: string
                  let ctaDisabled = false

                  if (isCurrentPlan) {
                    if (planPrice <= 0) {
                      ctaLabel = t.actions.currentPlan
                      ctaDisabled = true
                    } else {
                      ctaLabel = t.actions.renew
                    }
                  } else if (isLowerThanActivePaid) {
                    ctaLabel = planPrice <= 0 ? t.actions.included : t.actions.downgradeBlocked
                    ctaDisabled = true
                  } else {
                    ctaLabel = hasActivePaidSub ? t.actions.upgrade : t.actions.buy
                  }

                  return (
                    <article
                      key={plan.id}
                      className={cn(
                        'flex flex-col rounded-2xl border bg-white p-6 shadow-xs sm:p-8',
                        isCurrentPlan
                          ? 'border-jade-500 ring-2 ring-jade-500/20'
                          : 'border-slate-200/80',
                      )}
                    >
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="m-0 text-2xl leading-8 font-semibold text-slate-900">{plan.name}</h3>
                        {isCurrentPlan && (
                          <span className="inline-flex items-center rounded-full border border-jade-200 bg-jade-50 px-2.5 py-0.5 text-xs font-semibold text-jade-700">
                            {t.actions.usingBadge}
                          </span>
                        )}
                      </div>
                      <p className="mt-4 flex items-baseline gap-1.5">
                        <span className="text-[40px] leading-[48px] font-bold tracking-[-0.03em] text-slate-900 tabular-nums">{formatNumber(planPrice)} đ</span>
                        {plan.code !== 'free' && <span className="text-[11px] leading-4 font-semibold text-slate-500"> {p.perDays(plan.duration_days)}</span>}
                      </p>
                      <ul className="mt-6 flex flex-1 flex-col gap-3.5">
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                          <span>
                            <strong className="font-semibold text-slate-700">
                              {p.videoCredits(formatNumber(Number(plan.included_video_credits) || 0))}
                            </strong>{' '}
                            <span className="text-slate-500">
                              {plan.code === 'free'
                                ? p.signupBonus(Math.floor(plan.included_video_credits / 10), Math.floor(plan.included_video_credits / 10) * 5)
                                : p.perMonthCredits(Math.floor(plan.included_video_credits / 10), Math.floor(plan.included_video_credits / 10) * 5)}
                            </span>
                          </span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                          <span><strong className="font-semibold text-slate-700">{plan.max_active_projects}</strong> {p.activeProjects}</span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                          <span>{p.maxStoryLead} <strong className="font-semibold text-slate-700">{p.words(formatNumber(Number(plan.max_story_words) || 0))}</strong></span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                          <span>{p.aiEdits} <strong className="font-semibold text-slate-700">{p.perDay(plan.daily_ai_chats_limit)}</strong></span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                          <span>{p.stdImages} <strong className="font-semibold text-slate-700">{p.perDay(plan.daily_std_images_limit)}</strong></span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          {plan.daily_prem_images_limit > 0 ? <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} /> : <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />}
                          <span>{p.premImages} <strong className="font-semibold text-slate-700">{plan.daily_prem_images_limit > 0 ? p.perDay(plan.daily_prem_images_limit) : p.none}</strong></span>
                        </li>
                        <li className="flex items-start gap-2.5 text-[13px] leading-5">
                          {plan.voice_chars_per_cycle > 0 ? <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} /> : <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />}
                          <span>{p.voiceChars} <strong className="font-semibold text-slate-700">{plan.voice_chars_per_cycle > 0 ? formatNumber(Number(plan.voice_chars_per_cycle) || 0) : p.none}</strong></span>
                        </li>
                      </ul>
                      <PlanCTA
                        planCode={plan.code}
                        label={ctaLabel}
                        disabled={ctaDisabled}
                      />
                    </article>
                  )
                })}
              </div>
            )}
          </section>

          <BillingHistory />

          {creditPackages && creditPackages.length > 0 && (
            <section aria-labelledby="topup-credit-title" className="rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2 id="topup-credit-title" className="m-0 flex items-center gap-2.5 text-xl leading-7 font-bold text-slate-900">
                    <Coins aria-hidden="true" className="size-6 text-jade-500" />
                    Nạp thêm Credit vĩnh viễn (Top-Up)
                  </h2>
                  <p className="mt-1 mb-0 text-sm text-slate-500">
                    Credit nạp lẻ được cộng vào số dư tích lũy, không hết hạn theo chu kỳ tháng.
                  </p>
                </div>
              </div>
              <div className="mt-5 grid grid-cols-1 gap-4 md:grid-cols-3">
                {creditPackages.map((pkg) => (
                  <article
                    key={pkg.id}
                    className={cn(
                      'flex flex-col justify-between gap-4 rounded-2xl border bg-white p-5 shadow-xs',
                      pkg.is_featured ? 'border-jade-400 ring-1 ring-jade-400/20' : 'border-slate-200/80',
                    )}
                  >
                    <div>
                      <div className="flex items-center justify-between gap-2">
                        <h3 className="m-0 text-lg font-bold text-slate-900">{pkg.name}</h3>
                        {pkg.is_featured && (
                          <span className="inline-flex items-center gap-1 rounded-full bg-jade-50 px-2.5 py-0.5 text-xs font-semibold text-jade-700">
                            <Zap className="size-3" />
                            Phổ biến
                          </span>
                        )}
                      </div>
                      <p className="mt-3 mb-0 text-3xl font-bold text-jade-600 tabular-nums">
                        +{formatNumber(pkg.credit_amount)} <span className="text-sm font-semibold text-slate-600">Credit</span>
                      </p>
                      <p className="mt-1 mb-0 text-lg font-semibold text-slate-800 tabular-nums">
                        {formatNumber(pkg.price_vnd)} đ
                      </p>
                    </div>
                    <Link
                      to={`${paths.checkout}?type=credits&package=${encodeURIComponent(pkg.code)}`}
                      className={homeButton({ variant: pkg.is_featured ? 'primary' : 'outline', size: 'md', className: 'w-full justify-center' })}
                    >
                      Nạp ngay qua VietQR
                    </Link>
                  </article>
                ))}
              </div>
            </section>
          )}

          <p className="m-0 text-sm leading-6 text-slate-500">{p.footer}</p>
        </div>
      </main>
    </div>
  )
}

export default Upgrade
