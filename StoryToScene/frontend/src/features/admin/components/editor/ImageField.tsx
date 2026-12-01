import { useId, useRef, useState } from 'react'
import { ImagePlus, LoaderCircle, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { apiErrorMessage } from '@/lib/api'
import { uploadImage } from '../../api/admin-api'

type ImageFieldProps = {
  label: string
  value: string
  onChange: (url: string) => void
  hint?: string
  error?: string
}

/** Chọn ảnh → upload lên máy chủ (tự nén WebP) → lưu URL. */
export function ImageField({ label, value, onChange, hint, error }: ImageFieldProps) {
  const inputId = useId()
  const fileRef = useRef<HTMLInputElement>(null)
  const [uploading, setUploading] = useState(false)

  const pick = async (file: File | undefined) => {
    if (!file) return
    setUploading(true)
    try {
      const image = await uploadImage(file)
      onChange(image.url)
      toast.success(`Đã tải ảnh lên (${image.width}×${image.height}, ${Math.round(image.size / 1024)} KB).`)
    } catch (err) {
      toast.error(apiErrorMessage(err, 'Không tải được ảnh lên.'))
    } finally {
      setUploading(false)
      if (fileRef.current) fileRef.current.value = ''
    }
  }

  return (
    <div>
      <span className="block text-sm leading-5 font-medium text-slate-700">{label}</span>
      {value ? (
        <div className="group relative mt-1.5 overflow-hidden rounded-xl ring-1 ring-slate-200">
          <img src={value} alt="" className="aspect-[16/9] w-full bg-slate-100 object-cover" />
          <div className="absolute inset-x-0 bottom-0 flex justify-end gap-1.5 bg-gradient-to-t from-black/60 to-transparent p-2">
            <button type="button" onClick={() => fileRef.current?.click()} disabled={uploading} className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-white/95 px-2.5 text-xs font-semibold text-slate-800 hover:bg-white">
              {uploading ? <LoaderCircle aria-hidden="true" className="size-3.5 animate-spin" /> : <ImagePlus aria-hidden="true" className="size-3.5" />} Đổi ảnh
            </button>
            <button type="button" onClick={() => onChange('')} aria-label={`Gỡ ${label.toLowerCase()}`} className="grid size-8 place-items-center rounded-lg bg-white/95 text-rose-600 hover:bg-white">
              <Trash2 aria-hidden="true" className="size-3.5" />
            </button>
          </div>
        </div>
      ) : (
        <button
          type="button"
          onClick={() => fileRef.current?.click()}
          disabled={uploading}
          aria-describedby={hint ? `${inputId}-hint` : undefined}
          className="mt-1.5 flex aspect-[16/9] w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50 text-sm text-slate-500 transition-colors hover:border-jade-300 hover:bg-jade-50/50 hover:text-jade-700"
        >
          {uploading ? <LoaderCircle aria-hidden="true" className="size-6 animate-spin" /> : <ImagePlus aria-hidden="true" className="size-6" />}
          {uploading ? 'Đang tải lên…' : 'Chọn ảnh (JPG, PNG, WebP)'}
        </button>
      )}
      <input ref={fileRef} id={inputId} type="file" accept="image/jpeg,image/png,image/webp,image/gif" className="sr-only" tabIndex={-1} onChange={(e) => pick(e.target.files?.[0])} />
      {hint && (
        <p id={`${inputId}-hint`} className="mt-1.5 text-xs leading-4 text-slate-500">
          {hint}
        </p>
      )}
      {error && <p className="mt-1.5 text-xs leading-4 text-rose-600">{error}</p>}
    </div>
  )
}
