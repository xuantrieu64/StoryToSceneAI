import { useEffect, useState } from 'react'
import { Clock, QrCode, RefreshCw, Smartphone } from 'lucide-react'
import logo from '@/assets/brand/storytoscene-logo.webp'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { QR_TTL_SECONDS } from '../../data/checkout.mock'
import { InfoList, InfoRow } from '../InfoRow'
import { MockQrCode } from '../MockQrCode'
import { MethodHeader } from './MethodHeader'

type QrPanelProps = {
  amount: number
  transferContent: string
  /** Hiển thị dải "Đang chờ thanh toán" kèm đồng hồ đếm ngược. */
  showWaiting: boolean
}

const mmss = (seconds: number) => `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`

/** Đếm ngược thời hạn mã QR (mô phỏng) – tính từ mốc hết hạn nên không lệch khi tab bị treo. */
function useQrDeadline(ttlSeconds: number) {
  const [deadline, setDeadline] = useState(() => Date.now() + ttlSeconds * 1000)
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const id = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(id)
  }, [])
  const renew = () => {
    const current = Date.now()
    setNow(current)
    setDeadline(current + ttlSeconds * 1000)
  }
  return { left: Math.max(0, Math.ceil((deadline - now) / 1000)), renew }
}

export function QrPanel({ amount, transferContent, showWaiting }: QrPanelProps) {
  const messages = useT().checkout
  const t = messages.qr
  const [round, setRound] = useState(0)
  const { left, renew } = useQrDeadline(QR_TTL_SECONDS)
  const expired = left === 0
  const amountText = `${formatNumberVN(amount)} đ`

  return (
    <div className="flex flex-col gap-4">
      <MethodHeader icon={<QrCode aria-hidden="true" className="size-5" />} title={t.title} description={t.description} />

      {/* QR (cố định ~200px) | số tiền, nội dung, trạng thái chờ – hai cột có chiều cao tương đương nên không sinh khoảng trắng */}
      <div className="grid grid-cols-1 items-center gap-4 sm:grid-cols-[200px_minmax(0,1fr)] sm:gap-5">
        {/* Khung QR với 4 góc nhấn màu thương hiệu */}
        <div className="relative mx-auto w-full max-w-[200px] rounded-2xl bg-white p-2.5 shadow-sm ring-1 ring-slate-200">
          <span aria-hidden="true" className="absolute -top-px -left-px size-5 rounded-tl-2xl border-t-[3px] border-l-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -top-px -right-px size-5 rounded-tr-2xl border-t-[3px] border-r-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -bottom-px -left-px size-5 rounded-bl-2xl border-b-[3px] border-l-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -right-px -bottom-px size-5 rounded-br-2xl border-r-[3px] border-b-[3px] border-jade-500" />
          <MockQrCode
            key={round}
            seed={`${transferContent}-${amount}-${round}`}
            label={t.alt}
            logo={<img src={logo} alt="" className="size-full object-contain" />}
            className={expired ? 'opacity-20 blur-[2px] transition' : 'transition'}
          />
          {expired && (
            <div className="absolute inset-0 grid place-items-center">
              <button
                type="button"
                onClick={() => {
                  renew()
                  setRound((value) => value + 1)
                }}
                className="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-jade-700 shadow-md ring-1 ring-jade-200 transition-colors hover:bg-jade-50 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none"
              >
                <RefreshCw aria-hidden="true" className="size-4" />
                {t.refresh}
              </button>
            </div>
          )}
        </div>

        <div className="flex min-w-0 flex-col gap-3">
          <InfoList>
            <InfoRow label={t.amount} value={String(amount)} display={amountText} emphasis copyable />
            <InfoRow label={t.content} value={transferContent} copyable />
          </InfoList>

          {/* Trạng thái chờ + thời hạn mã */}
          <div
            role="status"
            aria-live="polite"
            className={
              expired
                ? 'flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-700'
                : 'flex flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-xl border border-jade-100 bg-jade-50/60 px-3.5 py-2.5'
            }
          >
            {expired ? (
              <>
                <Clock aria-hidden="true" className="size-4" />
                {t.expired}
              </>
            ) : (
              <>
                {showWaiting ? (
                  <span className="flex items-center gap-2.5 text-sm font-medium text-jade-800">
                    <span className="relative flex size-2.5 shrink-0" aria-hidden="true">
                      <span className="absolute inline-flex size-full animate-ping rounded-full bg-jade-500 opacity-60" />
                      <span className="relative inline-flex size-2.5 rounded-full bg-jade-500" />
                    </span>
                    {messages.status.pendingTitle}…
                  </span>
                ) : (
                  <span />
                )}
                <span className="flex items-center gap-1.5 text-xs text-slate-500">
                  <Clock aria-hidden="true" className="size-3.5" />
                  {t.expiresIn} <span className="font-semibold text-slate-800 tabular-nums">{mmss(left)}</span>
                </span>
              </>
            )}
          </div>
        </div>
      </div>

      {/* Hướng dẫn quét – danh sách gọn, toàn chiều rộng */}
      <div className="rounded-xl bg-slate-50 px-4 py-3">
        <h4 className="m-0 mb-2 flex items-center gap-2 text-sm font-semibold text-slate-800">
          <Smartphone aria-hidden="true" className="size-4 text-jade-600" />
          {t.stepsTitle}
        </h4>
        <ol className="m-0 flex list-none flex-col gap-1.5 p-0">
          {t.steps.map((step, index) => (
            <li key={step} className="flex items-start gap-2.5 text-[13px] leading-5 text-slate-600">
              <span className="mt-px grid size-[18px] shrink-0 place-items-center rounded-full bg-white text-2xs font-bold text-jade-700 ring-1 ring-jade-100">{index + 1}</span>
              {step}
            </li>
          ))}
        </ol>
      </div>
    </div>
  )
}
