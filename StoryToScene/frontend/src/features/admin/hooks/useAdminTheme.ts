import { useEffect } from 'react'

/**
 * Gắn design token của khu quản trị (lớp `.admin-theme` trong index.css) lên <html> trong lúc
 * component đang hiển thị – để cả hộp thoại/menu render qua Portal cũng nhận đúng màu thương hiệu.
 * Gỡ khi rời khu quản trị nên không ảnh hưởng giao diện người dùng. Đếm tham chiếu để
 * RequireAdmin + AdminLayout (lồng nhau) không gỡ lớp của nhau.
 */
let mounted = 0

export function useAdminTheme() {
  useEffect(() => {
    const root = document.documentElement
    mounted += 1
    root.classList.add('admin-theme')
    return () => {
      mounted -= 1
      if (mounted === 0) root.classList.remove('admin-theme')
    }
  }, [])
}
