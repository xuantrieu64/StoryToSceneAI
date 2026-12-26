import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, Coins, CreditCard, LoaderCircle, QrCode, RefreshCw, ShieldCheck } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { useAuth } from '@/auth/useAuth'
import { OrderSummary } from '@/features/checkout/components/OrderSummary'
import { PaymentStatusPanel } from '@/features/checkout/components/PaymentStatusPanel'
import { QrPanel } from '@/features/checkout/components/methods/QrPanel'
import { computeTotals } from '@/features/checkout/lib/pricing'
import { useQrDeadline } from '@/features/checkout/lib/useQrDeadline'
import { homeButton } from '@/features/home/components/shared/button-styles'
import { LogoMark } from '@/features/home/components/shared/Logo'
import { usePlans } from '@/hooks/usePlans'
import { getT, useT } from '@/i18n'
import { apiErrorMessage } from '@/lib/api'
import { formatNumberVN } from '@/lib/format'
import { paths } from '@/routes/paths'
import {
  cancelCreditOrder,
  cancelSubscriptionOrder,
  createCreditOrder,
  createSubscriptionOrder,
  getCreditOrder,
  getCreditPackages,
  getSubscriptionOrder,
} from '@/services/subscriptionService'
import type { Plan } from '@/types/plan'
import type { CreditPackageItem, CreditTopupOrder, SubscriptionOrder, SubscriptionPaymentStatus } from '@/types/subscription'

const POLL_INTERVAL_MS = 3_000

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

