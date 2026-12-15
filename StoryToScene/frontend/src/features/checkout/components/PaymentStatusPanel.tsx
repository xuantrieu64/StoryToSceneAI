import { AlertTriangle, CircleCheck, CircleX, LoaderCircle } from 'lucide-react'
import { Link } from 'react-router-dom'
import { homeButton } from '@/features/home/components/shared/button-styles'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import type { SubscriptionPaymentStatus } from '@/types/subscription'

type PaymentStatusPanelProps = {
  status: SubscriptionPaymentStatus
  planName: string
  orderCode: string
  expectedAmount: number
  receivedAmount: number
  cancelling?: boolean
  onCancel?: () => void
  onRefreshOrder?: () => void
}

export function PaymentStatusPanel({
  status,
  planName,
  orderCode,
  expectedAmount,
  receivedAmount,
  cancelling = false,
  onCancel,
  onRefreshOrder,
}: PaymentStatusPanelProps) {
  const t = useT().checkout.status
  const shortfall = Math.max(0, expectedAmount - receivedAmount)

  const configMap = {
    pending: {
      icon: <LoaderCircle aria-hidden="true" className="size-6 animate-spin" />,
      tone: 'border-amber-200 bg-amber-50',
      iconTone: 'bg-amber-100 text-amber-600',
      title: t.pendingTitle,
      description: t.pendingDescription,
    },
    paid: {
      icon: <CircleCheck aria-hidden="true" className="size-6" />,
      tone: 'border-jade-200 bg-jade-50',
      iconTone: 'bg-jade-100 text-jade-600',
      title: t.successTitle,
      description: t.successDescription(planName),
    },
    underpaid: {
      icon: <AlertTriangle aria-hidden="true" className="size-6" />,
      tone: 'border-red-200 bg-red-50',
      iconTone: 'bg-red-100 text-red-600',
      title: t.underpaidTitle,
      description: t.underpaidDescription(
        orderCode,
        `${formatNumberVN(receivedAmount)} đ`,
        `${formatNumberVN(expectedAmount)} đ`,
        `${formatNumberVN(shortfall)} đ`,
      ),
    },
    manual_review: {
      icon: <AlertTriangle aria-hidden="true" className="size-6" />,
      tone: 'border-amber-200 bg-amber-50',
      iconTone: 'bg-amber-100 text-amber-600',
      title: t.manualReviewTitle,
      description: t.manualReviewDescription(orderCode),
    },
    cancelled: {
      icon: <CircleX aria-hidden="true" className="size-6" />,
      tone: 'border-slate-200 bg-slate-50',
      iconTone: 'bg-slate-200 text-slate-600',
      title: t.cancelledTitle,
      description: t.cancelledDescription,
    },
    expired: {
      icon: <CircleX aria-hidden="true" className="size-6" />,
      tone: 'border-red-200 bg-red-50',
      iconTone: 'bg-red-100 text-red-600',
      title: t.failedTitle,
      description: t.failedDescription,
    },
  } as const

  const config = configMap[status]
  const isAlert = status === 'underpaid' || status === 'expired' || status === 'manual_review'

  return (
    <div
      role={isAlert ? 'alert' : 'status'}
      className={cn('animate-in fade-in-0 slide-in-from-bottom-2 rounded-xl border p-4 duration-300 sm:p-5', config.tone)}
    >
      <div className="flex items-start gap-3.5">
        <span className={cn('grid size-11 shrink-0 place-items-center rounded-full', config.iconTone)}>{config.icon}</span>
        <div className="min-w-0 flex-1">
          <p className="m-0 text-base leading-6 font-bold text-slate-900">{config.title}</p>
          <p className="mt-1 mb-0 text-sm leading-5 text-slate-600">{config.description}</p>
          {status === 'pending' && (
            <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-amber-100" aria-hidden="true">
              <div className="h-full w-1/3 animate-[checkout-progress_1.4s_ease-in-out_infinite] rounded-full bg-amber-400" />
            </div>
          )}
        </div>
      </div>

      <div className="mt-4 flex flex-col gap-2.5 sm:flex-row">
        {status === 'paid' && (
          <Link to={paths.dashboard} className={homeButton({ variant: 'primary', size: 'md', className: 'w-full sm:w-auto' })}>
            {t.goToDashboard}
          </Link>
        )}
        {(status === 'cancelled' || status === 'expired') && onRefreshOrder && (
          <button
            type="button"
            onClick={onRefreshOrder}
            className={homeButton({ variant: 'primary', size: 'md', className: 'w-full sm:w-auto' })}
          >
            {t.tryAgain}
          </button>
        )}
        {status === 'pending' && onCancel && (
          <button
            type="button"
            disabled={cancelling}
            onClick={onCancel}
            className={homeButton({
              variant: 'outline',
              size: 'md',
              className: 'w-full sm:w-auto disabled:cursor-not-allowed disabled:opacity-60',
            })}
          >
            {t.cancel}
          </button>
        )}
      </div>
    </div>
  )
}
