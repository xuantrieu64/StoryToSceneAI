import type { ReactNode } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { X } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

const dialogWidths = {
  md: 'w-[min(calc(100vw-24px),720px)]',
  lg: 'w-[min(calc(100vw-24px),840px)]',
  xl: 'w-[min(calc(100vw-24px),960px)]',
} as const

type AdminDialogProps = {
  open: boolean
  title: string
  description?: string
  icon?: ReactNode
  size?: keyof typeof dialogWidths
  onClose: () => void
  /** Thân hộp thoại – có thể là một <form> bọc cả phần footer. */
  children: ReactNode
}

/** Khung hộp thoại cho trang Quản trị (tông jade, toàn màn hình trên điện thoại). */
export function AdminDialog({ open, title, description, icon, size = 'md', onClose, children }: AdminDialogProps) {
  const t = useT()
  return (
    <Dialog.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-50 bg-slate-900/30 backdrop-blur-[1px]" />
        <Dialog.Popup className={cn('fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100dvh-24px)] -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-2xl bg-admin-card font-sans shadow-2xl outline-none max-[560px]:h-dvh max-[560px]:max-h-dvh max-[560px]:w-full max-[560px]:rounded-none', dialogWidths[size])}>
          <header className="flex shrink-0 items-start gap-3 border-b border-slate-100 px-6 py-4 max-[560px]:px-4">
            {icon && <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-admin-primary-light text-admin-primary-strong">{icon}</span>}
            <div className="min-w-0 flex-1">
              <Dialog.Title className="m-0 text-lg leading-7 font-bold tracking-[-0.01em] text-admin-fg">{title}</Dialog.Title>
              {description && <Dialog.Description className="m-0 text-[13px] leading-5 text-admin-muted">{description}</Dialog.Description>}
            </div>
            <Dialog.Close aria-label={t.common.close} className="grid size-8 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none">
              <X aria-hidden="true" className="size-5" />
            </Dialog.Close>
          </header>
          {children}
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

/** Vùng cuộn nội dung + footer cố định của AdminDialog. */
export function AdminDialogBody({ children }: { children: ReactNode }) {
  return <div className="min-h-0 flex-1 overflow-y-auto px-6 py-5 max-[560px]:px-4">{children}</div>
}

export function AdminDialogFooter({ children }: { children: ReactNode }) {
  return <footer className="flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 bg-admin-bg px-6 py-4 max-[560px]:px-4">{children}</footer>
}

export const dialogSecondaryButton =
  'inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-admin-card px-4 text-sm font-semibold text-slate-700 ring-1 ring-admin-border hover:bg-admin-bg disabled:opacity-50'
export const dialogPrimaryButton =
  'inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-admin-primary px-5 text-sm font-semibold text-admin-primary-foreground shadow-sm hover:bg-admin-primary-hover disabled:cursor-not-allowed disabled:opacity-50'
