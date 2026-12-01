import { useState } from 'react'
import { Check, Link2, Share2 } from 'lucide-react'
import { toast } from 'sonner'
import { cn } from '@/lib/utils'

/* Logo thương hiệu (lucide không có icon Facebook/X/LinkedIn ở bản hiện tại) */
function FacebookIcon() {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" className="size-4" fill="currentColor">
      <path d="M13.5 21v-7.5h2.6l.4-3h-3V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.2-.1-2.3-.1-2.3 0-3.8 1.4-3.8 3.9v2.3H8v3h2.5V21h3Z" />
    </svg>
  )
}

function XIcon() {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" className="size-3.5" fill="currentColor">
      <path d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.2-8.3L1.8 3h6.4l4.4 5.8L17.8 3Zm-1.1 16.2h1.7L7.4 4.7H5.5l11.2 14.5Z" />
    </svg>
  )
}

function LinkedInIcon() {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" className="size-4" fill="currentColor">
      <path d="M6.9 8.8H3.6V20h3.3V8.8ZM5.3 3.5a1.9 1.9 0 1 0 0 3.8 1.9 1.9 0 0 0 0-3.8ZM20.4 13.6c0-3-1.6-5-4.2-5-1.5 0-2.4.8-2.9 1.6V8.8h-3.2V20h3.3v-5.6c0-1.5.3-2.9 2.1-2.9s1.8 1.7 1.8 3V20h3.3l-.2-6.4Z" />
    </svg>
  )
}

const buttonClass =
  'inline-flex size-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-600 transition-colors hover:border-jade-200 hover:bg-jade-50 hover:text-jade-700 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none'

/** Chia sẻ bài viết: Facebook, X, LinkedIn, sao chép link, chia sẻ hệ thống (điện thoại). */
export function ShareButtons({ url, title, className }: { url: string; title: string; className?: string }) {
  const [copied, setCopied] = useState(false)
  const canNativeShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function'
  const encodedUrl = encodeURIComponent(url)
  const encodedTitle = encodeURIComponent(title)

  const targets = [
    { label: 'Chia sẻ lên Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}`, icon: <FacebookIcon /> },
    { label: 'Chia sẻ lên X', href: `https://twitter.com/intent/tweet?url=${encodedUrl}&text=${encodedTitle}`, icon: <XIcon /> },
    { label: 'Chia sẻ lên LinkedIn', href: `https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}`, icon: <LinkedInIcon /> },
  ]

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url)
      setCopied(true)
      toast.success('Đã sao chép liên kết bài viết.')
      window.setTimeout(() => setCopied(false), 2000)
    } catch {
      toast.error('Không sao chép được. Hãy sao chép từ thanh địa chỉ.')
    }
  }

  const nativeShare = async () => {
    try {
      await navigator.share({ title, url })
    } catch {
      /* Người dùng hủy chia sẻ */
    }
  }

  return (
    <div className={cn('flex flex-wrap items-center gap-2', className)}>
      <span className="mr-1 text-xs leading-4 font-semibold tracking-[0.06em] text-slate-500 uppercase">Chia sẻ</span>
      {canNativeShare && (
        <button type="button" onClick={nativeShare} aria-label="Chia sẻ bài viết" title="Chia sẻ" className={cn(buttonClass, 'sm:hidden')}>
          <Share2 aria-hidden="true" className="size-4" />
        </button>
      )}
      {targets.map((t) => (
        <a key={t.label} href={t.href} target="_blank" rel="noopener noreferrer" aria-label={t.label} title={t.label} className={buttonClass}>
          {t.icon}
        </a>
      ))}
      <button type="button" onClick={copy} aria-label="Sao chép liên kết" title="Sao chép liên kết" className={buttonClass}>
        {copied ? <Check aria-hidden="true" className="size-4 text-jade-600" /> : <Link2 aria-hidden="true" className="size-4" />}
      </button>
    </div>
  )
}
