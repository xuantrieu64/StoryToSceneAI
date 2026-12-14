import type { InputHTMLAttributes } from 'react'
import { Search, X } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

type SearchInputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'value' | 'onChange'> & {
  value: string
  onValueChange: (value: string) => void
}

/** Ô tìm kiếm có biểu tượng kính lúp và nút xóa nhanh. */
export function SearchInput({ value, onValueChange, className, ...props }: SearchInputProps) {
  const u = useT().admin.ui
  return (
    <div className={cn('relative', className)}>
      <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
      <input
        type="search"
        value={value}
        onChange={(event) => onValueChange(event.target.value)}
        className="h-9 w-full min-w-0 rounded-lg border border-admin-border bg-admin-card pr-8 pl-9 text-sm text-admin-fg outline-none placeholder:text-slate-400 focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 [&::-webkit-search-cancel-button]:hidden"
        {...props}
      />
      {value && (
        <button
          type="button"
          aria-label={u.clearSearch}
          onClick={() => onValueChange('')}
          className="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"
        >
          <X aria-hidden="true" className="size-3.5" />
        </button>
      )}
    </div>
  )
}
