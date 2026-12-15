import { useCallback, useEffect, useState } from 'react'
import { useLocation } from 'react-router-dom'

const STORAGE_KEY = 'storytoscene.admin.sidebar-collapsed'
/** Từ breakpoint `lg` Sidebar cố định; nhỏ hơn là drawer. */
const DESKTOP_QUERY = '(min-width: 1024px)'

function readCollapsed(): boolean {
  try {
    return window.localStorage.getItem(STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

/**
 * Trạng thái Sidebar quản trị.
 * - `isDesktop`: màn hình ≥ lg.
 * - `collapsed`: thu gọn thành cột biểu tượng (màn hình ≥ lg), được lưu lại giữa các lần truy cập.
 * - `mobileOpen`: Sidebar dạng drawer (màn hình < lg); tự đóng khi chuyển trang hoặc nhấn Esc.
 */
export function useAdminSidebar() {
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(readCollapsed)
  // Drawer gắn với đường dẫn lúc mở → chuyển trang là tự đóng (không cần effect).
  const [openedAt, setOpenedAt] = useState<string | null>(null)
  const mobileOpen = openedAt === location.pathname
  const setMobileOpen = useCallback((open: boolean) => setOpenedAt(open ? location.pathname : null), [location.pathname])
  const [isDesktop, setIsDesktop] = useState(() => window.matchMedia(DESKTOP_QUERY).matches)

  const toggleCollapsed = useCallback(() => {
    setCollapsed((value) => {
      const next = !value
      try {
        window.localStorage.setItem(STORAGE_KEY, next ? '1' : '0')
      } catch {
        /* chỉ giữ trong phiên hiện tại */
      }
      return next
    })
  }, [])

  // Esc đóng drawer; khóa cuộn nền khi drawer mở.
  useEffect(() => {
    if (!mobileOpen) return
    const onKey = (event: KeyboardEvent) => event.key === 'Escape' && setMobileOpen(false)
    const { overflow } = document.body.style
    document.body.style.overflow = 'hidden'
    window.addEventListener('keydown', onKey)
    return () => {
      document.body.style.overflow = overflow
      window.removeEventListener('keydown', onKey)
    }
  }, [mobileOpen, setMobileOpen])

  // Theo dõi breakpoint; drawer tự đóng khi màn hình đủ rộng.
  useEffect(() => {
    const query = window.matchMedia(DESKTOP_QUERY)
    const onChange = () => {
      setIsDesktop(query.matches)
      if (query.matches) setMobileOpen(false)
    }
    query.addEventListener('change', onChange)
    return () => query.removeEventListener('change', onChange)
  }, [setMobileOpen])

  return {
    isDesktop,
    /** Chỉ thu gọn trên desktop; drawer luôn hiện đầy đủ nhãn. */
    collapsed: isDesktop && collapsed,
    toggleCollapsed,
    mobileOpen,
    openMobile: useCallback(() => setMobileOpen(true), [setMobileOpen]),
    closeMobile: useCallback(() => setMobileOpen(false), [setMobileOpen]),
  }
}
