import { useEffect, useMemo, useState, type MouseEvent } from 'react'
import { ChevronDown, ListTree } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { TocItem } from '../api/blog-api'
import { useT } from '@/i18n'

/** Theo dõi heading đang đọc để đánh dấu trong mục lục. */
function useActiveHeading(ids: string[]) {
  const [active, setActive] = useState<string | null>(null)

  useEffect(() => {
    if (ids.length === 0 || typeof IntersectionObserver === 'undefined') return
    const elements = ids.map((id) => document.getElementById(id)).filter((el): el is HTMLElement => el !== null)
    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)
        if (visible[0]) setActive(visible[0].target.id)
      },
      { rootMargin: '-96px 0px -65% 0px', threshold: 0 },
    )
    elements.forEach((el) => observer.observe(el))
    return () => observer.disconnect()
  }, [ids])

  return active
}

function TocList({ items, active, onNavigate }: { items: TocItem[]; active: string | null; onNavigate?: () => void }) {
  const go = (id: string) => (event: MouseEvent) => {
    const target = document.getElementById(id)
    if (!target) return
    event.preventDefault()
    target.scrollIntoView({ behavior: 'smooth', block: 'start' })
    window.history.replaceState(null, '', `#${id}`)
    onNavigate?.()
  }

  return (
    <ol className="flex flex-col gap-0.5">
      {items.map((item) => (
        <li key={item.id}>
          <a
            href={`#${item.id}`}
            onClick={go(item.id)}
            aria-current={active === item.id ? 'location' : undefined}
            className={cn(
              'block rounded-md border-l-2 py-1.5 pr-2 text-[13px] leading-5 transition-colors',
              item.level === 3 ? 'pl-6 text-slate-500' : 'pl-3 font-medium text-slate-700',
              active === item.id ? 'border-jade-500 bg-jade-50/70 text-jade-700' : 'border-transparent hover:bg-slate-50 hover:text-slate-900',
            )}
          >
            {item.text}
          </a>
        </li>
      ))}
    </ol>
  )
}

/** Mục lục tự động: cột dính ở desktop, khối thu gọn ở điện thoại/tablet. */
export function TableOfContents({ items, variant }: { items: TocItem[]; variant: 'sidebar' | 'inline' }) {
  const c = useT().blog.toc
  const ids = useMemo(() => items.map((i) => i.id), [items])
  const active = useActiveHeading(ids)
  const [open, setOpen] = useState(false)

  if (items.length < 2) return null

  if (variant === 'sidebar') {
    return (
      <nav aria-label={c.label} className="max-h-[calc(100svh-8rem)] overflow-y-auto pr-1">
        <p className="mb-3 flex items-center gap-2 text-xs leading-4 font-semibold tracking-[0.06em] text-slate-900 uppercase">
          <ListTree aria-hidden="true" className="size-4 text-jade-600" />
          {c.label}
        </p>
        <TocList items={items} active={active} />
      </nav>
    )
  }

  return (
    <nav aria-label={c.label} className="rounded-2xl border border-slate-200 bg-slate-50/60">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
        className="flex w-full items-center justify-between gap-3 rounded-2xl px-4 py-3.5 text-left text-sm leading-5 font-semibold text-slate-900 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none"
      >
        <span className="flex items-center gap-2">
          <ListTree aria-hidden="true" className="size-4 text-jade-600" />
          {c.withCount(items.filter((i) => i.level === 2).length)}
        </span>
        <ChevronDown aria-hidden="true" className={cn('size-4 text-slate-500 transition-transform', open && 'rotate-180')} />
      </button>
      {open && (
        <div className="border-t border-slate-200 px-2 py-2">
          <TocList items={items} active={active} onNavigate={() => setOpen(false)} />
        </div>
      )}
    </nav>
  )
}
