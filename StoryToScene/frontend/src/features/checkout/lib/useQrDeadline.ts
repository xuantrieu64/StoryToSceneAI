import { useEffect, useState } from 'react'

/** Đếm ngược thời hạn mã QR theo mốc `expiresAt` từ backend (không lệch khi tab bị treo). */
export function useQrDeadline(expiresAt: string | null, active = true) {
  const [now, setNow] = useState(() => Date.now())
  const deadlineMs = expiresAt ? Date.parse(expiresAt) : 0
  const validDeadline = Number.isFinite(deadlineMs) && deadlineMs > 0
  const left = validDeadline ? Math.max(0, Math.ceil((deadlineMs - now) / 1000)) : 0
  const expired = validDeadline ? left === 0 : false

  useEffect(() => {
    if (!active || !validDeadline || expired) return
    const id = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(id)
  }, [active, validDeadline, expired])

  return { left, expired }
}
