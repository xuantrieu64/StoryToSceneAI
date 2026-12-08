
import { cn } from '@/lib/utils'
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

    return (
        <ActionLink
            href={href}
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
