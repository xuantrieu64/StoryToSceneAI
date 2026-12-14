import { Popover } from '@base-ui/react/popover'
import { Bell, BellOff } from 'lucide-react'
import { useT } from '@/i18n'
import { adminButton, EmptyState } from './ui'

/** Nút thông báo. Backend chưa có API thông báo → chỉ hiển thị trạng thái chưa triển khai, không có dữ liệu giả. */
export function AdminNotifications() {
  const n = useT().admin.shell.notifications
  return (
    <Popover.Root>
      <Popover.Trigger aria-label={n.label} title={n.label} className={adminButton({ variant: 'ghost', size: 'icon' })}>
        <Bell aria-hidden="true" />
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Positioner align="end" sideOffset={8} className="z-[60]">
          <Popover.Popup className="w-[min(calc(100vw-24px),340px)] rounded-xl border border-admin-border bg-admin-card font-sans shadow-lg shadow-slate-900/10 outline-none">
            <Popover.Title className="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-admin-fg">{n.title}</Popover.Title>
            <EmptyState icon={BellOff} title={n.emptyTitle} description={n.emptyBody} className="py-8" />
          </Popover.Popup>
        </Popover.Positioner>
      </Popover.Portal>
    </Popover.Root>
  )
}
