import { useState } from 'react'
import { Clock, ImageOff, RefreshCw, Smartphone } from 'lucide-react'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { cn } from '@/lib/utils'
import type { SubscriptionPaymentStatus, SubscriptionQrInfo } from '@/types/subscription'
import { InfoList, InfoRow } from '../InfoRow'

type QrPanelProps = {
  qr: SubscriptionQrInfo
  left: number
  expired: boolean
  status: SubscriptionPaymentStatus
  refreshing?: boolean
  onRefresh: () => void
}

const mmss = (seconds: number) => `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`

function formatAccountNumber(value: string) {
  const compact = value.replace(/\s+/g, '')
  return compact.replace(/(.{4})(?=.)/g, '$1 ').trim()
}

function QrImageFrame({ qr, blurred }: { qr: SubscriptionQrInfo; blurred: boolean }) {
  const t = useT().checkout.qr
  const [failed, setFailed] = useState(false)
  const [retryCount, setRetryCount] = useState(0)

  const handleRetryImage = () => {
    setFailed(false)
    setRetryCount((prev) => prev + 1)
  }

  if (failed || !qr.image_url) {
    return (
      <div
        role="alert"
        className={cn(
          'flex aspect-square w-full flex-col items-center justify-center gap-2 rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-center',
          blurred && 'opacity-20 blur-[2px]',
        )}
      >
        <ImageOff aria-hidden="true" className="size-7 text-amber-600" strokeWidth={1.8} />
        <p className="m-0 text-xs font-semibold text-slate-800">{t.loadFailed}</p>
        <p className="m-0 text-[11px] leading-4 text-slate-600">{t.loadFailedHint}</p>
        {qr.image_url && !blurred && (
          <button
            type="button"
            onClick={handleRetryImage}
            className="mt-0.5 inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-jade-700 shadow-2xs ring-1 ring-jade-200 transition-colors hover:bg-jade-50 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none"
          >
            <RefreshCw aria-hidden="true" className="size-3.5" />
            {t.retryLoad}
          </button>
        )}
      </div>
    )
  }

  const imageSrc = retryCount > 0
    ? `${qr.image_url}${qr.image_url.includes('?') ? '&' : '?'}_retry=${retryCount}`
    : qr.image_url

  return (
    <img
      key={imageSrc}
      src={imageSrc}
      alt={t.alt}
      onError={() => setFailed(true)}
      className={cn(
        'aspect-square w-full rounded-xl bg-white object-contain transition',
        blurred && 'opacity-20 blur-[2px]',
      )}
    />
  )
}

