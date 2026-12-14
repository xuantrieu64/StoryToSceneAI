import { ArrowLeft, Construction } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ADMIN_HOME, type AdminMenuItem } from '@/features/admin/config/admin-menu'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Badge, Card, adminButton } from '@/features/admin/components/ui'
import { useT } from '@/i18n'

/**
 * Trang giữ chỗ cho module có trong menu nhưng backend chưa có API.
 * Không hiển thị dữ liệu mẫu – chỉ mô tả mục đích module và trạng thái "Chưa triển khai".
 */
function AdminModulePlaceholder({ item }: { item: AdminMenuItem }) {
  const a = useT().admin
  const meta = a.menu.items[item.id]
  const Icon = item.icon

  return (
    <AdminPage title={meta.label} description={meta.description}>
      <Card className="flex flex-col items-center px-6 py-14 text-center sm:py-20">
        <span className="relative grid size-14 place-items-center rounded-2xl bg-admin-primary-light text-admin-primary-strong">
          <Icon aria-hidden="true" className="size-6" />
          <span className="absolute -right-1.5 -bottom-1.5 grid size-6 place-items-center rounded-full bg-admin-card text-admin-warning ring-1 ring-admin-border">
            <Construction aria-hidden="true" className="size-3.5" />
          </span>
        </span>
        <Badge tone="warning" className="mt-5">
          {a.module.badge}
        </Badge>
        <h2 className="mt-3 text-lg font-semibold text-admin-fg">{a.module.title}</h2>
        <p className="mt-2 max-w-md text-sm leading-6 text-admin-muted">{a.module.body}</p>
        <Link to={ADMIN_HOME} className={adminButton({ variant: 'secondary', className: 'mt-6' })}>
          <ArrowLeft aria-hidden="true" /> {a.module.back}
        </Link>
      </Card>
    </AdminPage>
  )
}

export default AdminModulePlaceholder
