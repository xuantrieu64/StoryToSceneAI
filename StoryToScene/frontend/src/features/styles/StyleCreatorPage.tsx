import { useEffect, useMemo, useState, type ChangeEvent, type FormEvent } from 'react'
import { ImagePlus, X } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { api, apiErrorMessage } from '@/lib/api'

export type StyleCreatorConfig = {
  styleName: string
  subtitle: string
  namePlaceholder: string
  descriptionPlaceholder: string
  promptField: 'style_prompt' | 'narration_prompt'
  promptLabel: string
  promptPlaceholder: string
  endpoint: '/visual-styles' | '/storytelling-styles'
  inputId: string
}

type StyleForm = {
  name: string
  description: string
  prompt: string
  sort_order: number
  is_active: boolean
}

const INITIAL_FORM: StyleForm = {
  name: '',
  description: '',
  prompt: '',
  sort_order: 0,
  is_active: true,
}

export function StyleCreatorPage({ config }: { config: StyleCreatorConfig }) {
  const navigate = useNavigate()
  const [form, setForm] = useState<StyleForm>(INITIAL_FORM)
  const [imageFile, setImageFile] = useState<File | null>(null)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [fileInputKey, setFileInputKey] = useState(0)

  const previewUrl = useMemo(() => (imageFile ? URL.createObjectURL(imageFile) : null), [imageFile])

  useEffect(() => {
    return () => {
      if (previewUrl) URL.revokeObjectURL(previewUrl)
    }
  }, [previewUrl])

  function handleChange<K extends keyof StyleForm>(field: K, value: StyleForm[K]) {
    setForm((prev) => ({ ...prev, [field]: value }))
  }

  function handleImageChange(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0]
    if (!file) return

    if (!file.type.startsWith('image/')) {
      toast.error('Vui lòng chọn file hình ảnh')
      event.target.value = ''
      return
    }

    if (file.size > 5 * 1024 * 1024) {
      toast.error('Dung lượng ảnh không được vượt quá 5MB')
      event.target.value = ''
      return
    }

    setImageFile(file)
  }

  function clearImage() {
    setImageFile(null)
    setFileInputKey((prev) => prev + 1)
  }

  function resetForm() {
    setForm(INITIAL_FORM)
    clearImage()
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    if (!form.name.trim()) {
      toast.error(`Vui lòng nhập tên ${config.styleName}`)
      return
    }
    if (!form.prompt.trim()) {
      toast.error(`Vui lòng nhập ${config.promptLabel}`)
      return
    }

    try {
      setIsSubmitting(true)
      const formData = new FormData()
      formData.append('name', form.name.trim())
      formData.append('description', form.description.trim())
      formData.append(config.promptField, form.prompt.trim())
      formData.append('sort_order', String(form.sort_order))
      formData.append('is_active', form.is_active ? '1' : '0')
      if (imageFile) formData.append('image', imageFile)

      await api.post(config.endpoint, formData)
      toast.success(`Thêm ${config.styleName} thành công`)
      resetForm()
    } catch (error) {
      toast.error(apiErrorMessage(error, `Không thể thêm ${config.styleName}`))
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="mx-auto max-w-2xl p-6">
      <h1 className="mb-2 text-2xl font-bold">Thêm {config.styleName}</h1>
      <p className="mb-6 text-sm text-gray-500">{config.subtitle}</p>

      <form className="space-y-4" onSubmit={handleSubmit}>
        <div>
          <label className="mb-1 block text-sm font-medium">Tên phong cách *</label>
          <input
            className="w-full rounded border p-2"
            maxLength={100}
            onChange={(e) => handleChange('name', e.target.value)}
            placeholder={config.namePlaceholder}
            required
            type="text"
            value={form.name}
          />
        </div>

        <div>
          <label className="mb-2 block text-sm font-medium">Hình ảnh minh họa</label>
          <div className="rounded border border-dashed p-4">
            {previewUrl ? (
              <div className="space-y-3">
                <div className="relative w-fit">
                  <img alt={`Preview ${config.styleName}`} className="h-48 max-w-full rounded object-cover" src={previewUrl} />
                  <button
                    aria-label="Xóa ảnh đã chọn"
                    className="absolute -right-2 -top-2 rounded-full bg-red-600 p-1 text-white"
                    onClick={clearImage}
                    type="button"
                  >
                    <X size={16} />
                  </button>
                </div>
                <p className="text-sm text-gray-500">{imageFile?.name}</p>
              </div>
            ) : (
              <label className="flex cursor-pointer flex-col items-center gap-2 py-6" htmlFor={config.inputId}>
                <ImagePlus className="text-gray-400" size={32} />
                <span className="text-sm font-medium">Chọn hình ảnh để tải lên</span>
                <span className="text-xs text-gray-500">PNG, JPG, WEBP (tối đa 5MB)</span>
              </label>
            )}
            <input
              accept="image/png,image/jpeg,image/webp"
              className="hidden"
              id={config.inputId}
              key={fileInputKey}
              onChange={handleImageChange}
              type="file"
            />
          </div>
        </div>

        <div>
          <label className="mb-1 block text-sm font-medium">Mô tả</label>
          <textarea
            className="w-full rounded border p-2"
            onChange={(e) => handleChange('description', e.target.value)}
            placeholder={config.descriptionPlaceholder}
            rows={3}
            value={form.description}
          />
        </div>

        <div>
          <label className="mb-1 block text-sm font-medium">{config.promptLabel} *</label>
          <textarea
            className="w-full rounded border p-2"
            onChange={(e) => handleChange('prompt', e.target.value)}
            placeholder={config.promptPlaceholder}
            required
            rows={6}
            value={form.prompt}
          />
        </div>

        <div>
          <label className="mb-1 block text-sm font-medium">Thứ tự hiển thị</label>
          <input
            className="w-full rounded border p-2"
            min={0}
            onChange={(e) => handleChange('sort_order', Number(e.target.value))}
            type="number"
            value={form.sort_order}
          />
        </div>

        <div className="flex items-center gap-2">
          <input
            checked={form.is_active}
            id={`${config.inputId}-active`}
            onChange={(e) => handleChange('is_active', e.target.checked)}
            type="checkbox"
          />
          <label className="text-sm" htmlFor={`${config.inputId}-active`}>
            Kích hoạt {config.styleName}
          </label>
        </div>

        <div className="flex gap-3 pt-2">
          <button
            className="rounded bg-blue-600 px-5 py-2 text-white disabled:opacity-50"
            disabled={isSubmitting}
            type="submit"
          >
            {isSubmitting ? 'Đang tải lên...' : `Thêm ${config.styleName}`}
          </button>
          <button className="rounded border px-5 py-2" onClick={() => navigate(-1)} type="button">
            Quay lại
          </button>
        </div>
      </form>
    </div>
  )
}
