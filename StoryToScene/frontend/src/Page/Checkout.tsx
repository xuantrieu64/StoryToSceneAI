import { useMemo, useState, type ReactNode } from 'react'
import { ArrowLeft, CreditCard, Eye, Lock, ShieldCheck, Wallet } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { createMockOrderCode, type MockCoupon, type PaymentMethodId } from '@/features/checkout/data/checkout.mock'
import { computeTotals } from '@/features/checkout/lib/pricing'
import { OrderSummary } from '@/features/checkout/components/OrderSummary'
import { PaymentMethodTabs } from '@/features/checkout/components/PaymentMethodTabs'
import { methodPanelId, methodTabId } from '@/features/checkout/lib/method-ids'
import { PaymentStatusPanel, type PaymentUiStatus } from '@/features/checkout/components/PaymentStatusPanel'
import { BankTransferPanel } from '@/features/checkout/components/methods/BankTransferPanel'
import { MomoPanel } from '@/features/checkout/components/methods/MomoPanel'
import { QrPanel } from '@/features/checkout/components/methods/QrPanel'
import { UsdtPanel } from '@/features/checkout/components/methods/UsdtPanel'
import { homeButton } from '@/features/home/components/shared/button-styles'
import { LogoMark } from '@/features/home/components/shared/Logo'
import { usePlans } from '@/hooks/usePlans'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import type { Plan } from '@/types/plan'

/**
 * Trang Thanh toán gói dịch vụ (/checkout?plan=<code>).
 *
 * CHỈ LÀ GIAO DIỆN: thông tin gói lấy từ API /plans có sẵn (chỉ đọc); thông tin nhận tiền,
 * mã giảm giá, trạng thái giao dịch đều là dữ liệu mẫu (features/checkout/data/checkout.mock.ts).
 * Không tạo đơn hàng, không gọi cổng thanh toán, không xử lý giao dịch thật.
 */

const PREVIEW_STATES: readonly PaymentUiStatus[] = ['idle', 'pending', 'success', 'failed']

/** Quay lại trang trước; mở trực tiếp bằng URL (không có lịch sử trong ứng dụng) → về trang Nâng cấp gói. */
function useGoBack() {
  const navigate = useNavigate()
  return () => {
    const idx = (window.history.state as { idx?: number } | null)?.idx ?? 0
    if (idx > 0) navigate(-1)
    else navigate(paths.upgrade)
  }
}

/** Khung trang Checkout ĐỘC LẬP – không Sidebar/Header Dashboard, chỉ logo + nút quay lại. */
function CheckoutShell({ children }: { children: ReactNode }) {
  const messages = useT()
  const t = messages.checkout
  const goBack = useGoBack()
  return (
    <div className="min-h-svh bg-[#f8f9fa] font-sans text-slate-900">
      <header className="sticky top-0 z-20 border-b border-slate-200/70 bg-white/90 backdrop-blur">
        <div className="mx-auto flex h-16 max-w-[1200px] items-center justify-between gap-4 px-6 max-sm:h-14 max-sm:px-4">
          <Link
            to={paths.home}
            aria-label={messages.common.brandHome}
            className="inline-flex items-center gap-2 rounded-lg focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none"
          >
            <LogoMark className="h-8 max-sm:h-7" />
            <span className="text-base leading-5 font-bold tracking-[-0.02em] text-slate-900">
              StoryToScene<span className="text-jade-600">AI</span>
            </span>
          </Link>
          <button
            type="button"
            onClick={goBack}
            className={homeButton({ variant: 'outline', size: 'sm', className: 'h-9 px-3 max-sm:px-2.5' })}
          >
            <ArrowLeft aria-hidden="true" />
            {messages.common.back}
          </button>
        </div>
      </header>

      <main className="mx-auto flex max-w-[1200px] flex-col gap-6 px-6 pt-8 pb-12 max-sm:gap-5 max-sm:px-4 max-sm:pt-5">
        <div className="flex items-center gap-3.5">
          <span className="grid size-11 shrink-0 place-items-center rounded-full bg-jade-50 text-jade-600 max-sm:size-10">
            <CreditCard aria-hidden="true" className="size-5" strokeWidth={1.9} />
          </span>
          <div className="min-w-0">
            <h1 className="m-0 text-[26px] leading-8 font-bold tracking-[-0.02em] text-slate-900 max-sm:text-[22px] max-sm:leading-7">{t.pageTitle}</h1>
            <p className="mt-0.5 mb-0 text-sm leading-5 text-slate-500">{t.pageDescription}</p>
          </div>
        </div>
        {children}
      </main>
    </div>
  )
}

function PreviewBar({ status, onChange }: { status: PaymentUiStatus; onChange: (status: PaymentUiStatus) => void }) {
  const t = useT().checkout.preview
  return (
    <div className="flex flex-col gap-3 rounded-xl border border-dashed border-slate-300 bg-white/70 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
      <p className="m-0 flex items-start gap-2 text-xs leading-5 text-slate-600">
        <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-900 px-2 py-0.5 text-2xs font-semibold text-white">
          <Eye aria-hidden="true" className="size-3" />
          {t.badge}
        </span>
        {t.notice}
      </p>
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-xs font-medium text-slate-500" id="checkout-preview-label">
          {t.stateLabel}:
        </span>
        <div role="radiogroup" aria-labelledby="checkout-preview-label" className="inline-flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1">
          {PREVIEW_STATES.map((state) => (
            <button
              key={state}
              type="button"
              role="radio"
              aria-checked={status === state}
              onClick={() => onChange(state)}
              className={cn(
                'h-7 rounded-md px-2.5 text-xs font-semibold transition-colors outline-none focus-visible:ring-2 focus-visible:ring-jade-500/40',
                status === state ? 'bg-white text-jade-700 shadow-xs' : 'text-slate-500 hover:text-slate-800',
              )}
            >
              {t.states[state]}
            </button>
          ))}
        </div>
      </div>
    </div>
  )
}

