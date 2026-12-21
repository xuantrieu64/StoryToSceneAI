
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import { homeButton } from './button-styles'
import { ActionLink } from './ActionLink'

type PlanCTAProps = {
    planCode: string
    href?: string
    label?: string
    disabled?: boolean
    className?: string
}

export function PlanCTA({
    planCode,
    href,
    label,
    disabled = false,
    className,
}: PlanCTAProps) {
    const pricing = useT().home.pricing
    const isFree = planCode === 'free'
    /** Gói trả phí mặc định đi tới trang Thanh toán (/checkout?plan=<code>). */
    const target = href ?? (isFree ? undefined : paths.checkoutPlan(planCode))
    const text = label ?? (isFree ? pricing.plans.free.cta : pricing.buyNow)

    if (disabled) {
        return (
            <button
                type="button"
                disabled
                className={cn(
                    'mt-8 cursor-not-allowed border border-slate-200 bg-slate-100 text-slate-500 shadow-none hover:bg-slate-100',
                    homeButton({
                        variant: 'outline',
                        size: 'block',
                    }),
                    className,
                )}
            >
                {text}
            </button>
        )
    }

    return (
        <ActionLink
            href={target}
            unavailableLabel={pricing.checkoutUnavailable}
            className={cn(
                'mt-8',
                homeButton({
                    variant: isFree ? 'outline' : 'primary',
                    size: 'block',
                }),
                !isFree && 'bg-jade-500 shadow-none hover:bg-jade-800',
                className,
            )}
        >
            {text}
        </ActionLink>
    )
}
