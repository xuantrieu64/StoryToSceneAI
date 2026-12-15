import { useEffect, useRef, useState, type ReactNode } from 'react'
import { Check, Copy } from 'lucide-react'
import { toast } from 'sonner'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'

/** Ghi vào clipboard: ưu tiên Clipboard API, dự phòng execCommand cho ngữ cảnh không bảo mật (http). */
async function writeClipboard(text: string) {
  if (navigator.clipboard?.writeText && window.isSecureContext) {
    await navigator.clipboard.writeText(text)
    return
  }
  const textarea = document.createElement('textarea')
  textarea.value = text
  textarea.setAttribute('readonly', '')
  textarea.style.position = 'fixed'
  textarea.style.opacity = '0'
  document.body.appendChild(textarea)
  textarea.select()
  const ok = document.execCommand('copy')
  textarea.remove()
  if (!ok) throw new Error('copy failed')
}

type CopyButtonProps = {
  value: string
  /** Tên dữ liệu được sao chép (dùng cho aria-label và thông báo). */
  label: string
  /** `icon` = nút vuông nhỏ trong hàng thông tin; `block` = nút toàn chiều rộng có chữ. */
  variant?: 'icon' | 'block'
  children?: ReactNode
  className?: string
}

export function CopyButton({ value, label, variant = 'icon', children, className }: CopyButtonProps) {
  const t = useT().checkout.copy
  const [copied, setCopied] = useState(false)
  const timer = useRef<number | undefined>(undefined)

  useEffect(() => () => window.clearTimeout(timer.current), [])

  const handleCopy = async () => {
    try {
      await writeClipboard(value)
      setCopied(true)
      toast.success(t.copiedToast(label))
      window.clearTimeout(timer.current)
      timer.current = window.setTimeout(() => setCopied(false), 2000)
    } catch {
      toast.error(t.failed)
    }
  }

  const Icon = copied ? Check : Copy

  if (variant === 'block') {
    return (
      <button
        type="button"
        onClick={handleCopy}
        className={cn(
          'inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border px-4 text-sm font-semibold transition-colors outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40',
          copied
            ? 'border-jade-200 bg-jade-50 text-jade-700'
            : 'border-slate-200 bg-white text-slate-700 hover:border-jade-200 hover:bg-jade-50 hover:text-jade-700',
          className,
        )}
      >
        <Icon aria-hidden="true" className="size-4" />
        {copied ? t.copied : children}
      </button>
    )
  }

  return (
    <button
      type="button"
      onClick={handleCopy}
      aria-label={t.copyLabel(label)}
      title={copied ? t.copied : t.copy}
      className={cn(
        'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-semibold transition-colors outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40',
        copied
          ? 'border-jade-200 bg-jade-50 text-jade-700'
          : 'border-slate-200 bg-white text-slate-600 hover:border-jade-200 hover:bg-jade-50 hover:text-jade-700',
        className,
      )}
    >
      <Icon aria-hidden="true" className="size-3.5" />
      <span className="max-sm:sr-only">{copied ? t.copied : t.copy}</span>
    </button>
  )
}
