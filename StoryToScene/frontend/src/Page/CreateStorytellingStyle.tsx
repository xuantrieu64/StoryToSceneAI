
import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { ImagePlus, X } from 'lucide-react'
import { api } from '@/lib/api'

interface StorytellingStyleForm {
    name: string
    description: string
    narration_prompt: string
    sort_order: number
    is_active: boolean
}

const initialForm: StorytellingStyleForm = {
    name: '',
    description: '',
    narration_prompt: '',
    sort_order: 0,
    is_active: true,
}

export default function CreateStorytellingStylePage() {
    const navigate = useNavigate()

    const [form, setForm] = useState(initialForm)
    const [imageFile, setImageFile] = useState<File | null>(null)
    const [previewUrl, setPreviewUrl] = useState<string | null>(null)
    const [isSubmitting, setIsSubmitting] = useState(false)
    const [fileInputKey, setFileInputKey] = useState(0)

    // Tạo URL xem trước ảnh và giải phóng URL khi thay ảnh hoặc unmount.
    useEffect(() => {
        if (!imageFile) {
            setPreviewUrl(null)
            return
        }

        const objectUrl = URL.createObjectURL(imageFile)
        setPreviewUrl(objectUrl)

        return () => URL.revokeObjectURL(objectUrl)
    }, [imageFile])

    const handleChange = (
        field: keyof StorytellingStyleForm,
        value: string | number | boolean,
    ) => {
        setForm((prev) => ({
            ...prev,
            [field]: value,
        }))
    }

    const handleImageChange = (event: React.ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0]

        if (!file) return

        // Chỉ chấp nhận ảnh.
        if (!file.type.startsWith('image/')) {
            toast.error('Vui lòng chọn file hình ảnh')
            event.target.value = ''
            return
        }

        // Giới hạn 5MB.
        if (file.size > 5 * 1024 * 1024) {
            toast.error('Dung lượng ảnh không được vượt quá 5MB')
            event.target.value = ''
            return
        }

        setImageFile(file)
    }

    const removeImage = () => {
        setImageFile(null)
        setFileInputKey((prev) => prev + 1)
    }

    const resetForm = () => {
        setForm(initialForm)
        setImageFile(null)
        setFileInputKey((prev) => prev + 1)
    }

    const handleSubmit = async (
        event: React.FormEvent<HTMLFormElement>,
    ) => {
        event.preventDefault()

        if (!form.name.trim()) {
            toast.error('Vui lòng nhập tên Storytelling Style')
            return
        }

        if (!form.narration_prompt.trim()) {
            toast.error('Vui lòng nhập Narration Prompt')
            return
        }

        try {
            setIsSubmitting(true)

            // FormData dùng để gửi cả text và file ảnh.
            const formData = new FormData()

            formData.append('name', form.name.trim())
            formData.append('description', form.description.trim())
            formData.append('narration_prompt', form.narration_prompt.trim())
            formData.append('sort_order', String(form.sort_order))
            formData.append('is_active', form.is_active ? '1' : '0')

            if (imageFile) {
                formData.append('image', imageFile)
            }

            await api.post('/storytelling-styles', formData)

            toast.success('Thêm Storytelling Style thành công')

            resetForm()

            // Nếu có trang danh sách:
            // navigate('/storytelling-styles')
        } catch (error: unknown) {
            const message =
                (error as { response?: { data?: { message?: string } } })
                    .response?.data?.message

            toast.error(message || 'Không thể thêm Visual Style')
        } finally {
            setIsSubmitting(false)
        }
    }

    return (
        <div className="mx-auto max-w-2xl p-6">
            <h1 className="mb-2 text-2xl font-bold">
                Thêm Storytelling Style
            </h1>

            <p className="mb-6 text-sm text-gray-500">
                Thêm phong cách kể chuyện cho StoryToSceneAI.
            </p>

            <form onSubmit={handleSubmit} className="space-y-4">
                {/* Name */}
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Tên phong cách *
                    </label>

                    <input
                        type="text"
                        value={form.name}
                        onChange={(e) => handleChange('name', e.target.value)}
                        placeholder="Ví dụ: 2D Anime"
                        maxLength={100}
                        required
                        className="w-full rounded border p-2"
                    />
                </div>

                {/* Image Upload */}
                <div>
                    <label className="mb-2 block text-sm font-medium">
                        Hình ảnh minh họa
                    </label>

                    <div className="rounded border border-dashed p-4">
                        {previewUrl ? (
                            <div className="space-y-3">
                                <div className="relative w-fit">
                                    <img
                                        src={previewUrl}
                                        alt="Preview Storytelling Style"
                                        className="h-48 max-w-full rounded object-cover"
                                    />

                                    <button
                                        type="button"
                                        onClick={removeImage}
                                        className="absolute -right-2 -top-2 rounded-full bg-red-600 p-1 text-white"
                                        aria-label="Xóa ảnh đã chọn"
                                    >
                                        <X size={16} />
                                    </button>
                                </div>

                                <p className="text-sm text-gray-500">
                                    {imageFile?.name}
                                </p>
                            </div>
                        ) : (
                            <label
                                htmlFor="storytelling-style-image"
                                className="flex cursor-pointer flex-col items-center gap-2 py-6"
                            >
                                <ImagePlus size={32} className="text-gray-400" />

                                <span className="text-sm font-medium">
                                    Chọn hình ảnh để tải lên
                                </span>

                                <span className="text-xs text-gray-500">
                                    PNG, JPG, WEBP (tối đa 5MB)
                                </span>
                            </label>
                        )}

                        <input
                            key={fileInputKey}
                            id="storytelling-style-image"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            onChange={handleImageChange}
                            className="hidden"
                        />
                    </div>
                </div>

                {/* Description */}
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Mô tả
                    </label>

                    <textarea
                        value={form.description}
                        onChange={(e) =>
                            handleChange('description', e.target.value)
                        }
                        rows={3}
                        placeholder="Mô tả phong cách hình ảnh..."
                        className="w-full rounded border p-2"
                    />
                </div>

                {/* Style Prompt */}
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Style Prompt *
                    </label>

                    <textarea
                        value={form.narration_prompt}
                        onChange={(e) =>
                            handleChange('narration_prompt', e.target.value)
                        }
                        rows={6}
                        required
                        placeholder="Detailed narration prompt..."
                        className="w-full rounded border p-2"
                    />
                </div>

                {/* Sort Order */}
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Thứ tự hiển thị
                    </label>

                    <input
                        type="number"
                        min={0}
                        value={form.sort_order}
                        onChange={(e) =>
                            handleChange('sort_order', Number(e.target.value))
                        }
                        className="w-full rounded border p-2"
                    />
                </div>

                {/* Active */}
                <div className="flex items-center gap-2">
                    <input
                        id="is_active"
                        type="checkbox"
                        checked={form.is_active}
                        onChange={(e) =>
                            handleChange('is_active', e.target.checked)
                        }
                    />

                    <label htmlFor="is_active" className="text-sm">
                        Kích hoạt Storytelling Style
                    </label>
                </div>

                {/* Actions */}
                <div className="flex gap-3 pt-2">
                    <button
                        type="submit"
                        disabled={isSubmitting}
                        className="rounded bg-blue-600 px-5 py-2 text-white disabled:opacity-50"
                    >
                        {isSubmitting ? 'Đang tải lên...' : 'Thêm Storytelling Style'}
                    </button>

                    <button
                        type="button"
                        onClick={() => navigate(-1)}
                        className="rounded border px-5 py-2"
                    >
                        Quay lại
                    </button>
                </div>
            </form>
        </div>
    )
}
