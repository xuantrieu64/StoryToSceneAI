import { useRef, type KeyboardEvent, type ReactNode } from 'react'
import { Landmark, QrCode } from 'lucide-react'
import { useT } from '@/i18n'
import { cn } from '@/lib/utils'
import { PAYMENT_METHOD_ORDER, type PaymentMethodId } from '../data/checkout.mock'
import { methodPanelId, methodTabId } from '../lib/method-ids'
import { MomoMark, UsdtMark } from './BrandMarks'


const icons: Record<PaymentMethodId, ReactNode> = {
  bank: <Landmark aria-hidden="true" className="size-5" />,
  qr: <QrCode aria-hidden="true" className="size-5" />,
  momo: <MomoMark className="size-7" />,
  usdt: <UsdtMark className="size-7" />,
}

type PaymentMethodTabsProps = {
  value: PaymentMethodId
  onChange: (id: PaymentMethodId) => void
  disabled?: boolean
}

export function PaymentMethodTabs({ value, onChange, disabled = false }: PaymentMethodTabsProps) {
  const t = useT().checkout.methods
  const refs = useRef<Partial<Record<PaymentMethodId, HTMLButtonElement | null>>>({})

  /** Điều hướng bằng phím mũi tên / Home / End theo mẫu ARIA Tabs. */
  const onKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
    const index = PAYMENT_METHOD_ORDER.indexOf(value)
    const last = PAYMENT_METHOD_ORDER.length - 1
    const nextIndex =
      event.key === 'ArrowRight' || event.key === 'ArrowDown'
        ? (index + 1) % PAYMENT_METHOD_ORDER.length
        : event.key === 'ArrowLeft' || event.key === 'ArrowUp'
          ? (index - 1 + PAYMENT_METHOD_ORDER.length) % PAYMENT_METHOD_ORDER.length
          : event.key === 'Home'
            ? 0
            : event.key === 'End'
              ? last
              : null
    if (nextIndex === null) return
    event.preventDefault()
    const next = PAYMENT_METHOD_ORDER[nextIndex]
    onChange(next)
    refs.current[next]?.focus()
  }

  return (
    <div role="tablist" aria-label={t.groupLabel} className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
      {PAYMENT_METHOD_ORDER.map((id) => {
        const selected = id === value
        return (
          <button
            key={id}
            ref={(node) => {
              refs.current[id] = node
            }}
            id={methodTabId(id)}
            type="button"
            role="tab"
            aria-selected={selected}
            aria-controls={methodPanelId(id)}
            tabIndex={selected ? 0 : -1}
            disabled={disabled && !selected}
            onClick={() => onChange(id)}
            onKeyDown={onKeyDown}
            className={cn(
              'group relative flex flex-col items-center justify-center gap-1.5 rounded-xl border px-2 py-3 text-center transition-all duration-200 outline-none focus-visible:ring-3 focus-visible:ring-jade-500/40 disabled:cursor-not-allowed disabled:opacity-50',
              selected
                ? 'border-jade-500 bg-jade-50 shadow-[0_6px_16px_-8px_rgb(0_176_116/0.5)]'
                : 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-jade-200 hover:bg-jade-50/40 hover:shadow-sm disabled:hover:translate-y-0',
            )}
          >
            <span
              aria-hidden="true"
              className={cn(
                'absolute top-2 right-2 size-3.5 rounded-full border-2 transition-colors',
                selected ? 'border-jade-500 bg-jade-500 shadow-[inset_0_0_0_2px_white]' : 'border-slate-300 bg-white',
              )}
            />
            <span
              className={cn(
                'grid size-9 place-items-center rounded-lg transition-colors',
                selected ? 'text-jade-600' : 'text-slate-500 group-hover:text-jade-600',
              )}
            >
              {icons[id]}
            </span>
            <span className="flex flex-col">
              <span className={cn('text-sm leading-5 font-semibold', selected ? 'text-jade-800' : 'text-slate-800')}>{t[id].name}</span>
              <span className="text-2xs text-slate-500">{t[id].caption}</span>
            </span>
          </button>
        )
      })}
    </div>
  )
}
