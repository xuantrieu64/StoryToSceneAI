import { Check, Minus } from 'lucide-react'
import { sectionIds, siteLinks } from '@/config/site-links'
import { Container } from './shared/Container'
import { SectionHeading } from './shared/SectionHeading'
import { usePlans } from '@/hooks/usePlans'

import { PlanCTA } from './shared/PlanCTA'
import { formatNumber, useT } from '@/i18n'

export function PricingSection() {
  const t = useT()
  const p = t.subscription.plans
  const num = (value: number | string) => formatNumber(Number(value) || 0)

  const { data, isLoading, isError, error } = usePlans()
  return (
    <section id={sectionIds.pricing} aria-labelledby="pricing-title" className="border-y border-slate-100 bg-slate-50 py-16 lg:py-24">
      <Container>
        <SectionHeading
          id="pricing-title"
          eyebrow={t.home.pricing.eyebrow}
          title={t.home.pricing.title}
          description={t.home.pricing.description}
        />

        {isLoading && <p className="mt-8 text-center text-sm text-slate-500" role="status">{p.loading}</p>}
        {isError && (
          <p className="mx-auto mt-8 max-w-2xl rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
            {p.loadFailed(error instanceof Error ? error.message : p.unknownError)}
          </p>
        )}
        {!isLoading && !isError && data?.length === 0 && <p className="mt-8 text-center text-sm text-slate-500">{p.empty}</p>}

        {data && data.length > 0 && <div className="mx-auto mt-12 grid max-w-md grid-cols-1 gap-8 lg:mt-16 lg:max-w-none lg:grid-cols-3 lg:items-center lg:gap-6">
          {data?.map((plan) => (
            <article
              key={plan.id}
              aria-labelledby={`plan-${plan.id}`}
              className="relative flex flex-col rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs sm:p-8"
            >
              <h3 id={`plan-${plan.id}`} className="mt-2 text-2xl leading-8 font-semibold text-slate-900">
                {plan.name}
              </h3>
              <p className="mt-4 flex items-baseline gap-1.5">
                <span className="text-[40px] leading-[48px] font-bold tracking-[-0.03em] text-slate-900 tabular-nums">{num(plan.price_vnd)} đ</span>
                {plan.code !== 'free' && (
                  <span className="text-[11px] leading-4 font-semibold text-slate-500"> {p.perDays(30)}</span>
                )}
              </p>

              <p className="mt-3 border-b border-slate-100 pb-6 text-xs leading-5 text-slate-500">
                {plan.code !== 'free' ? p.paidTagline : p.freeTagline}
              </p>

              <ul className="mt-6 flex flex-1 flex-col gap-3.5">
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">
                      {p.videoCredits(num(plan.included_video_credits))}
                      {plan.code === 'free' ? p.oneTimeBonus : p.perMonthSuffix}
                    </span>
                    <span className="text-xs leading-5 text-slate-500">
                      {p.approxShots(Math.floor(plan.included_video_credits / 10), Math.floor(plan.included_video_credits / 10) * 5)}
                    </span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{p.projectsCount(plan.max_active_projects)}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.projectsHint}</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{p.maxStoryWords(num(plan.max_story_words))}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.storyWordsHint}</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{p.aiEditsTitle}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.perDay(plan.daily_ai_chats_limit)}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.noMonthlyLimit}</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{p.stdImagesTitle}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.imagesPerDay(plan.daily_std_images_limit)}</span>
                    <span className="text-xs leading-5 text-slate-500">{p.noMonthlyLimit}</span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  {plan.code === 'free' ? (
                    <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />
                  ) : (
                    <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25}
                    />
                  )}
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">{p.premImagesTitle}</span>
                    <span className="text-xs leading-5 text-slate-500">
                      {plan.code === 'free' ? p.none : p.imagesPerDay(plan.daily_prem_images_limit)}
                    </span>
                  </span>
                </li>
                <li className="flex items-start gap-2.5 text-[13px] leading-5">
                  {plan.voice_chars_per_cycle <= 0 ? (
                    <Minus aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-slate-400" strokeWidth={2.25} />
                  ) : (
                    <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25}
                    />
                  )}
                  <span className="flex flex-col">
                    <span className="font-semibold text-slate-700">
                      {p.voiceCharsTitle}
                    </span>
                    <span className="text-xs leading-5 text-slate-500">
                      {plan.voice_chars_per_cycle <= 0
                        ? p.none
                        : plan.code === 'free'
                          ? p.voiceCharsTrial(num(plan.voice_chars_per_cycle))
                          : p.voiceCharsPerMonth(num(plan.voice_chars_per_cycle))}
                    </span>
                  </span>
                </li>
              </ul>

              <PlanCTA
                planCode={plan.code}
                href={
                  plan.code === 'free'
                    ? siteLinks.register
                    : undefined
                }
              />
            </article>

          ))}



        </div>}

        <div className="mt-10 flex flex-col gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3.5 lg:mt-14 lg:flex-row lg:items-center lg:justify-between">
          <p className="flex items-center gap-3 text-xs leading-5 text-slate-500">
            <span aria-hidden="true" className="flex size-7 shrink-0 items-center justify-center rounded-md bg-jade-50 text-[10px] font-bold text-jade-600">
              QR
            </span>
            {t.home.pricing.paymentNote}
          </p>
          <p className="flex shrink-0 items-center gap-3 pl-10 text-xs leading-5 font-medium text-slate-700 lg:pl-0">
            {t.home.pricing.refund}
            <span aria-hidden="true" className="size-1 rounded-full bg-slate-400" />
            {t.home.pricing.dataSecurity}
          </p>
        </div>
      </Container>
    </section>
  )
}