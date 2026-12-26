const PRESERVED_KEYS = new Set([
  'storytoscene.locale',
  'storytoscene.admin.sidebar-collapsed',
  'storytoscene.sidebar.width',
  'storytoscene.director-chat-width.v1',
])

const ACTIVE_USER_KEY = 'storytoscene.active-user-id'

/** Xóa toàn bộ dữ liệu workspace cache theo tài khoản trong localStorage khi đăng xuất hoặc đổi user. */
export function clearUserLocalCaches(): void {
  try {
    const keysToRemove: string[] = []
    for (let i = 0; i < window.localStorage.length; i += 1) {
      const key = window.localStorage.key(i)
      if (!key) continue
      if (key.startsWith('storytoscene.') && !PRESERVED_KEYS.has(key)) {
        keysToRemove.push(key)
      }
    }
    for (const key of keysToRemove) {
      window.localStorage.removeItem(key)
    }
  } catch {
    // Bỏ qua khi trình duyệt chặn storage
  }
}

/** Đảm bảo cache local thuộc về đúng userId hiện tại; tự động dọn nếu đăng nhập tài khoản khác. */
export function syncCacheOwner(userId: string | number): void {
  try {
    const nextOwner = String(userId)
    const prevOwner = window.localStorage.getItem(ACTIVE_USER_KEY)
    const hasLegacyGlobalCache = window.localStorage.getItem('storytoscene.projects.v1') !== null

    if ((prevOwner !== null && prevOwner !== nextOwner) || (prevOwner === null && hasLegacyGlobalCache)) {
      clearUserLocalCaches()
    }

    window.localStorage.setItem(ACTIVE_USER_KEY, nextOwner)
  } catch {
    // Bỏ qua khi trình duyệt chặn storage
  }
}

export function getActiveCacheOwnerId(): string {
  try {
    return window.localStorage.getItem(ACTIVE_USER_KEY) || 'anon'
  } catch {
    return 'anon'
  }
}
