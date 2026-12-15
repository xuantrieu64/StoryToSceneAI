import { useEffect, type ReactNode } from 'react'
import { useT } from '@/i18n'
import { useSetAdminPageTitle } from '../lib/admin-page-context'

type AdminPageProps = { title: string; description?: ReactNode; actions?: ReactNode; children: ReactNode }

/**
 * Khung nội dung của một trang quản trị (tiêu đề, mô tả, thao tác).
 * Sidebar + Header nằm ở `layouts/AdminLayout` (route cha) nên không render lại khi chuyển trang.
 */
export function AdminPage({ title, description, actions, children }: AdminPageProps) {
  const s = useT().admin.shell
  const setPageTitle = useSetAdminPageTitle()

  useEffect(() => {
    setPageTitle(title)
    return () => setPageTitle(null)
  }, [setPageTitle, title])

  return (
    <>
      <title>{s.docTitle(title)}</title>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div className="min-w-0">
          <h1 className="text-2xl leading-8 font-bold tracking-[-0.02em] text-admin-fg">{title}</h1>
          {description && <p className="mt-1 max-w-2xl text-sm leading-6 text-admin-muted">{description}</p>}
        </div>
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </div>
      {children}
    </>
  )
}
