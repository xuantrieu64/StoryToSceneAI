import { useId, useState, type FormEvent } from 'react'
import { BadgePercent, TicketPercent, X } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import type { MockCoupon } from '../data/checkout.mock'
import { findMockCoupon } from '../lib/pricing'

type CouponFieldProps = {
  applied: MockCoupon | null
  onApply: (coupon: MockCoupon | null) => void
  disabled?: boolean
}

export function CouponField({ applied, onApply, disabled = false }: CouponFieldProps) {
  const t = useT().checkout.coupon
  const inputId = useId()
  const messageId = useId()
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (!code.trim()) {
      setError(t.empty)
      return
    }
    const coupon = findMockCoupon(code)
    if (!coupon) {
      setError(t.invalid)
      return
    }
    setError(null)
    setCode('')
    onApply(coupon)
  }

  if (applied) {
    return (
      <div className="flex items-center justify-between gap-3 rounded-xl border border-jade-200 bg-jade-50 px-4 py-3">
        <span className="flex min-w-0 items-center gap-2 text-sm font-medium text-jade-800">
          <BadgePercent aria-hidden="true" className="size-4 shrink-0" />
          <span className="truncate">{t.applied(applied.code)}</span>
        </span>
        <button
          type="button"
          onClick={() => onApply(null)}
          disabled={disabled}
          className="inline-flex h-8 shrink-0 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-jade-700 transition-colors hover:bg-jade-100 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
        >
          <X aria-hidden="true" className="size-3.5" />
          {t.remove}
        </button>
      </div>
    )
  }

  return (
    <form onSubmit={submit} noValidate>
      <label htmlFor={inputId} className="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-800">
        <TicketPercent aria-hidden="true" className="size-4 text-jade-600" />
        {t.label}
      </label>
      <div className="flex gap-2">
        <input
          id={inputId}
          value={code}
          onChange={(event) => {
            setCode(event.target.value)
            if (error) setError(null)
          }}
          placeholder={t.placeholder}
          autoComplete="off"
          spellCheck={false}
          disabled={disabled}
          aria-invalid={error ? true : undefined}
          aria-describedby={messageId}
          className={cn(
            'h-11 min-w-0 flex-1 rounded-lg border bg-white px-3.5 text-sm text-slate-900 uppercase placeholder:text-slate-400 placeholder:normal-case transition-colors outline-none focus:border-jade-500 focus:ring-3 focus:ring-jade-500/20 disabled:cursor-not-allowed disabled:bg-slate-50',
            error ? 'border-red-300' : 'border-slate-200',
          )}
        />
        <button
          type="submit"
          disabled={disabled}
          className="h-11 shrink-0 rounded-lg border border-jade-200 bg-jade-50 px-4 text-sm font-semibold text-jade-700 transition-colors hover:border-jade-500 hover:bg-jade-100 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
        >
          {t.apply}
        </button>
      </div>
      <p id={messageId} className={cn('mt-1.5 mb-0 text-xs leading-4', error ? 'text-red-600' : 'text-slate-400')} role={error ? 'alert' : undefined}>
        {error ?? t.hint}
      </p>
    </form>
  )
}