function CheckoutContent({ plan }: { plan: Plan }) {
  const t = useT().checkout
  const { refreshCurrentUser } = useAuth()
  const [order, setOrder] = useState<SubscriptionOrder | null>(null)
  const [creating, setCreating] = useState(true)
  const [cancelling, setCancelling] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const paidHandledRef = useRef(false)

  // Khởi tạo / tái sử dụng đơn hàng pending khi vào trang checkout
  useEffect(() => {
    let cancelled = false
    paidHandledRef.current = false

    createSubscriptionOrder(plan.code)
      .then((res) => {
        if (cancelled) return
        setOrder(res.order)
        setError(null)
      })
      .catch((err: unknown) => {
        if (cancelled) return
        setError(apiErrorMessage(err))
      })
      .finally(() => {
        if (!cancelled) setCreating(false)
      })

    return () => {
      cancelled = true
    }
  }, [plan.code])

  const { left, expired } = useQrDeadline(
    order?.expires_at ?? null,
    order?.payment_status === 'pending',
  )

  const effectiveStatus: SubscriptionPaymentStatus = useMemo(() => {
    if (!order) return 'pending'
    if (order.payment_status === 'pending' && (expired || order.is_expired)) {
      return 'expired'
    }
    return order.payment_status
  }, [order, expired])

  // Polling trạng thái đơn hàng mỗi 3 giây khi đang chờ thanh toán; tạm dừng khi tab ẩn và poll ngay khi quay lại tab
  useEffect(() => {
    if (!order?.id || effectiveStatus !== 'pending') return

    let active = true
    let inFlight = false
    let intervalId: number | null = null

    const poll = async () => {
      if (inFlight || document.visibilityState === 'hidden') return
      inFlight = true
      try {
        const res = await getSubscriptionOrder(order.id)
        if (!active) return
        setOrder(res.order)

        if (res.order.payment_status === 'paid' && !paidHandledRef.current) {
          paidHandledRef.current = true
          toast.success(getT().checkout.status.successDescription(plan.name))
          await refreshCurrentUser()
        }
      } catch {
        // Bỏ qua lỗi mạng thoáng qua để tiếp tục poll ở chu kỳ tiếp theo
      } finally {
        inFlight = false
      }
    }

    const startInterval = () => {
      if (intervalId !== null) return
      intervalId = window.setInterval(() => {
        void poll()
      }, POLL_INTERVAL_MS)
    }

    const stopInterval = () => {
      if (intervalId === null) return
      window.clearInterval(intervalId)
      intervalId = null
    }

    const handleVisibilityChange = () => {
      if (document.visibilityState === 'hidden') {
        stopInterval()
      } else {
        void poll()
        startInterval()
      }
    }

    if (document.visibilityState !== 'hidden') {
      startInterval()
    }
    document.addEventListener('visibilitychange', handleVisibilityChange)

    return () => {
      active = false
      stopInterval()
      document.removeEventListener('visibilitychange', handleVisibilityChange)
    }
  }, [order?.id, effectiveStatus, plan.name, refreshCurrentUser])

  const handleRefreshOrder = async () => {
    setCreating(true)
    setError(null)
    paidHandledRef.current = false
    try {
      const res = await createSubscriptionOrder(plan.code)
      setOrder(res.order)
    } catch (err: unknown) {
      setError(apiErrorMessage(err))
    } finally {
      setCreating(false)
    }
  }

  const handleCancelOrder = async () => {
    if (!order || cancelling) return
    setCancelling(true)
    try {
      const res = await cancelSubscriptionOrder(order.id)
      setOrder(res.order)
    } catch (err: unknown) {
      toast.error(apiErrorMessage(err))
    } finally {
      setCancelling(false)
    }
  }

  const totals = useMemo(
    () => computeTotals(order ? order.amount_paid : plan.price_vnd),
    [order, plan.price_vnd],
  )

  if (!order && creating) {
    return (
      <div className="flex items-center gap-3 rounded-2xl border border-slate-200/70 bg-white p-6 text-sm text-slate-600 shadow-xs" role="status">
        <LoaderCircle aria-hidden="true" className="size-5 animate-spin text-jade-600" />
        {t.creatingOrder}
      </div>
    )
  }

  if (!order && error) {
    return (
      <div className="flex flex-col items-start gap-4 rounded-2xl border border-red-200 bg-red-50 p-6" role="alert">
        <p className="m-0 text-sm font-medium text-red-700">{t.orderError(error)}</p>
        <button
          type="button"
          onClick={() => void handleRefreshOrder()}
          className={homeButton({ variant: 'primary', size: 'md' })}
        >
          <RefreshCw aria-hidden="true" />
          {t.retryCreateOrder}
        </button>
      </div>
    )
  }

  if (!order) {
    return null
  }

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-8">
      <OrderSummary plan={plan} orderCode={order.order_code} totals={totals} />

      <section aria-labelledby="checkout-method-title" className="flex flex-col gap-5 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div className="min-w-0">
            <h2 id="checkout-method-title" className="m-0 flex items-center gap-2.5 text-lg leading-7 font-bold text-slate-900">
              <QrCode aria-hidden="true" className="size-5 text-jade-500" />
              {t.qr.title}
            </h2>
            <p className="mt-1 mb-0 text-sm leading-5 text-slate-500">{t.qr.description}</p>
          </div>
          <span className="inline-flex shrink-0 items-center rounded-full border border-jade-200 bg-jade-50 px-2.5 py-0.5 text-xs font-semibold text-jade-700">
            {t.qr.badge}
          </span>
        </div>

        {order.qr && (
          <QrPanel
            qr={order.qr}
            left={left}
            expired={expired}
            status={effectiveStatus}
            refreshing={creating}
            onRefresh={() => void handleRefreshOrder()}
          />
        )}

        {/* Khối trạng thái & bảo mật ở đáy card */}
        <div className="mt-auto flex flex-col gap-5">
          <PaymentStatusPanel
            status={effectiveStatus}
            planName={plan.name}
            orderCode={order.order_code}
            expectedAmount={order.amount_paid}
            receivedAmount={order.received_amount}
            cancelling={cancelling}
            onCancel={() => void handleCancelOrder()}
            onRefreshOrder={() => void handleRefreshOrder()}
          />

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
  )
}

const pendingCreditOrders = new Map<string, ReturnType<typeof createCreditOrder>>()

function createCreditOrderDeduped(packageCode: string) {
  const existing = pendingCreditOrders.get(packageCode)
  if (existing) return existing
  const req = createCreditOrder(packageCode).finally(() => {
    pendingCreditOrders.delete(packageCode)
  })
  pendingCreditOrders.set(packageCode, req)
  return req
}

