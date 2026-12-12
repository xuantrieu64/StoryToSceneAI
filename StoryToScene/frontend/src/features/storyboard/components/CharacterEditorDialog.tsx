import { useState } from 'react'
import { CHARACTER_DESCRIPTION_LIMIT, CHARACTER_NAME_LIMIT } from '@/features/characters/lib/character-storage'
import { ScriptDialogShell, scriptInputClass, scriptLabelClass } from '@/features/script/components/ScriptDialogShell'
import { cn } from '@/lib/utils'

export type CharacterEditorValues = { name: string; description: string }

type CharacterEditorDialogProps = {
  open: boolean
  mode: 'create' | 'edit'
  initial: { name: string; description: string }
  /** Lỗi tên (trống / trùng) hoặc null. */
  validateName: (name: string) => string | null
  onClose: () => void
  /** false = không lưu được (giữ hộp thoại). */
  onSubmit: (values: CharacterEditorValues) => Promise<boolean> | boolean
}

/** Thêm / sửa nhân vật ngay ở Khung hình: tên · mô tả ngoại hình (≤ 500 ký tự). */
export function CharacterEditorDialog({ open, mode, initial, validateName, onClose, onSubmit }: CharacterEditorDialogProps) {
  const [name, setName] = useState(initial.name)
  const [description, setDescription] = useState(initial.description)
  const [saving, setSaving] = useState(false)
  const [submitted, setSubmitted] = useState(false)

  const nameError = validateName(name)
  const descriptionError = description.trim() ? null : 'Mô tả ngoại hình giúp ảnh mẫu và khung hình đúng nhân vật – hãy nhập vài nét chính.'
  // Trùng tên báo ngay khi gõ; bỏ trống chỉ báo sau khi bấm Lưu
  const showNameError = nameError !== null && (submitted || Boolean(name.trim()))

  async function submit() {
    setSubmitted(true)
    if (nameError || descriptionError || saving) return
    setSaving(true)
    try {
      await onSubmit({ name: name.trim().replace(/\s+/g, ' '), description: description.trim() })
    } finally {
      setSaving(false)
    }
  }

  return (
    <ScriptDialogShell
      description={mode === 'create' ? 'Nhân vật dùng chung cho mọi tập của dự án.' : 'Đổi tên sẽ cập nhật cả các cú máy đang dùng nhân vật này.'}
      onClose={onClose}
      onSubmit={() => void submit()}
      open={open}
      submitDisabled={saving}
      submitLabel={saving ? 'Đang lưu…' : 'Lưu'}
      title={mode === 'create' ? 'Thêm nhân vật' : 'Sửa thông tin nhân vật'}
    >
      <div className="space-y-4">
        <label className="flex flex-col gap-1.5">
          <span className={scriptLabelClass}>Tên nhân vật (đúng như trong cột Thoại)</span>
          <input
            aria-invalid={showNameError || undefined}
            autoFocus
            className={cn(scriptInputClass, showNameError && 'border-[#dc2626] focus:border-[#dc2626]')}
            maxLength={CHARACTER_NAME_LIMIT}
            onChange={(event) => setName(event.target.value)}
            placeholder="Ví dụ: Mai"
            value={name}
          />
          {showNameError && (
            <span className="text-xs text-[#dc2626]" role="alert">
              {nameError}
            </span>
          )}
        </label>

        <label className="flex flex-col gap-1.5">
          <span className={scriptLabelClass}>Mô tả ngoại hình</span>
          <textarea
            aria-invalid={(submitted && descriptionError !== null) || undefined}
            className={cn(scriptInputClass, 'h-auto min-h-[120px] resize-y py-2.5 leading-6', submitted && descriptionError && 'border-[#dc2626] focus:border-[#dc2626]')}
            maxLength={CHARACTER_DESCRIPTION_LIMIT}
            onChange={(event) => setDescription(event.target.value)}
            placeholder="Ví dụ: Cô gái 19 tuổi, dáng nhỏ nhắn, gương mặt tròn hiền, mắt to, tóc nâu dài buộc đuôi ngựa, hay mặc áo len màu kem và váy xếp ly."
            value={description}
          />
          <span className="flex items-start justify-between gap-4 text-xs">
            <span className={submitted && descriptionError ? 'text-[#dc2626]' : 'text-[#9ca3af]'}>
              {submitted && descriptionError ? descriptionError : 'Tuổi, dáng người, khuôn mặt, tóc, trang phục… càng cụ thể ảnh càng đúng.'}
            </span>
            <span className="shrink-0 tabular-nums text-[#9ca3af]">
              {description.length}/{CHARACTER_DESCRIPTION_LIMIT} ký tự
            </span>
          </span>
        </label>
      </div>
    </ScriptDialogShell>
  )
}
