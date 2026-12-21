import {
  Activity,
  Bot,
  Coins,
  Cpu,
  CreditCard,
  FileText,
  FolderTree,
  Image,
  LayoutDashboard,
  ListChecks,
  MessageSquare,
  Mic,
  Palette,
  Plug,
  Receipt,
  RefreshCcw,
  ScrollText,
  Settings,
  ShieldCheck,
  Tags,
  UserCog,
  Users,
  BarChart3,
  type LucideIcon,
} from 'lucide-react'
import type { Messages } from '@/i18n'

/**
 * Cấu hình menu quản trị – NGUỒN DUY NHẤT cho Sidebar, Breadcrumb, Tìm nhanh và route.
 *
 * Thêm một module mới:
 *  1. Thêm khóa nhãn vào `admin.menu.items` (i18n vi + en).
 *  2. Thêm một mục vào nhóm tương ứng bên dưới với `status: 'planned'`
 *     → tự có mục menu + route + trang giữ chỗ.
 *  3. Khi backend có API: tạo trang và đăng ký trong `routes/adminRoutes.tsx`, đổi `status` thành `'live'`.
 */

export type AdminMenuItemId = keyof Messages['admin']['menu']['items']
export type AdminMenuGroupId = keyof Messages['admin']['menu']['groups']

/**
 * - `live`: có backend thật.
 * - `preview`: đã có giao diện nhưng backend chưa có API (chạy dữ liệu demo do trang tự khai báo).
 * - `planned`: chưa triển khai – route hiển thị trang giữ chỗ, không có dữ liệu.
 */
export type AdminModuleStatus = 'live' | 'preview' | 'planned'

export type AdminMenuItem = {
  id: AdminMenuItemId
  /** Đường dẫn tuyệt đối. Mục cha (có `children`) dùng làm đích khi Sidebar thu gọn. */
  path: string
  icon: LucideIcon
  status: AdminModuleStatus
  /** Các mẫu route khác cũng thuộc mục này (vd. trang sửa bài thuộc "Bài viết"). */
  match?: readonly string[]
  children?: readonly AdminMenuItem[]
}

export type AdminMenuGroup = {
  id: AdminMenuGroupId
  items: readonly AdminMenuItem[]
}

export const ADMIN_HOME = '/admin'

export const adminMenu: readonly AdminMenuGroup[] = [
  {
    id: 'overview',
    items: [{ id: 'dashboard', path: ADMIN_HOME, icon: LayoutDashboard, status: 'live' }],
  },
  {
    id: 'content',
    items: [
      {
        id: 'posts',
        path: '/admin/blog',
        icon: FileText,
        status: 'live',
        match: ['/admin/blog/:postId/edit'],
        children: [
          { id: 'postsAll', path: '/admin/blog', icon: ListChecks, status: 'live' },
          { id: 'postsNew', path: '/admin/blog/new', icon: FileText, status: 'live' },
        ],
      },
      { id: 'categories', path: '/admin/blog/categories', icon: FolderTree, status: 'live', match: ['/admin/blog/taxonomies'] },
      { id: 'tags', path: '/admin/blog/tags', icon: Tags, status: 'live' },
      { id: 'media', path: '/admin/media', icon: Image, status: 'planned' },
      { id: 'comments', path: '/admin/comments', icon: MessageSquare, status: 'planned' },
    ],
  },
  {
    id: 'users',
    items: [
      { id: 'users', path: '/admin/users', icon: Users, status: 'live' },
      { id: 'administrators', path: '/admin/administrators', icon: UserCog, status: 'planned' },
      { id: 'roles', path: '/admin/roles', icon: ShieldCheck, status: 'planned' },
    ],
  },
  {
    id: 'business',
    items: [
      { id: 'plans', path: '/admin/plans', icon: CreditCard, status: 'live' },
      { id: 'credits', path: '/admin/credits', icon: Coins, status: 'planned' },
      { id: 'transactions', path: '/admin/transactions', icon: Receipt, status: 'planned' },
      { id: 'subscriptions', path: '/admin/subscriptions', icon: RefreshCcw, status: 'live' },
    ],
  },
  {
    id: 'ai',
    items: [
      { id: 'voices', path: '/admin/voices', icon: Mic, status: 'live' },
      { id: 'styles', path: '/admin/styles', icon: Palette, status: 'live' },
      { id: 'aiProviders', path: '/admin/ai/providers', icon: Plug, status: 'planned' },
      { id: 'aiModels', path: '/admin/ai/models', icon: Cpu, status: 'planned' },
      { id: 'aiJobs', path: '/admin/ai/jobs', icon: Bot, status: 'planned' },
      { id: 'aiUsage', path: '/admin/ai/usage', icon: BarChart3, status: 'planned' },
    ],
  },
  {
    id: 'system',
    items: [
      { id: 'activityLogs', path: '/admin/logs/activity', icon: Activity, status: 'planned' },
      { id: 'systemLogs', path: '/admin/logs/system', icon: ScrollText, status: 'planned' },
      { id: 'settings', path: '/admin/settings', icon: Settings, status: 'planned' },
    ],
  },
]
