import type { ReactElement, ReactNode } from 'react'
import { Tooltip as BaseTooltip } from '@base-ui/react/tooltip'

type TooltipProps = {
  label: ReactNode
  /** Phần tử kích hoạt (button/link) – được render trực tiếp, không bọc thêm thẻ. */
  children: ReactElement
  side?: 'top' | 'right' | 'bottom' | 'left'
  /** Tắt tooltip mà không đổi cấu trúc DOM (vd. Sidebar đang mở rộng đã hiện nhãn). */
  disabled?: boolean
}

export function Tooltip({ label, children, side = 'top', disabled }: TooltipProps) {
  return (
    <BaseTooltip.Root disabled={disabled}>
      <BaseTooltip.Trigger render={children} />
      <BaseTooltip.Portal>
        <BaseTooltip.Positioner side={side} sideOffset={8} className="z-[70]">
          <BaseTooltip.Popup className="rounded-md bg-slate-900 px-2 py-1 font-sans text-xs font-medium text-white shadow-lg ring-1 ring-white/10">
            {label}
          </BaseTooltip.Popup>
        </BaseTooltip.Positioner>
      </BaseTooltip.Portal>
    </BaseTooltip.Root>
  )
}
