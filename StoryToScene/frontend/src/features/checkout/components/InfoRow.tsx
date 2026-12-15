import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'
import { CopyButton } from './CopyButton'

type InfoRowProps = {
  label: string
  value: string
  /** Nội dung hiển thị (mặc định = value). */
  display?: ReactNode
  copyable?: boolean
  emphasis?: boolean
  /** Chuỗi dài (địa chỉ ví…) được ngắt dòng ở mọi ký tự. */
  breakAll?: boolean
}

/** Một dòng "nhãn – giá trị – nút sao chép" dùng trong khối thông tin thanh toán. */
export function InfoRow({ label, value, display, copyable = false, emphasis = false, breakAll = false }: InfoRowProps) {
  return (
    <div className="flex items-center justify-between gap-3 px-4 py-3">
      <div className="min-w-0">
        <dt className="text-xs leading-4 text-slate-500">{label}</dt>
        <dd
          className={cn(
            'mt-1 text-sm leading-5 font-semibold text-slate-900',
            emphasis && 'text-base text-jade-700 tabular-nums',
            breakAll ? 'break-all' : 'break-words',
          )}
        >
          {display ?? value}
        </dd>
      </div>
      {copyable && <CopyButton value={value} label={label.toLowerCase()} />}
    </div>
  )
}

export function InfoList({ children }: { children: ReactNode }) {
  return <dl className="m-0 divide-y divide-slate-100 rounded-xl border border-slate-200/80 bg-slate-50/60">{children}</dl>
}
