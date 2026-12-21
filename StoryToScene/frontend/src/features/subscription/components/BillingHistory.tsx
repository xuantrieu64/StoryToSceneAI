import { useQuery } from '@tanstack/react-query'
import { ArrowRight, ReceiptText, RefreshCw } from 'lucide-react'
import { Link } from 'react-router-dom'
import { formatDate, formatDateTime, formatNumber, useT } from '@/i18n'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import { getSubscriptionOrders } from '@/services/subscriptionService'
import type { SubscriptionOrder, SubscriptionPaymentStatus } from '@/types/subscription'

const STATUS_BADGE_STYLES: Record<SubscriptionPaymentStatus, string> = {
  paid: 'border-jade-200 bg-jade-50 text-jade-700',
  pending: 'border-amber-200 bg-amber-50 text-amber-700',
  underpaid: 'border-red-200 bg-red-50 text-red-700',
  manual_review: 'border-orange-200 bg-orange-50 text-orange-700',
  expired: 'border-slate-200 bg-slate-100 text-slate-600',
  cancelled: 'border-slate-200 bg-slate-100 text-slate-500',
}

function resolveStatus(order: SubscriptionOrder): SubscriptionPaymentStatus {
  if (order.payment_status === 'pending' && order.is_expired) {
    return 'expired'
  }
  return order.payment_status
}

export function BillingHistory() {
  const t = useT().subscription.history
  const { data, isPending, isFetching, isError, error, refetch } = useQuery({
    queryKey: ['subscription', 'orders'],
    queryFn: getSubscriptionOrders,
  })

  const orders = data?.orders ?? []

  return (
    <section aria-labelledby="billing-history-title" className="rounded-2xl border border-slate-200/70 bg-white p-6 shadow-xs max-sm:p-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 id="billing-history-title" className="m-0 flex items-center gap-2.5 text-xl leading-7 font-bold text-slate-900">
            <ReceiptText aria-hidden="true" className="size-5 text-jade-500" strokeWidth={2} />
            {t.title}
          </h2>
          <p className="mt-1 mb-0 text-sm leading-5 text-slate-500">{t.description}</p>
        </div>

        <button
          type="button"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
        >
          <RefreshCw aria-hidden="true" className={cn('size-3.5', isFetching && 'animate-spin')} />
          {t.refresh}
        </button>
      </div>

      {isPending && (
        <p className="mt-5 mb-0 text-sm text-slate-500" role="status">
          {t.loading}
        </p>
      )}

      {isError && (
        <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert">
          <span>{t.loadFailed(apiErrorMessage(error))}</span>
          <button
            type="button"
            onClick={() => void refetch()}
            className="rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-red-700 ring-1 ring-red-200 hover:bg-red-100/60"
          >
            {t.retry}
          </button>
        </div>
      )}

      {!isPending && !isError && orders.length === 0 && (
        <p className="mt-5 mb-0 rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-6 text-center text-sm text-slate-500">
          {t.empty}
        </p>
      )}

      {!isPending && !isError && orders.length > 0 && (
        <div className="mt-5 overflow-x-auto">
          <table className="w-full min-w-[680px] border-collapse text-left text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                <th className="py-3 pr-4">{t.columns.orderCode}</th>
                <th className="px-4 py-3">{t.columns.plan}</th>
                <th className="px-4 py-3">{t.columns.amount}</th>
                <th className="px-4 py-3">{t.columns.status}</th>
                <th className="px-4 py-3">{t.columns.period}</th>
                <th className="py-3 pl-4 text-right">{t.columns.action}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {orders.map((order) => {
                const status = resolveStatus(order)
                const shortfall = Math.max(0, order.amount_paid - order.received_amount)
                const canResume = status === 'pending' && Boolean(order.plan?.code)

                return (
                  <tr key={order.id} className="align-top transition-colors hover:bg-slate-50/70">
                    <td className="py-3.5 pr-4 font-mono text-xs font-semibold text-slate-800 tabular-nums">
                      {order.order_code}
                    </td>

                    <td className="px-4 py-3.5">
                      <p className="m-0 font-semibold text-slate-900">{order.plan?.name ?? '—'}</p>
                      {order.plan?.duration_days ? (
                        <p className="mt-0.5 mb-0 text-xs text-slate-500">{t.cycleDays(order.plan.duration_days)}</p>
                      ) : null}
                    </td>

                    <td className="px-4 py-3.5 tabular-nums">
                      <p className="m-0 font-semibold text-slate-900">{formatNumber(order.amount_paid)} đ</p>
                      {order.received_amount > 0 && (
                        <p className="mt-0.5 mb-0 text-xs text-slate-500">
                          {t.receivedAmount(formatNumber(order.received_amount))}
                        </p>
                      )}
                      {status === 'underpaid' && shortfall > 0 && (
                        <p className="mt-0.5 mb-0 text-xs font-medium text-red-600">
                          {t.shortfallNote(formatNumber(shortfall))}
                        </p>
                      )}
                    </td>

                    <td className="px-4 py-3.5">
                      <span
                        className={cn(
                          'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
                          STATUS_BADGE_STYLES[status],
                        )}
                      >
                        {t.statuses[status]}
                      </span>
                    </td>

                    <td className="px-4 py-3.5 text-xs text-slate-600 tabular-nums">
                      {status === 'paid' && order.start_date && order.end_date ? (
                        <p className="m-0 font-medium text-slate-700">
                          {t.validPeriod(formatDate(order.start_date), formatDate(order.end_date))}
                        </p>
                      ) : null}
                      {order.created_at && (
                        <p className={cn('m-0 text-slate-500', status === 'paid' && order.end_date && 'mt-0.5')}>
                          {t.createdAt(formatDateTime(order.created_at))}
                        </p>
                      )}
                    </td>

                    <td className="py-3.5 pl-4 text-right">
                      {canResume && order.plan ? (
                        <Link
                          to={paths.checkoutPlan(order.plan.code)}
                          className="inline-flex items-center gap-1 rounded-lg bg-jade-500 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-jade-700"
                        >
                          {t.continuePay}
                          <ArrowRight aria-hidden="true" className="size-3.5" />
                        </Link>
                      ) : (
                        <span className="text-xs text-slate-400">—</span>
                      )}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}
