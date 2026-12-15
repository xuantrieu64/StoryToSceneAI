
import { cn } from '@/lib/utils'
import { paths } from '@/routes/paths'
import { homeButton } from './button-styles'
import { ActionLink } from './ActionLink'

type PlanCTAProps = {
    planCode: string
    href?: string
    className?: string
}

export function PlanCTA({
    planCode,
    href,
    className,
}: PlanCTAProps) {
    const isFree = planCode === 'free'
    /** Gói trả phí mặc định đi tới trang Thanh toán (/checkout?plan=<code>). */
    const target = href ?? (isFree ? undefined : paths.checkoutPlan(planCode))

    return (
        <ActionLink
            href={target}
            unavailableLabel="Thanh toán trực tuyến sắp ra mắt"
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
            {isFree ? 'Bắt đầu miễn phí' : 'Mua ngay'}
        </ActionLink>
    )
}
