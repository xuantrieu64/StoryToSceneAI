import { useState } from 'react'
import { ChevronDown } from 'lucide-react'
import { Link } from 'react-router-dom'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import type { AdminMenuGroup as MenuGroup, AdminMenuItem, AdminModuleStatus } from '../config/admin-menu'
import type { AdminTrail } from '../lib/admin-nav'
import { Badge, Tooltip } from './ui'

type GroupProps = { group: MenuGroup; trail: AdminTrail | null; collapsed: boolean; first?: boolean }

/** Một nhóm menu trong Sidebar (tiêu đề nhóm + các mục, hỗ trợ mục cha/con). */
export function AdminMenuGroup({ group, trail, collapsed, first }: GroupProps) {
  const a = useT().admin
  const label = a.menu.groups[group.id]
  return (
    <div role="group" aria-label={label}>
      {collapsed ? (
        !first && <div aria-hidden="true" className="mx-2 mb-3 h-px bg-admin-sidebar-border" />
      ) : (
        <p className="px-3 pb-1.5 text-2xs font-semibold tracking-[0.08em] text-admin-muted uppercase">{label}</p>
      )}
      <ul className="space-y-0.5">
        {group.items.map((item) =>
          item.children?.length ? (
            <ParentEntry key={item.id} item={item} trail={trail} collapsed={collapsed} />
          ) : (
            <li key={item.id}>
              <Entry item={item} active={trail?.item.id === item.id} collapsed={collapsed} />
            </li>
          ),
        )}
      </ul>
    </div>
  )
}

const rowClass = (active: boolean, collapsed: boolean) =>
  cn(
    'group/entry relative flex h-9 w-full items-center gap-3 rounded-lg text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none',
    collapsed ? 'justify-center px-0' : 'px-3',
    active ? 'bg-admin-sidebar-active text-admin-sidebar-active-foreground' : 'text-slate-300 hover:bg-admin-sidebar-hover hover:text-white',
  )

const iconClass = (active: boolean) =>
  cn('size-[18px] shrink-0 transition-colors', active ? 'text-admin-sidebar-icon-active' : 'text-slate-400 group-hover/entry:text-slate-200')

function ActiveBar({ active }: { active: boolean }) {
  return active ? <span aria-hidden="true" className="absolute top-2 bottom-2 -left-3 w-[3px] rounded-r-full bg-admin-sidebar-accent" /> : null
}

function StatusBadge({ status }: { status: AdminModuleStatus }) {
  const s = useT().admin.shell.status
  if (status === 'planned') return <Badge tone="dark" className="ml-auto font-medium">{s.planned}</Badge>
  if (status === 'preview') return <Badge className="ml-auto bg-amber-400/10 text-amber-300 ring-amber-400/20">{s.preview}</Badge>
  return null
}

function Entry({ item, active, collapsed }: { item: AdminMenuItem; active: boolean; collapsed: boolean }) {
  const label = useT().admin.menu.items[item.id].label
  const Icon = item.icon
  return (
    <Tooltip label={label} side="right" disabled={!collapsed}>
      <Link to={item.path} aria-current={active ? 'page' : undefined} aria-label={collapsed ? label : undefined} className={rowClass(active, collapsed)}>
        <ActiveBar active={active} />
        <Icon aria-hidden="true" className={iconClass(active)} />
        {!collapsed && (
          <>
            <span className="truncate">{label}</span>
            <StatusBadge status={item.status} />
          </>
        )}
      </Link>
    </Tooltip>
  )
}

function ParentEntry({ item, trail, collapsed }: { item: AdminMenuItem; trail: AdminTrail | null; collapsed: boolean }) {
  const a = useT().admin
  const label = a.menu.items[item.id].label
  const activeWithin = trail?.parent?.id === item.id || trail?.item.id === item.id
  const [userOpen, setUserOpen] = useState<boolean | null>(null)
  // Tự mở khi đang ở trong nhóm, trừ khi người dùng đã chủ động đóng/mở.
  const open = userOpen ?? activeWithin
  const Icon = item.icon
  const listId = `admin-menu-${item.id}`

  if (collapsed) {
    return (
      <li>
        <Entry item={item} active={activeWithin} collapsed />
      </li>
    )
  }

  return (
    <li>
      <button
        type="button"
        aria-expanded={open}
        aria-controls={listId}
        onClick={() => setUserOpen(!open)}
        className={rowClass(activeWithin && !open, false)}
      >
        <ActiveBar active={activeWithin && !open} />
        <Icon aria-hidden="true" className={iconClass(activeWithin)} />
        <span className="truncate">{label}</span>
        <ChevronDown aria-hidden="true" className={cn('ml-auto size-4 text-admin-muted transition-transform', open && 'rotate-180')} />
      </button>
      <ul id={listId} hidden={!open} className="mt-0.5 ml-[21px] space-y-0.5 border-l border-admin-sidebar-border pl-2">
        {item.children?.map((child) => {
          const active = trail?.item.id === child.id
          return (
            <li key={child.id}>
              <Link
                to={child.path}
                aria-current={active ? 'page' : undefined}
                className={cn(
                  'flex h-8 items-center gap-2 rounded-md px-2.5 text-[13px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/60 focus-visible:outline-none',
                  active ? 'bg-admin-sidebar-active text-admin-sidebar-active-foreground' : 'text-slate-400 hover:bg-admin-sidebar-hover hover:text-white',
                )}
              >
                <span aria-hidden="true" className={cn('size-1.5 shrink-0 rounded-full', active ? 'bg-admin-sidebar-accent' : 'bg-slate-600')} />
                <span className="truncate">{a.menu.items[child.id].label}</span>
                <StatusBadge status={child.status} />
              </Link>
            </li>
          )
        })}
      </ul>
    </li>
  )
}
