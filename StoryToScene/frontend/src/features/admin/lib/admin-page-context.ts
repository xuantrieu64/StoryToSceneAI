import { createContext, useContext } from 'react'

/** Trang con báo tiêu đề của mình lên khung quản trị (Breadcrumb + tiêu đề tab). */
export const AdminPageTitleContext = createContext<(title: string | null) => void>(() => undefined)

export function useSetAdminPageTitle() {
  return useContext(AdminPageTitleContext)
}
