import { cn } from '@/lib/utils'
import { useT } from '@/i18n'

type CharacterSampleImageProps = {
  /** URL ảnh đã duyệt từ database (`project_asset_images.image_url`). null = chưa có ảnh → chữ cái đầu tên. */
  imageUrl?: string | null
  /** Tương thích với caller truyền object có `image` và `tier`. */
  sample?: { image?: string | null; tier?: string | null } | null
  tier?: string | null
  name: string
  className?: string
  /** Hiện nhãn "Ảnh mẫu · Thường/Cao cấp" ở góc (khung lớn). */
  showLabel?: boolean
}

/**
 * Ảnh mẫu nhân vật lấy từ `project_asset_images.image_url` (database).
 * Chưa có ảnh duyệt → vòng chữ cái đầu tên.
 */
export function CharacterSampleImage({
  imageUrl,
  sample,
  tier,
  name,
  className,
  showLabel = false,
}: CharacterSampleImageProps) {
  const t = useT()
  const src = imageUrl ?? sample?.image ?? null
  const resolvedTier = tier ?? sample?.tier ?? null

  if (!src) {
    return (
      <span aria-hidden="true" className={cn('grid select-none place-items-center bg-[#eef2ee] font-bold text-[#4b5563]', className)}>
        {name.trim().charAt(0).toLocaleUpperCase('vi') || '?'}
      </span>
    )
  }

  if (!showLabel) {
    return <img alt={t.storyboard.frame.sampleAlt(name)} className={cn('object-cover', className)} src={src} />
  }

  return (
    <span className={cn('relative block overflow-hidden', className)}>
      <img alt={t.storyboard.frame.sampleAlt(name)} className="block size-full object-cover" src={src} />
      {resolvedTier && (
        <span className="absolute bottom-1.5 left-1.5 rounded bg-black/55 px-1.5 py-0.5 text-2xs font-medium text-white backdrop-blur-xs">
          {t.storyboard.frame.sampleLabel(resolvedTier === 'premium' ? t.storyboard.premium : t.storyboard.standard)}
        </span>
      )}
    </span>
  )
}