function CreditCheckoutContent({ pkg }: { pkg: CreditPackageItem }) {
  const t = useT().checkout
  const { refreshCurrentUser } = useAuth()
  const [order, setOrder] = useState<CreditTopupOrder | null>(null)
  const [creating, setCreating] = useState(true)
  const [cancelling, setCancelling] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const paidHandledRef = useRef(false)

  useEffect(() => {
    let cancelled = false
    paidHandledRef.current = false

    createCreditOrderDeduped(pkg.code)
      .then((res) => {
        if (cancelled) return
        setOrder(res.order)
        setError(null)
      })
      .catch((err: unknown) => {
        if (cancelled) return
        setError(apiErrorMessage(err))
      })
      .finally(() => {
        if (!cancelled) setCreating(false)
      })

    return () => {
      cancelled = true
    }
  }, [pkg.code])

  const { left, expired } = useQrDeadline(
    order?.expires_at ?? null,
    order?.payment_status === 'pending',
  )

  const effectiveStatus: SubscriptionPaymentStatus = useMemo(() => {
    if (!order) return 'pending'
    if (order.payment_status === 'pending' && (expired || order.is_expired)) {
      return 'expired'
    }
    return order.payment_status
  }, [order, expired])

  useEffect(() => {
    if (!order?.id || effectiveStatus !== 'pending') return
    let active = true
    let inFlight = false
    const intervalId = window.setInterval(async () => {
      if (inFlight || document.visibilityState === 'hidden') return
      inFlight = true
      try {
        const res = await getCreditOrder(order.id)
        if (!active) return
        setOrder(res.order)
        if (res.order.payment_status === 'paid' && !paidHandledRef.current) {
          paidHandledRef.current = true
          toast.success(`Đã nạp thành công +${formatNumberVN(pkg.credit_amount)} Credit vào ví!`)
          await refreshCurrentUser()
        }
      } catch {
        // Bỏ qua lỗi mạng thoáng qua
      } finally {
        inFlight = false
      }
    }, POLL_INTERVAL_MS)

    return () => {
      active = false
      window.clearInterval(intervalId)
    }
  }, [order?.id, effectiveStatus, pkg.credit_amount, refreshCurrentUser])

  const handleRefreshOrder = async () => {
    setCreating(true)
    setError(null)
    paidHandledRef.current = false
    try {
      const res = await createCreditOrder(pkg.code)
      setOrder(res.order)
    } catch (err: unknown) {
      setError(apiErrorMessage(err))
    } finally {
      setCreating(false)
    }
  }

  const handleCancelOrder = async () => {
    if (!order || cancelling) return
    setCancelling(true)
    try {
      const res = await cancelCreditOrder(order.id)
      setOrder(res.order)
    } catch (err: unknown) {
      toast.error(apiErrorMessage(err))
    } finally {
      setCancelling(false)
    }
  }

  if (!order && creating) {
    return (
      <div className="flex items-center gap-3 rounded-2xl border border-slate-200/70 bg-white p-6 text-sm text-slate-600 shadow-xs" role="status">
        <LoaderCircle aria-hidden="true" className="size-5 animate-spin text-jade-600" />
        Đang tạo mã QR nạp Credit...
      </div>
    )
  }

  if (!order && error) {
    return (
      <div className="flex flex-col items-start gap-4 rounded-2xl border border-red-200 bg-red-50 p-6" role="alert">
        <p className="m-0 text-sm font-medium text-red-700">{t.orderError(error)}</p>
        <button type="button" onClick={() => void handleRefreshOrder()} className={homeButton({ variant: 'primary', size: 'md' })}>
          <RefreshCw aria-hidden="true" />
          {t.retryCreateOrder}
        </button>
      </div>
    )
  }

  if (!order) return null

  return (
    <div className="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-8">
      <section className="flex flex-col gap-5 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="m-0 flex items-center gap-2.5 text-lg leading-7 font-bold text-slate-900">
            <Coins aria-hidden="true" className="size-5 text-jade-500" />
            Thông tin gói nạp Credit
          </h2>
          <span className="text-xs text-slate-500">
            Mã đơn: <span className="font-semibold text-slate-700 tabular-nums">{order.order_code}</span>
          </span>
        </div>
        <div className="rounded-xl border border-jade-100 bg-jade-50/60 p-4">
          <p className="m-0 text-lg font-bold text-slate-900">{pkg.name}</p>
          <p className="mt-2 mb-0 text-2xl font-bold text-jade-600 tabular-nums">
            +{formatNumberVN(pkg.credit_amount)} Credit vĩnh viễn
          </p>
          <p className="mt-1 mb-0 text-xs text-slate-600">
            Cộng thẳng vào số dư Credit tích lũy, không hết hạn theo chu kỳ tháng.
          </p>
        </div>
        <div className="mt-auto border-t border-slate-200/70 pt-4">
          <div className="flex items-center justify-between text-base font-bold text-slate-900">
            <span>Tổng thanh toán</span>
            <span className="tabular-nums">{formatNumberVN(order.amount_paid)} đ</span>
          </div>
        </div>
      </section>

      <section aria-labelledby="checkout-method-title" className="flex flex-col gap-5 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div className="min-w-0">
            <h2 id="checkout-method-title" className="m-0 flex items-center gap-2.5 text-lg leading-7 font-bold text-slate-900">
              <QrCode aria-hidden="true" className="size-5 text-jade-500" />
              {t.qr.title}
            </h2>
            <p className="mt-1 mb-0 text-sm leading-5 text-slate-500">{t.qr.description}</p>
          </div>
          <span className="inline-flex shrink-0 items-center rounded-full border border-jade-200 bg-jade-50 px-2.5 py-0.5 text-xs font-semibold text-jade-700">
            {t.qr.badge}
          </span>
        </div>

        {order.qr && (
          <QrPanel
            qr={order.qr}
            left={left}
            expired={expired}
            status={effectiveStatus}
            refreshing={creating}
            onRefresh={() => void handleRefreshOrder()}
          />
        )}

        <div className="mt-auto flex flex-col gap-5">
          <PaymentStatusPanel
            status={effectiveStatus}
            planName={pkg.name}
            orderCode={order.order_code}
            expectedAmount={order.amount_paid}
            receivedAmount={order.received_amount}
            cancelling={cancelling}
            onCancel={() => void handleCancelOrder()}
            onRefreshOrder={() => void handleRefreshOrder()}
          />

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
  )
}

