import { cva, type VariantProps } from 'class-variance-authority'

/**
 * Nút của khu quản trị – dùng chung cho <button>, <Link> và <a>.
 * Màu theo design system quản trị (token `.admin-theme` trong index.css: admin-primary = jade #00B074 của Homepage, slate = chữ/viền, admin-danger = nguy hiểm).
 */
export const adminButton = cva(
  'inline-flex shrink-0 items-center justify-center gap-2 rounded-lg text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:ring-offset-1 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0',
  {
    variants: {
      variant: {
        primary: 'bg-admin-primary text-admin-primary-foreground shadow-sm hover:bg-admin-primary-hover',
        secondary: 'bg-admin-card text-slate-700 ring-1 ring-admin-border hover:bg-admin-bg hover:text-admin-fg',
        ghost: 'text-slate-600 hover:bg-slate-100 hover:text-admin-fg',
        danger: 'bg-admin-danger text-white shadow-sm hover:bg-red-700',
      },
      size: {
        sm: 'h-8 px-3 text-[13px]',
        md: 'h-9 px-3.5',
        lg: 'h-10 px-4',
        icon: 'size-9',
        iconSm: 'size-8',
      },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
)

export type AdminButtonVariants = VariantProps<typeof adminButton>
