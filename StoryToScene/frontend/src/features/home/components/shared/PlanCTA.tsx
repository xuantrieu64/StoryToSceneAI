
import { useT } from '@/i18n'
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
    const pricing = useT().home.pricing
    const isFree = planCode === 'free'

    return (
        <ActionLink
            href={href}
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
            {isFree ? pricing.plans.free.cta : pricing.buyNow}
        </ActionLink>
    )
}
