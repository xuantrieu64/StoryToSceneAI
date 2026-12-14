import type { HTMLAttributes } from 'react'
import { cva, type VariantProps } from 'class-variance-authority'
import { cn } from '@/lib/utils'

const badge = cva('inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-0.5 text-2xs font-semibold whitespace-nowrap ring-1 ring-inset', {
  variants: {
    tone: {
      neutral: 'bg-admin-bg text-slate-600 ring-admin-border',
      primary: 'bg-admin-primary-light text-admin-primary-strong ring-admin-primary-border',
      success: 'bg-green-50 text-green-700 ring-green-200',
      warning: 'bg-amber-50 text-amber-700 ring-amber-200',
      danger: 'bg-red-50 text-red-700 ring-red-200',
      dark: 'bg-white/5 text-slate-400 ring-white/10',
    },
  },
  defaultVariants: { tone: 'neutral' },
})

export function Badge({ className, tone, ...props }: HTMLAttributes<HTMLSpanElement> & VariantProps<typeof badge>) {
  return <span className={cn(badge({ tone }), className)} {...props} />
}
