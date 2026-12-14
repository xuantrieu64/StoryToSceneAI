import { matchPath } from 'react-router-dom'
import { adminMenu, type AdminMenuGroup, type AdminMenuItem } from '../config/admin-menu'

/** Mục menu "lá" (có trang riêng) kèm nhóm và mục cha. */
export type AdminLeaf = { item: AdminMenuItem; parent?: AdminMenuItem; group: AdminMenuGroup }

/**
 * Vị trí hiện tại trong menu: dùng cho trạng thái active và Breadcrumb.
 * `exact`: đang ở đúng trang của mục menu (false khi khớp qua `match`, vd. trang sửa bài).
 */
export type AdminTrail = { group: AdminMenuGroup; parent?: AdminMenuItem; item: AdminMenuItem; exact: boolean }

export function adminLeaves(menu: readonly AdminMenuGroup[] = adminMenu): AdminLeaf[] {
  return menu.flatMap((group) =>
    group.items.flatMap((item) =>
      item.children?.length ? item.children.map((child) => ({ item: child, parent: item, group })) : [{ item, group }],
    ),
  )
}

const matches = (pattern: string, pathname: string) => matchPath({ path: pattern, end: true }, pathname) !== null

/**
 * Tìm mục menu ứng với đường dẫn. Ưu tiên khớp chính xác với mục lá,
 * sau đó tới các mẫu `match` (của mục lá hoặc mục cha – khi đó mục cha là mục đang xem).
 */
export function findAdminTrail(pathname: string, menu: readonly AdminMenuGroup[] = adminMenu): AdminTrail | null {
  const path = pathname.length > 1 ? pathname.replace(/\/+$/, '') : pathname
  const leaves = adminLeaves(menu)

  const exact = leaves.find(({ item }) => matches(item.path, path))
  if (exact) return { ...exact, exact: true }

  const byPattern = leaves.find(({ item }) => item.match?.some((pattern) => matches(pattern, path)))
  if (byPattern) return { ...byPattern, exact: false }

  for (const group of menu) {
    for (const item of group.items) {
      if (item.children?.length && item.match?.some((pattern) => matches(pattern, path))) return { group, item, exact: false }
    }
  }
  return null
}

/** Bỏ dấu tiếng Việt để tìm "goi dich vu" vẫn ra "Gói dịch vụ". */
export function normalizeSearch(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .trim()
}
