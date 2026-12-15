import { ArrowLeft, SearchX } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ADMIN_HOME } from '@/features/admin/config/admin-menu'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Card, EmptyState, adminButton } from '@/features/admin/components/ui'
import { useT } from '@/i18n'

/** 404 bên trong khung quản trị (giữ Sidebar để người dùng điều hướng tiếp). */
function AdminNotFound() {
  const n = useT().admin.shell.notFound
  return (
    <AdminPage title={n.title}>
      <Card>
        <EmptyState
          icon={SearchX}
          title={n.title}
          description={n.body}
          className="py-16"
          action={
            <Link to={ADMIN_HOME} className={adminButton({ variant: 'secondary' })}>
              <ArrowLeft aria-hidden="true" /> {n.back}
            </Link>
          }
        />
      </Card>
    </AdminPage>
  )
}

export default AdminNotFound
