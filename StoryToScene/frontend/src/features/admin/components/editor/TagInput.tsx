import { useId, useState, type KeyboardEvent } from 'react'
import { X } from 'lucide-react'
import { useT } from '@/i18n'

type TagInputProps = {
  value: string[]
  onChange: (tags: string[]) => void
  suggestions: string[]
  max?: number
}

/** Nhập thẻ: Enter hoặc dấu phẩy để thêm, Backspace để xóa thẻ cuối; gợi ý từ thẻ đã có. */
export function TagInput({ value, onChange, suggestions, max = 15 }: TagInputProps) {
  const g = useT().admin.tagInput
  const listId = useId()
  const [draft, setDraft] = useState('')

  const add = (raw: string) => {
    const name = raw.replace(/\s+/g, ' ').trim()
    if (!name || value.length >= max) return
    if (value.some((t) => t.toLocaleLowerCase('vi') === name.toLocaleLowerCase('vi'))) return
    onChange([...value, name])
    setDraft('')
  }

  const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter' || event.key === ',') {
      event.preventDefault()
      add(draft)
    } else if (event.key === 'Backspace' && !draft && value.length) {
      onChange(value.slice(0, -1))
    }
  }

  return (
    <div>
      <div className="flex min-h-10 flex-wrap items-center gap-1.5 rounded-xl border border-admin-border bg-admin-card px-2 py-1.5 focus-within:border-admin-primary focus-within:ring-2 focus-within:ring-admin-primary/15">
        {value.map((tag) => (
          <span key={tag} className="inline-flex items-center gap-1 rounded-full bg-admin-primary-light py-0.5 pr-1 pl-2.5 text-xs font-medium text-admin-primary-strong">
            {tag}
            <button type="button" onClick={() => onChange(value.filter((t) => t !== tag))} aria-label={g.remove(tag)} className="grid size-4 place-items-center rounded-full hover:bg-admin-primary-soft">
              <X aria-hidden="true" className="size-3" />
            </button>
          </span>
        ))}
        <input
          value={draft}
          onChange={(e) => (e.target.value.endsWith(',') ? add(e.target.value.slice(0, -1)) : setDraft(e.target.value))}
          onKeyDown={onKeyDown}
          onBlur={() => draft && add(draft)}
          list={listId}
          placeholder={value.length ? '' : g.placeholder}
          aria-label={g.label}
          className="h-7 min-w-24 flex-1 bg-transparent text-sm outline-none"
        />
      </div>
      <datalist id={listId}>
        {suggestions.filter((s) => !value.includes(s)).map((s) => (
          <option key={s} value={s} />
        ))}
      </datalist>
      <p className="mt-1.5 text-xs leading-4 text-admin-muted">{g.hint(max)}</p>
    </div>
  )
}
