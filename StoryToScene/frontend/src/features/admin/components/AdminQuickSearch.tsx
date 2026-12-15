import { useEffect, useMemo, useState, type KeyboardEvent } from 'react'
import { Dialog } from '@base-ui/react/dialog'
import { CornerDownLeft, Search } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { adminLeaves, normalizeSearch } from '../lib/admin-nav'
import { Badge } from './ui'

/**
 * Tìm nhanh module quản trị (Ctrl/⌘ K hoặc "/"). Nguồn dữ liệu là cấu hình menu
 * nên module mới tự xuất hiện trong kết quả.
 */
export function AdminQuickSearch() {
  const a = useT().admin
  const s = a.shell.search
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [activeIndex, setActiveIndex] = useState(0)

  const entries = useMemo(
    () =>
      adminLeaves().map(({ item, parent, group }) => {
        const label = a.menu.items[item.id].label
        const context = [a.menu.groups[group.id], parent && a.menu.items[parent.id].label].filter(Boolean).join(' › ')
        return {
          item,
          label,
          context,
          title: normalizeSearch(label),
          // Thêm đường dẫn để tìm được bằng từ khóa kỹ thuật/tiếng Anh ở mọi ngôn ngữ (vd. "plans").
          haystack: normalizeSearch(`${label} ${a.menu.items[item.id].description} ${context} ${item.path.replace(/[/-]/g, " ")}`),
        }
      }),
    [a],
  )

  const results = useMemo(() => {
    const needle = normalizeSearch(query)
    if (!needle) return entries
    const words = needle.split(/\s+/)
    // Ưu tiên khớp tên module (đầu tên > trong tên) rồi mới tới mô tả/nhóm.
    const score = (entry: (typeof entries)[number]) =>
      entry.title.startsWith(needle) ? 0 : entry.title.includes(needle) ? 1 : words.every((word) => entry.title.includes(word)) ? 2 : 3
    return entries
      .filter((entry) => words.every((word) => entry.haystack.includes(word)))
      .map((entry, index) => ({ entry, index, rank: score(entry) }))
      .sort((x, y) => x.rank - y.rank || x.index - y.index)
      .map(({ entry }) => entry)
  }, [entries, query])

  useEffect(() => {
    const onKey = (event: globalThis.KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      const typing = target?.closest('input, textarea, select, [contenteditable="true"]')
      if ((event.key === 'k' || event.key === 'K') && (event.ctrlKey || event.metaKey)) {
        event.preventDefault()
        setOpen((value) => !value)
      } else if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) {
        event.preventDefault()
        setOpen(true)
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const changeOpen = (next: boolean) => {
    setOpen(next)
    if (!next) {
      setQuery('')
      setActiveIndex(0)
    }
  }

  const go = (path: string) => {
    changeOpen(false)
    navigate(path)
  }

  const onInputKey = (event: KeyboardEvent<HTMLInputElement>) => {
    if (!results.length) return
    if (event.key === 'ArrowDown') {
      event.preventDefault()
      setActiveIndex((index) => (index + 1) % results.length)
    } else if (event.key === 'ArrowUp') {
      event.preventDefault()
      setActiveIndex((index) => (index - 1 + results.length) % results.length)
    } else if (event.key === 'Enter') {
      event.preventDefault()
      go(results[Math.min(activeIndex, results.length - 1)].item.path)
    }
  }

  const current = Math.min(activeIndex, Math.max(0, results.length - 1))

  return (
    <Dialog.Root open={open} onOpenChange={changeOpen}>
      <Dialog.Trigger
        aria-label={s.label}
        aria-keyshortcuts="Control+K"
        className="flex h-9 items-center gap-2 rounded-lg border border-admin-border bg-admin-card text-sm text-slate-400 transition-colors hover:border-slate-300 hover:text-slate-600 focus-visible:ring-2 focus-visible:ring-admin-primary/30 focus-visible:outline-none max-md:w-9 max-md:justify-center md:w-56 md:px-3 xl:w-72"
      >
        <Search aria-hidden="true" className="size-4 shrink-0" />
        <span className="flex-1 text-left max-md:hidden">{s.trigger}</span>
        <kbd className="rounded border border-admin-border bg-admin-bg px-1.5 py-px font-sans text-2xs font-semibold text-admin-muted max-md:hidden">{s.shortcut}</kbd>
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Backdrop className="fixed inset-0 z-[60] bg-slate-950/40 backdrop-blur-[1px]" />
        <Dialog.Popup className="fixed top-[12vh] left-1/2 z-[60] flex max-h-[70vh] w-[min(calc(100vw-24px),560px)] -translate-x-1/2 flex-col overflow-hidden rounded-xl border border-admin-border bg-admin-card font-sans shadow-2xl outline-none">
          <Dialog.Title className="sr-only">{s.label}</Dialog.Title>
          <div className="flex items-center gap-2.5 border-b border-slate-100 px-4">
            <Search aria-hidden="true" className="size-4 shrink-0 text-slate-400" />
            <input
              autoFocus
              value={query}
              onChange={(event) => {
                setQuery(event.target.value)
                setActiveIndex(0)
              }}
              onKeyDown={onInputKey}
              placeholder={s.placeholder}
              aria-label={s.label}
              role="combobox"
              aria-expanded="true"
              aria-controls="admin-quick-search-results"
              aria-activedescendant={results.length ? `admin-qs-${results[current].item.id}` : undefined}
              className="h-12 min-w-0 flex-1 bg-transparent text-[15px] text-admin-fg outline-none placeholder:text-slate-400"
            />
          </div>
          <ul id="admin-quick-search-results" role="listbox" aria-label={s.results} className="min-h-0 flex-1 overflow-y-auto p-1.5">
            {results.length === 0 ? (
              <li className="px-3 py-8 text-center text-sm text-admin-muted">{s.empty(query.trim())}</li>
            ) : (
              results.map((entry, index) => {
                const Icon = entry.item.icon
                const active = index === current
                return (
                  <li
                    key={entry.item.id}
                    id={`admin-qs-${entry.item.id}`}
                    role="option"
                    aria-selected={active}
                    onMouseMove={() => setActiveIndex(index)}
                    onClick={() => go(entry.item.path)}
                    className={cn('flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5', active ? 'bg-admin-primary-light' : 'hover:bg-admin-bg')}
                  >
                    <span className={cn('grid size-8 shrink-0 place-items-center rounded-lg', active ? 'bg-admin-primary text-admin-primary-foreground' : 'bg-slate-100 text-admin-muted')}>
                      <Icon aria-hidden="true" className="size-4" />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-sm font-medium text-admin-fg">{entry.label}</span>
                      <span className="block truncate text-xs text-admin-muted">{entry.context}</span>
                    </span>
                    {entry.item.status !== 'live' && (
                      <Badge tone={entry.item.status === 'preview' ? 'warning' : 'neutral'}>{a.shell.status[entry.item.status]}</Badge>
                    )}
                    {active && <CornerDownLeft aria-hidden="true" className="size-4 shrink-0 text-admin-primary-strong" />}
                  </li>
                )
              })
            )}
          </ul>
          <p className="border-t border-slate-100 bg-admin-bg px-4 py-2 text-2xs text-admin-muted max-sm:hidden">{s.hint}</p>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  )
}
