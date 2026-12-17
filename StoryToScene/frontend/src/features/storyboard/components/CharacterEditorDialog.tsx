import { useState } from 'react'
import { CHARACTER_DESCRIPTION_LIMIT, CHARACTER_NAME_LIMIT } from '@/features/characters/lib/character-storage'
import { ScriptDialogShell, scriptInputClass, scriptLabelClass } from '@/features/script/components/ScriptDialogShell'
import { cn } from '@/lib/utils'
import { useT } from '@/i18n'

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
  const t = useT()
  const [name, setName] = useState(initial.name)
  const [description, setDescription] = useState(initial.description)
  const [saving, setSaving] = useState(false)
  const [submitted, setSubmitted] = useState(false)

  const nameError = validateName(name)
  const descriptionError = description.trim() ? null : t.storyboard.characterEditor.descriptionError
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
      description={mode === 'create' ? t.storyboard.characterEditor.createDescription : t.storyboard.characterEditor.editDescription}
      onClose={onClose}
      onSubmit={() => void submit()}
      open={open}
      submitDisabled={saving}
      submitLabel={saving ? t.common.saving : t.storyboard.save}
      title={mode === 'create' ? t.storyboard.characterEditor.addTitle : t.storyboard.characterEditor.editTitle}
    >
      <div className="space-y-4">
        <label className="flex flex-col gap-1.5">
          <span className={scriptLabelClass}>{t.storyboard.characterEditor.name}</span>
          <input
            aria-invalid={showNameError || undefined}
            autoFocus
            className={cn(scriptInputClass, showNameError && 'border-[#dc2626] focus:border-[#dc2626]')}
            maxLength={CHARACTER_NAME_LIMIT}
            onChange={(event) => setName(event.target.value)}
            placeholder={t.storyboard.characterEditor.namePlaceholder}
            value={name}
          />
          {showNameError && (
            <span className="text-xs text-[#dc2626]" role="alert">
              {nameError}
            </span>
          )}
        </label>

        <label className="flex flex-col gap-1.5">
          <span className={scriptLabelClass}>{t.storyboard.characterEditor.appearance}</span>
          <textarea
            aria-invalid={(submitted && descriptionError !== null) || undefined}
            className={cn(scriptInputClass, 'h-auto min-h-[120px] resize-y py-2.5 leading-6', submitted && descriptionError && 'border-[#dc2626] focus:border-[#dc2626]')}
            maxLength={CHARACTER_DESCRIPTION_LIMIT}
            onChange={(event) => setDescription(event.target.value)}
            placeholder={t.storyboard.characterEditor.appearancePlaceholder}
            value={description}
          />
          <span className="flex items-start justify-between gap-4 text-xs">
            <span className={submitted && descriptionError ? 'text-[#dc2626]' : 'text-[#9ca3af]'}>
              {submitted && descriptionError ? descriptionError : t.storyboard.characterEditor.appearanceHint}
            </span>
            <span className="shrink-0 tabular-nums text-[#9ca3af]">
              {t.characters.form.chars(description.length, CHARACTER_DESCRIPTION_LIMIT)}
            </span>
          </span>
        </label>
      </div>
    </ScriptDialogShell>
  )
}