function pickPlan(plans: Plan[], code: string | null) {
  const normalized = code?.trim().toLowerCase()
  if (normalized) return plans.find((plan) => plan.code.toLowerCase() === normalized)
  return plans.find((plan) => plan.code === 'pro') ?? plans.find((plan) => plan.price_vnd > 0)
}

function Checkout() {
  const t = useT().checkout
  const [params] = useSearchParams()
  const isCreditMode = params.get('type') === 'credits'
  const { data: plans, isPending, isError, error } = usePlans(!isCreditMode)
  const { data: creditPackages, isPending: loadingPackages } = useQuery({
    queryKey: ['credit-packages'],
    queryFn: getCreditPackages,
    enabled: isCreditMode,
  })
  const plan = plans ? pickPlan(plans, params.get('plan')) : undefined
  const selectedPkg = useMemo(() => {
    if (!isCreditMode || !creditPackages) return undefined
    const pkgCode = params.get('package')?.trim().toLowerCase()
    return creditPackages.find((p) => p.code.toLowerCase() === pkgCode) ?? creditPackages[0]
  }, [isCreditMode, creditPackages, params])

  let content: ReactNode
  if (isCreditMode) {
    if (loadingPackages) {
      content = <p className="m-0 text-sm text-slate-500">Đang tải thông tin gói nạp Credit...</p>
    } else if (!selectedPkg) {
      content = (
        <div className="flex flex-col items-start gap-4 rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs">
          <p className="m-0 text-sm text-slate-600">Không tìm thấy gói nạp Credit phù hợp.</p>
          <Link to={paths.upgrade} className={homeButton({ variant: 'primary', size: 'md' })}>
            {t.choosePlan}
          </Link>
        </div>
      )
    } else {
      content = <CreditCheckoutContent key={selectedPkg.code} pkg={selectedPkg} />
    }
  } else if (isPending) {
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
    content = <CheckoutContent key={plan.code} plan={plan} />
  }

  return <CheckoutShell>{content}</CheckoutShell>
}

export default Checkout
