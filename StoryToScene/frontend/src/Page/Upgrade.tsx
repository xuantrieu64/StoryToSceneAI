import { Check, Crown, Minus } from 'lucide-react'
import { CreativeCreditsBadge } from '@/components/CreativeCreditsBadge'
import { Sidebar } from '@/features/Dashboard/Sidebar/Sidebar'
import { PlanCTA } from '@/features/home/components/shared/PlanCTA'
import { usePlans } from '@/hooks/usePlans'
import { formatNumber, useT } from '@/i18n'
import { siteLinks } from '@/config/site-links'

function Upgrade() {
  const { data: plans, isPending, isError, error } = usePlans()
  const t = useT().subscription
  const p = t.plans

  return (
    <div className="flex min-h-screen bg-[#f8f9fa] font-sans text-slate-900">
      <Sidebar activeItem={null} />
      <main className="min-w-0 flex-1 px-8 pt-8 pb-10 max-lg:px-6 max-sm:px-4 max-sm:pt-5">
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
            <CreativeCreditsBadge />
          </header>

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
                {plans.map((plan) => (
                  <article key={plan.id} className="flex flex-col rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-8">
                    <h3 className="m-0 text-2xl leading-8 font-semibold text-slate-900">{plan.name}</h3>
                    <p className="mt-4 flex items-baseline gap-1.5">
                      <span className="text-[40px] leading-[48px] font-bold tracking-[-0.03em] text-slate-900 tabular-nums">{formatNumber(Number(plan.price_vnd) || 0)} đ</span>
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
                    <PlanCTA planCode={plan.code} href={plan.code === 'free' ? siteLinks.register : undefined} />
                  </article>
                ))}
              </div>
            )}
          </section>

          <p className="m-0 text-sm leading-6 text-slate-500">{p.footer}</p>
        </div>
      </main>
    </div>
  )
}

export default Upgrade