export function QrPanel({ qr, left, expired, status, refreshing = false, onRefresh }: QrPanelProps) {
  const messages = useT().checkout
  const t = messages.qr
  const amountText = `${formatNumberVN(qr.amount)} đ`

  const isPaid = status === 'paid'
  const isWaiting = status === 'pending' && !expired
  const showExpiredState = (expired || status === 'expired') && !isPaid
  const canRefresh = showExpiredState || status === 'cancelled'
  const cleanAccountNo = qr.account_no.replace(/\s+/g, '')
  const formattedAccountNo = formatAccountNumber(qr.account_no)

  return (
    <div className="flex flex-col gap-4">
      {/* QR (cố định ~200px) | Thông tin chuyển khoản 5 dòng */}
      <div className="grid grid-cols-1 items-center gap-4 sm:grid-cols-[200px_minmax(0,1fr)] sm:gap-5">
        {/* Khung QR với 4 góc nhấn màu thương hiệu */}
        <div className="relative mx-auto w-full max-w-[200px] rounded-2xl bg-white p-2.5 shadow-sm ring-1 ring-slate-200">
          <span aria-hidden="true" className="absolute -top-px -left-px size-5 rounded-tl-2xl border-t-[3px] border-l-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -top-px -right-px size-5 rounded-tr-2xl border-t-[3px] border-r-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -bottom-px -left-px size-5 rounded-bl-2xl border-b-[3px] border-l-[3px] border-jade-500" />
          <span aria-hidden="true" className="absolute -right-px -bottom-px size-5 rounded-br-2xl border-r-[3px] border-b-[3px] border-jade-500" />
          <QrImageFrame key={qr.image_url} qr={qr} blurred={canRefresh} />
          {canRefresh && (
            <div className="absolute inset-0 grid place-items-center">
              <button
                type="button"
                disabled={refreshing}
                onClick={onRefresh}
                className="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-jade-700 shadow-md ring-1 ring-jade-200 transition-colors hover:bg-jade-50 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
              >
                <RefreshCw aria-hidden="true" className={cn('size-4', refreshing && 'animate-spin')} />
                {t.refresh}
              </button>
            </div>
          )}
        </div>

        <InfoList>
          <InfoRow label={t.amount} value={String(qr.amount)} display={amountText} emphasis copyable />
          <InfoRow
            label={t.transferContent}
            value={qr.transfer_content}
            display={<span className="text-jade-700">{qr.transfer_content}</span>}
            copyable
          />
          <InfoRow
            label={t.bankName}
            value={qr.bank_name}
            display={
              <span className="flex items-center gap-2">
                <span className="rounded-md bg-jade-500 px-1.5 py-0.5 text-2xs font-bold tracking-wide text-white">
                  {qr.bank_id}
                </span>
                {qr.bank_name}
              </span>
            }
          />
          <InfoRow
            label={t.accountNumber}
            value={cleanAccountNo}
            display={<span className="tracking-wide tabular-nums">{formattedAccountNo}</span>}
            copyable
          />
          <InfoRow label={t.accountName} value={qr.account_name || '-'} copyable={Boolean(qr.account_name)} />
        </InfoList>
      </div>

      {/* Trạng thái chờ + thời hạn mã (ẩn khi giao dịch đã hoàn tất hoặc gặp lỗi đối soát) */}
      {!isPaid && status !== 'underpaid' && status !== 'manual_review' && (
        <div
          role="status"
          aria-live="polite"
          className={
            showExpiredState
              ? 'flex flex-wrap items-center justify-between gap-2 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-700'
              : cn(
                  'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-jade-100 bg-jade-50/60 px-3.5 py-2.5',
                  isWaiting ? 'justify-between' : 'justify-start',
                )
          }
        >
          {showExpiredState ? (
            <>
              <span className="flex items-center gap-2">
                <Clock aria-hidden="true" className="size-4 shrink-0" />
                {t.expired}
              </span>
              <button
                type="button"
                disabled={refreshing}
                onClick={onRefresh}
                className="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-red-700 ring-1 ring-red-200 transition-colors hover:bg-red-100/60 disabled:cursor-not-allowed disabled:opacity-60"
              >
                <RefreshCw aria-hidden="true" className={cn('size-3.5', refreshing && 'animate-spin')} />
                {t.refresh}
              </button>
            </>
          ) : (
            <>
              {isWaiting && (
                <span className="flex items-center gap-2.5 text-sm font-medium text-jade-800">
                  <span className="relative flex size-2.5 shrink-0" aria-hidden="true">
                    <span className="absolute inline-flex size-full animate-ping rounded-full bg-jade-500 opacity-60" />
                    <span className="relative inline-flex size-2.5 rounded-full bg-jade-500" />
                  </span>
                  {messages.status.pendingTitle}…
                </span>
              )}
              <span className="flex items-center gap-1.5 text-xs text-slate-500">
                <Clock aria-hidden="true" className="size-3.5" />
                {t.expiresIn} <span className="font-semibold text-slate-800 tabular-nums">{mmss(left)}</span>
              </span>
            </>
          )}
        </div>
      )}

      {/* Hướng dẫn quét – danh sách gọn, toàn chiều rộng */}
      <div className="rounded-xl bg-slate-50 px-4 py-3">
        <h3 className="m-0 mb-2 flex items-center gap-2 text-sm font-semibold text-slate-800">
          <Smartphone aria-hidden="true" className="size-4 text-jade-600" />
          {t.stepsTitle}
        </h3>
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
