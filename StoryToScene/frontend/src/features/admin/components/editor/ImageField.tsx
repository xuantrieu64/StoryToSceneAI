import { useId, useRef, useState } from 'react'
import { ImagePlus, LoaderCircle, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { apiErrorMessage } from '@/lib/api'
import { uploadImage } from '../../api/admin-api'
import { useT } from '@/i18n'

type ImageFieldProps = {
  label: string
  value: string
  onChange: (url: string) => void
  hint?: string
  error?: string
}

/** Chọn ảnh → upload lên máy chủ (tự nén WebP) → lưu URL. */
export function ImageField({ label, value, onChange, hint, error }: ImageFieldProps) {
  const m = useT().admin.image
  const inputId = useId()
  const fileRef = useRef<HTMLInputElement>(null)
  const [uploading, setUploading] = useState(false)

  const pick = async (file: File | undefined) => {
    if (!file) return
    setUploading(true)
    try {
      const image = await uploadImage(file)
      onChange(image.url)
      toast.success(m.uploaded(image.width, image.height, Math.round(image.size / 1024)))
    } catch (err) {
      toast.error(apiErrorMessage(err, m.uploadFailed))
    } finally {
      setUploading(false)
      if (fileRef.current) fileRef.current.value = ''
    }
  }

  return (
    <div>
      <span className="block text-sm leading-5 font-medium text-slate-700">{label}</span>
      {value ? (
        <div className="group relative mt-1.5 overflow-hidden rounded-xl ring-1 ring-admin-border">
          <img src={value} alt="" className="aspect-[16/9] w-full bg-slate-100 object-cover" />
          <div className="absolute inset-x-0 bottom-0 flex justify-end gap-1.5 bg-gradient-to-t from-black/60 to-transparent p-2">
            <button type="button" onClick={() => fileRef.current?.click()} disabled={uploading} className="inline-flex h-8 items-center gap-1.5 rounded-lg bg-white/95 px-2.5 text-xs font-semibold text-slate-800 hover:bg-admin-card">
              {uploading ? <LoaderCircle aria-hidden="true" className="size-3.5 animate-spin" /> : <ImagePlus aria-hidden="true" className="size-3.5" />} {m.change}
            </button>
            <button type="button" onClick={() => onChange('')} aria-label={m.remove(label)} className="grid size-8 place-items-center rounded-lg bg-white/95 text-admin-danger hover:bg-admin-card">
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
          className="mt-1.5 flex aspect-[16/9] w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-admin-border bg-admin-bg text-sm text-admin-muted transition-colors hover:border-admin-primary-border hover:bg-admin-primary-light/50 hover:text-admin-primary-strong"
        >
          {uploading ? <LoaderCircle aria-hidden="true" className="size-6 animate-spin" /> : <ImagePlus aria-hidden="true" className="size-6" />}
          {uploading ? m.uploading : m.choose}
        </button>
      )}
      <input ref={fileRef} id={inputId} type="file" accept="image/jpeg,image/png,image/webp,image/gif" className="sr-only" tabIndex={-1} onChange={(e) => pick(e.target.files?.[0])} />
      {hint && (
        <p id={`${inputId}-hint`} className="mt-1.5 text-xs leading-4 text-admin-muted">
          {hint}
        </p>
      )}
      {error && <p className="mt-1.5 text-xs leading-4 text-admin-danger">{error}</p>}
    </div>
  )
}
