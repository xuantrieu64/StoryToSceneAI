import { lazy, type ComponentType, type ReactElement } from 'react'
import type { AdminMenuItemId } from '@/features/admin/config/admin-menu'
import { adminLeaves } from '@/features/admin/lib/admin-nav'

/*
 * Route khu quản trị – sinh từ cấu hình menu (features/admin/config/admin-menu.ts).
 * Mục menu có trang thật được khai báo trong `pages`; mục `planned` tự nhận trang giữ chỗ.
 * Tất cả nằm dưới route cha /admin (RequireAdmin + AdminLayout) – xem AppRouter.
 */

const AdminDashboard = lazy(() => import('@/Page/admin/AdminDashboard'))
const AdminPosts = lazy(() => import('@/Page/admin/AdminPosts'))
const AdminPostEditor = lazy(() => import('@/Page/admin/AdminPostEditor'))
const AdminTaxonomies = lazy(() => import('@/Page/admin/AdminTaxonomies'))
const AdminPlans = lazy(() => import('@/Page/admin/AdminPlans'))
const AdminSubscriptions = lazy(() => import('@/Page/admin/AdminSubscriptions'))
const AdminUsers = lazy(() => import('@/Page/admin/AdminUsers'))
const AdminVoices = lazy(() => import('@/Page/admin/AdminVoices'))
const AdminStyles = lazy(() => import('@/Page/admin/AdminStyles'))
const AdminCredits = lazy(() => import('@/Page/admin/AdminCredits'))
const AdminAiProviders = lazy(() => import('@/Page/admin/AdminAiProviders'))
const AdminAiModels = lazy(() => import('@/Page/admin/AdminAiModels'))
const AdminAiUsage = lazy(() => import('@/Page/admin/AdminAiUsage'))
const AdminSettings = lazy(() => import('@/Page/admin/AdminSettings'))
const AdminModulePlaceholder = lazy(() => import('@/Page/admin/AdminModulePlaceholder'))
const AdminNotFound = lazy(() => import('@/Page/admin/AdminNotFound'))

/** Trang thật của từng mục menu. */
const pages: Partial<Record<AdminMenuItemId, ComponentType>> = {
  dashboard: AdminDashboard,
  postsAll: AdminPosts,
  postsNew: AdminPostEditor,
  categories: () => <AdminTaxonomies kind="categories" />,
  tags: () => <AdminTaxonomies kind="tags" />,
  users: AdminUsers,
  voices: AdminVoices,
  styles: AdminStyles,
  plans: AdminPlans,
  subscriptions: AdminSubscriptions,
  credits: AdminCredits,
  transactions: () => <AdminAiUsage defaultTab="reservations" />,
  aiProviders: AdminAiProviders,
  aiModels: AdminAiModels,
  aiUsage: () => <AdminAiUsage defaultTab="usage" />,
  settings: AdminSettings,
}

/** Route không có mục menu riêng (vẫn được gán vào mục menu qua `match` để active/breadcrumb). */
const extraRoutes: AdminRoute[] = [
  { path: 'blog/:postId/edit', element: <AdminPostEditor /> },
  { path: 'blog/taxonomies', element: <AdminTaxonomies /> },
]

export type AdminRoute = { path?: string; index?: boolean; element: ReactElement }

/** '/admin/blog/new' → 'blog/new'; '/admin' → index. */
function toChildPath(path: string): Pick<AdminRoute, 'path' | 'index'> {
  const relative = path.replace(/^\/admin\/?/, '')
  return relative ? { path: relative } : { index: true }
}

export const adminRoutes: AdminRoute[] = [
  ...adminLeaves().map(({ item }) => {
    const Page = pages[item.id]
    return { ...toChildPath(item.path), element: Page ? <Page /> : <AdminModulePlaceholder item={item} /> }
  }),
  ...extraRoutes,
  { path: '*', element: <AdminNotFound /> },
]
