import { Check, CircleCheck, Crown, ReceiptText } from 'lucide-react'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import type { Plan } from '@/types/plan'
import type { MockCoupon } from '../data/checkout.mock'
import type { CheckoutTotals } from '../lib/pricing'
import { CouponField } from './CouponField'

type OrderSummaryProps = {
  plan: Plan
  orderCode: string
  totals: CheckoutTotals
  coupon: MockCoupon | null
  onCouponChange: (coupon: MockCoupon | null) => void
  locked?: boolean
}

const money = (value: number) => `${formatNumberVN(value)} đ`

function useBenefits(plan: Plan) {
  const b = useT().checkout.order.benefits
  const shots = Math.floor(plan.included_video_credits / 10)
  const items = [
    b.videoCredits(formatNumberVN(plan.included_video_credits), shots),
    b.projects(plan.max_active_projects),
    b.storyWords(formatNumberVN(plan.max_story_words)),
    b.aiChats(plan.daily_ai_chats_limit),
    b.stdImages(plan.daily_std_images_limit),
  ]
  if (plan.daily_prem_images_limit > 0) items.push(b.premImages(plan.daily_prem_images_limit))
  if (plan.voice_chars_per_cycle > 0) items.push(b.voiceChars(formatNumberVN(plan.voice_chars_per_cycle)))
  return items
}

export function OrderSummary({ plan, orderCode, totals, coupon, onCouponChange, locked = false }: OrderSummaryProps) {
  const t = useT().checkout.order
  const benefits = useBenefits(plan)
  const description = t.descriptions[plan.code] ?? t.descriptions.fallback

  return (
    <section aria-labelledby="checkout-order-title" className="flex flex-col gap-5 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id="checkout-order-title" className="m-0 flex items-center gap-2.5 text-lg leading-7 font-bold text-slate-900">
          <ReceiptText aria-hidden="true" className="size-5 text-jade-500" />
          {t.title}
        </h2>
        <span className="text-xs text-slate-500">
          {t.orderCode}: <span className="font-semibold text-slate-700 tabular-nums">{orderCode}</span>
        </span>
      </div>

      {/* Thẻ gói */}
      <div className="rounded-xl border border-jade-100 bg-jade-50/60 p-4">
        <div className="flex items-start gap-3.5">
          <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-white text-jade-500 shadow-xs ring-1 ring-jade-100">
            <Crown aria-hidden="true" className="size-6 fill-current" strokeWidth={1.75} />
          </span>
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="m-0 text-lg leading-6 font-bold text-slate-900">{t.planLabel(plan.name)}</p>
              <span className="inline-flex items-center gap-1 rounded-full bg-jade-100 px-2.5 py-0.5 text-xs font-semibold text-jade-800">
                <Check aria-hidden="true" className="size-3.5" strokeWidth={2.5} />
                {t.selected}
              </span>
            </div>
            <p className="mt-1 mb-0 text-sm leading-5 text-slate-600">{description}</p>
          </div>
        </div>

        <div className="mt-4 flex items-center justify-between gap-3 border-t border-jade-100 pt-3 text-sm">
          <span className="text-slate-600">{t.cycle}</span>
          <span className="shrink-0 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold whitespace-nowrap text-slate-800">{t.cycleValue(plan.duration_days)}</span>
        </div>
      </div>

      {/* Quyền lợi */}
      <div>
        <h3 className="m-0 mb-3 text-sm font-semibold text-slate-800">{t.benefitsTitle}</h3>
        <ul className="m-0 grid list-none grid-cols-1 gap-x-4 gap-y-2.5 p-0 sm:grid-cols-2 lg:grid-cols-1">
          {benefits.map((item) => (
            <li key={item} className="flex items-start gap-2 text-[13px] leading-5 text-slate-700">
              <CircleCheck aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-500" strokeWidth={2.25} />
              <span>{item}</span>
            </li>
          ))}
        </ul>
      </div>

      {/* Mã giảm giá + tổng tiền chốt ở đáy card (khi card được kéo giãn bằng cột bên phải) */}
      <div className="mt-auto border-t border-slate-100 pt-5">
        <CouponField applied={coupon} onApply={onCouponChange} disabled={locked} />
      </div>

      {/* Tổng tiền */}
      <dl className="m-0 flex flex-col gap-2.5 border-t border-slate-100 pt-5 text-sm">
        <div className="flex items-center justify-between gap-3">
          <dt className="text-slate-600">{t.price}</dt>
          <dd className="m-0 font-semibold text-slate-900 tabular-nums">{money(totals.price)}</dd>
        </div>
        <div className="flex items-center justify-between gap-3">
          <dt className="text-slate-600">
            {t.discount}
            {coupon && <span className="ml-1.5 rounded bg-slate-100 px-1.5 py-0.5 text-2xs font-semibold text-slate-600">{coupon.code}</span>}
          </dt>
          <dd className={`m-0 font-semibold tabular-nums ${totals.discount > 0 ? 'text-jade-700' : 'text-slate-400'}`}>−{money(totals.discount)}</dd>
        </div>
        <div className="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl bg-jade-50 px-4 py-3.5">
          <dt className="text-base font-bold whitespace-nowrap text-slate-900">{t.total}</dt>
          <dd className="m-0 text-xl leading-8 font-bold tracking-[-0.02em] whitespace-nowrap text-jade-700 tabular-nums sm:text-2xl" aria-live="polite">
            {money(totals.total)}
          </dd>
        </div>
      </dl>
    </section>
  )
}
