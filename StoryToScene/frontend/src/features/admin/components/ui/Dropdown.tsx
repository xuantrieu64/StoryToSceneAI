import type { ReactElement, ReactNode } from 'react'
import { Menu } from '@base-ui/react/menu'
import { cn } from '@/lib/utils'

type DropdownProps = {
  /** Nút kích hoạt – render trực tiếp (vd. <button>). */
  trigger: ReactElement
  children: ReactNode
  align?: 'start' | 'center' | 'end'
  className?: string
}

/** Menu thả xuống có hỗ trợ bàn phím (Base UI Menu). */
export function Dropdown({ trigger, children, align = 'end', className }: DropdownProps) {
  return (
    <Menu.Root modal={false}>
      <Menu.Trigger render={trigger} />
      <Menu.Portal>
        <Menu.Positioner align={align} sideOffset={8} className="z-[60]">
          <Menu.Popup
            className={cn(
              'min-w-56 rounded-xl border border-admin-border bg-admin-card p-1 font-sans text-sm text-slate-700 shadow-lg shadow-slate-900/10 outline-none',
              'origin-[var(--transform-origin)] transition-[transform,opacity] duration-150 data-[ending-style]:scale-95 data-[ending-style]:opacity-0 data-[starting-style]:scale-95 data-[starting-style]:opacity-0',
              className,
            )}
          >
            {children}
          </Menu.Popup>
        </Menu.Positioner>
      </Menu.Portal>
    </Menu.Root>
  )
}

const itemClass =
  'flex w-full cursor-default items-center gap-2.5 rounded-lg px-2.5 py-2 text-left outline-none select-none data-[highlighted]:bg-slate-100 data-[highlighted]:text-admin-fg [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-slate-400'

export function DropdownItem({ children, onClick, tone }: { children: ReactNode; onClick?: () => void; tone?: 'danger' }) {
  return (
    <Menu.Item onClick={onClick} className={cn(itemClass, tone === 'danger' && 'text-admin-danger data-[highlighted]:bg-red-50 data-[highlighted]:text-red-700 [&_svg]:text-red-500')}>
      {children}
    </Menu.Item>
  )
}

/** Mục dạng liên kết; truyền `render` để dùng <Link> của React Router. */
export function DropdownLinkItem({ children, render }: { children: ReactNode; render: ReactElement }) {
  return (
    <Menu.LinkItem render={render} className={itemClass}>
      {children}
    </Menu.LinkItem>
  )
}

export function DropdownSeparator() {
  return <Menu.Separator className="my-1 h-px bg-slate-100" />
}

export function DropdownLabel({ children }: { children: ReactNode }) {
  return <div className="px-2.5 py-2">{children}</div>
}
