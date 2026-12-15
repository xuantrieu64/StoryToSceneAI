import { useEffect, useState } from 'react'

/**
 * Thời điểm hiện tại cho việc tính trạng thái "đang tạo".
 * Chỉ chạy interval khi `deadline > Date.now()` và tự dừng ngay khi qua deadline.
 */
export function useNow(deadline: number, intervalMs = 500) {
  const [now, setNow] = useState(() => Date.now())

  useEffect(() => {
    if (deadline <= Date.now()) return

    const timer = window.setInterval(() => {
      const current = Date.now()
      setNow(current)
      if (current >= deadline) {
        window.clearInterval(timer)
      }
    }, intervalMs)

    return () => window.clearInterval(timer)
  }, [deadline, intervalMs])

  return now
}
