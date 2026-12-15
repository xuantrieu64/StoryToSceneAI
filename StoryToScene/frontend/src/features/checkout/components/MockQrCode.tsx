import { useMemo, type ReactNode } from 'react'
import { cn } from '@/lib/utils'

const SIZE = 29
const FINDER = 7

/** Hàm băm chuỗi → số nguyên 32-bit (FNV-1a) để mẫu QR ổn định theo nội dung. */
function hash(seed: string) {
  let h = 0x811c9dc5
  for (let i = 0; i < seed.length; i++) {
    h ^= seed.charCodeAt(i)
    h = Math.imul(h, 0x01000193)
  }
  return h >>> 0
}

/** Bộ sinh số giả ngẫu nhiên mulberry32. */
function random(seed: number) {
  let a = seed
  return () => {
    a = (a + 0x6d2b79f5) | 0
    let t = Math.imul(a ^ (a >>> 15), 1 | a)
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

const inFinderZone = (x: number, y: number) => {
  const near = (v: number) => v < FINDER + 1
  const far = (v: number) => v >= SIZE - FINDER - 1
  return (near(x) && near(y)) || (far(x) && near(y)) || (near(x) && far(y))
}

/** Vùng trống ở giữa cho logo. */
const inLogoZone = (x: number, y: number) => {
  const mid = Math.floor(SIZE / 2)
  return Math.abs(x - mid) <= 3 && Math.abs(y - mid) <= 3
}

function finderPath(ox: number, oy: number) {
  // Khung 7×7, lõi 3×3 (dùng fill-rule evenodd để khoét lỗ)
  return `M${ox} ${oy}h7v7h-7z M${ox + 1} ${oy + 1}v5h5v-5z M${ox + 2} ${oy + 2}h3v3h-3z`
}

type MockQrCodeProps = {
  /** Nội dung dùng làm hạt giống cho hoa văn (không mã hóa thật). */
  seed: string
  label: string
  /** Logo đặt giữa mã. */
  logo?: ReactNode
  className?: string
}

/**
 * Mã QR MINH HỌA – hoa văn sinh từ `seed`, KHÔNG quét được.
 * Khi tích hợp Backend, thay bằng ảnh QR thật do cổng thanh toán trả về.
 */
export function MockQrCode({ seed, label, logo, className }: MockQrCodeProps) {
  const hasLogo = Boolean(logo)
  const modules = useMemo(() => {
    const next = random(hash(seed))
    let d = ''
    for (let y = 0; y < SIZE; y++) {
      for (let x = 0; x < SIZE; x++) {
        if (inFinderZone(x, y) || (hasLogo && inLogoZone(x, y))) continue
        if (next() > 0.52) d += `M${x} ${y}h1v1h-1z`
      }
    }
    return d
  }, [seed, hasLogo])

  return (
    <div className={cn('relative aspect-square w-full', className)}>
      <svg viewBox={`-1 -1 ${SIZE + 2} ${SIZE + 2}`} role="img" aria-label={label} className="size-full" shapeRendering="crispEdges">
        <rect x={-1} y={-1} width={SIZE + 2} height={SIZE + 2} fill="#fff" />
        <path d={modules} fill="#0f172a" />
        <path
          d={[finderPath(0, 0), finderPath(SIZE - FINDER, 0), finderPath(0, SIZE - FINDER)].join(' ')}
          fill="#0f172a"
          fillRule="evenodd"
        />
      </svg>
      {logo && (
        <span aria-hidden="true" className="absolute inset-0 grid place-items-center">
          <span className="grid size-[22%] place-items-center rounded-xl bg-white p-1 shadow-sm">{logo}</span>
        </span>
      )}
    </div>
  )
}