function CheckoutContent({ plan }: { plan: Plan }) {
  const t = useT().checkout
  const [orderCode] = useState(() => createMockOrderCode(plan.code))
  const [method, setMethod] = useState<PaymentMethodId>('bank')
  const [coupon, setCoupon] = useState<MockCoupon | null>(null)
  const [status, setStatus] = useState<PaymentUiStatus>('idle')

  const totals = useMemo(() => computeTotals(plan.price_vnd, coupon), [plan.price_vnd, coupon])
  const locked = status === 'pending' || status === 'success'

  const changeMethod = (next: PaymentMethodId) => {
    setMethod(next)
    setStatus('idle')
  }

  const actionLabel: Record<PaymentMethodId, string> = {
    bank: t.bank.confirm,
    qr: t.qr.confirm,
    momo: t.momo.pay,
    usdt: t.usdt.confirm,
  }
  const action = actionLabel[method]

  const panel = {
    bank: <BankTransferPanel amount={totals.total} transferContent={orderCode} />,
    qr: <QrPanel amount={totals.total} transferContent={orderCode} showWaiting={status === 'idle'} />,
    momo: <MomoPanel amount={totals.total} transferContent={orderCode} />,
    usdt: <UsdtPanel amount={totals.total} />,
  }[method]

  return (
    <>
      <PreviewBar status={status} onChange={setStatus} />

      {/* Desktop: hai card kéo giãn bằng nhau (align-items: stretch) – phần dư nằm giữa nội dung và khối chốt ở đáy,
          nên đáy hai card, "Tổng thanh toán" và nút thanh toán luôn thẳng hàng khi đổi phương thức. */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-8">
        <OrderSummary plan={plan} orderCode={orderCode} totals={totals} coupon={coupon} onCouponChange={setCoupon} locked={locked} />

        <section aria-labelledby="checkout-method-title" className="flex flex-col gap-5 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
          <h2 id="checkout-method-title" className="m-0 flex items-center gap-2.5 text-lg leading-7 font-bold text-slate-900">
            <Wallet aria-hidden="true" className="size-5 text-jade-500" />
            {t.methods.title}
          </h2>

          <PaymentMethodTabs value={method} onChange={changeMethod} disabled={locked} />

          <div
            key={method}
            id={methodPanelId(method)}
            role="tabpanel"
            aria-labelledby={methodTabId(method)}
            className="animate-in fade-in-0 slide-in-from-bottom-1 duration-300"
          >
            {panel}
          </div>

          {/* Khối hành động chốt ở đáy card */}
          <div className="mt-auto flex flex-col gap-5">
            {status !== 'idle' && <PaymentStatusPanel status={status} planName={plan.name} onReset={() => setStatus('idle')} />}

            {status === 'idle' && (
              <button type="button" onClick={() => setStatus('pending')} className={homeButton({ variant: 'primary', size: 'lg', className: 'w-full text-base' })}>
                <Lock aria-hidden="true" />
                {action}
              </button>
            )}

            <div className="flex items-start gap-3 rounded-xl border border-jade-100 bg-jade-50/60 px-4 py-3">
              <ShieldCheck aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-jade-600" />
              <div>
                <p className="m-0 text-sm font-semibold text-jade-800">{t.secure.title}</p>
                <p className="mt-0.5 mb-0 text-xs leading-5 text-slate-600">{t.secure.description}</p>
              </div>
            </div>
          </div>
        </section>
      </div>
    </>
  )
}

function pickPlan(plans: Plan[], code: string | null) {
  if (code) return plans.find((plan) => plan.code === code)
  return plans.find((plan) => plan.code === 'pro') ?? plans.find((plan) => plan.price_vnd > 0)
}

function Checkout() {
  const t = useT().checkout
  const [params] = useSearchParams()
  const { data: plans, isPending, isError, error } = usePlans()
  const plan = plans ? pickPlan(plans, params.get('plan')) : undefined

  let content: ReactNode
  if (isPending) {
    content = (
      <p className="m-0 text-sm text-slate-500" role="status">
        {t.loadingPlan}
      </p>
    )
  } else if (isError) {
    content = (
      <p className="m-0 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
        {t.planError(error instanceof Error ? error.message : '')}
      </p>
    )
  } else if (!plan || plan.price_vnd <= 0) {
    content = (
      <div className="flex flex-col items-start gap-4 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs">
        <p className="m-0 text-sm text-slate-600">{plan ? t.freePlan : t.planNotFound}</p>
        <Link to={paths.upgrade} className={homeButton({ variant: 'primary', size: 'md' })}>
          {t.choosePlan}
        </Link>
      </div>
    )
  } else {
    // key: đổi gói (query ?plan=) → làm mới toàn bộ trạng thái đơn hàng mẫu
    content = <CheckoutContent key={plan.code} plan={plan} />
  }

  return <CheckoutShell>{content}</CheckoutShell>
}

export default Checkout
