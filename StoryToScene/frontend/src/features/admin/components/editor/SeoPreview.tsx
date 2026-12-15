import { useState } from 'react'
import { CircleAlert, CircleCheck, CircleX } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { SeoCheck } from '../../lib/seo-analysis'
import { useT } from '@/i18n'

const truncate = (text: string, max: number) => (text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text)

type SeoPreviewProps = {
  title: string
  description: string
  url: string
  image: string
  siteName?: string
}

/** Xem trước kết quả tìm kiếm Google và thẻ chia sẻ Facebook. */
export function SeoPreview({ title, description, url, image, siteName = 'StoryToScene' }: SeoPreviewProps) {
  const s = useT().admin.seoPreview
  const [tab, setTab] = useState<'google' | 'facebook'>('google')
  const host = (() => {
    try {
      return new URL(url).host
    } catch {
      return window.location.host
    }
  })()
  const path = (() => {
    try {
      return new URL(url).pathname.split('/').filter(Boolean)
    } catch {
      return []
    }
  })()

  return (
    <div>
      <div role="tablist" aria-label={s.modes} className="flex gap-1 rounded-lg bg-slate-100 p-1">
        {(['google', 'facebook'] as const).map((t) => (
          <button
            key={t}
            type="button"
            role="tab"
            aria-selected={tab === t}
            onClick={() => setTab(t)}
            className={cn('h-8 flex-1 rounded-md text-xs font-semibold transition-colors', tab === t ? 'bg-admin-card text-admin-fg shadow-sm' : 'text-admin-muted hover:text-slate-800')}
          >
            {t === 'google' ? 'Google Search' : 'Facebook'}
          </button>
        ))}
      </div>

      {tab === 'google' ? (
        <div className="mt-3 rounded-xl border border-admin-border bg-admin-card p-4 font-[Arial,sans-serif]">
          <div className="flex items-center gap-2.5">
            <span className="grid size-7 place-items-center rounded-full bg-slate-100">
              <img src="/favicon.png" alt="" className="size-4" />
            </span>
            <span className="min-w-0 leading-tight">
              <span className="block text-[13px] text-[#202124]">{siteName}</span>
              <span className="block truncate text-xs text-[#4d5156]">{[host, ...path].join(' › ')}</span>
            </span>
          </div>
          <p className="mt-2 line-clamp-2 text-[19px] leading-6 text-[#1a0dab]">{truncate(title || s.untitled, 70)}</p>
          <p className="mt-1 line-clamp-2 text-[13px] leading-5 text-[#4d5156]">{truncate(description || s.descriptionPlaceholder, 165)}</p>
        </div>
      ) : (
        <div className="mt-3 overflow-hidden rounded-xl border border-admin-border bg-admin-card">
          {image ? <img src={image} alt="" className="aspect-[1.91/1] w-full object-cover" /> : <div className="grid aspect-[1.91/1] place-items-center bg-slate-100 text-xs text-slate-400">{s.noImage}</div>}
          <div className="border-t border-admin-border bg-[#f0f2f5] px-3 py-2.5">
            <p className="truncate text-xs text-[#65676b] uppercase">{host}</p>
            <p className="mt-0.5 line-clamp-2 text-[15px] leading-5 font-semibold text-[#050505]">{title || s.untitled}</p>
            <p className="mt-0.5 line-clamp-1 text-[13px] text-[#65676b]">{description}</p>
          </div>
        </div>
      )}
    </div>
  )
}

/** Bảng kiểm tra SEO On-page kèm điểm tổng. */
export function SeoChecklist({ checks, score }: { checks: SeoCheck[]; score: number }) {
  const s = useT().admin.seoPreview
  const tone = score >= 80 ? 'text-admin-primary-strong bg-admin-primary-light ring-admin-primary-soft' : score >= 55 ? 'text-amber-700 bg-amber-50 ring-amber-100' : 'text-red-700 bg-red-50 ring-red-100'
  const order = { bad: 0, warn: 1, good: 2 }
  const sorted = [...checks].sort((a, b) => order[a.status] - order[b.status])

  return (
    <div>
      <div className="flex items-center justify-between">
        <span className="text-sm text-slate-600">{s.score}</span>
        <span className={cn('rounded-full px-2.5 py-0.5 text-sm font-bold tabular-nums ring-1', tone)}>{score}/100</span>
      </div>
      <ul className="mt-3 flex flex-col gap-2">
        {sorted.map((check) => (
          <li key={check.id} className="flex gap-2 text-[13px] leading-5 text-slate-600">
            {check.status === 'good' ? (
              <CircleCheck aria-label={s.good} className="mt-0.5 size-4 shrink-0 text-admin-primary-strong" />
            ) : check.status === 'warn' ? (
              <CircleAlert aria-label={s.warn} className="mt-0.5 size-4 shrink-0 text-amber-500" />
            ) : (
              <CircleX aria-label={s.bad} className="mt-0.5 size-4 shrink-0 text-red-500" />
            )}
            <span>{check.message}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}
