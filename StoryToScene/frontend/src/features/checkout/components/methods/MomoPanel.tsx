import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { MomoMark } from '../BrandMarks'
import { InfoList, InfoRow } from '../InfoRow'
import { MethodHeader } from './MethodHeader'

type MomoPanelProps = {
  amount: number
  transferContent: string
}

/** Hình minh họa màn hình xác nhận trong ứng dụng MoMo (trang trí, không tương tác). */
function PhoneIllustration({ amountText }: { amountText: string }) {
  const t = useT().checkout.momo
  return (
    <div aria-hidden="true" className="mx-auto w-[176px] shrink-0 rounded-[28px] border-[6px] border-slate-800 bg-slate-800 shadow-lg">
      <div className="overflow-hidden rounded-[22px] bg-white">
        <div className="flex items-center justify-center bg-[#a50064] px-3 pt-4 pb-6">
          <MomoMark className="size-9 ring-2 ring-white/30" />
        </div>
        <div className="-mt-3 flex flex-col items-center gap-1.5 rounded-t-2xl bg-white px-3 pt-4 pb-4 text-center">
          <span className="text-2xs font-medium text-slate-500">{t.phoneTitle}</span>
          <span className="text-xs font-semibold text-slate-800">{t.phoneMerchant}</span>
          <span className="text-lg leading-6 font-bold text-slate-900 tabular-nums">{amountText}</span>
          <span className="mt-1.5 h-px w-full bg-slate-100" />
          <span className="mt-1.5 grid h-8 w-full place-items-center rounded-lg bg-[#a50064] text-xs font-semibold text-white">{t.phoneConfirm}</span>
        </div>
      </div>
    </div>
  )
}

export function MomoPanel({ amount, transferContent }: MomoPanelProps) {
  const t = useT().checkout.momo
  const amountText = `${formatNumberVN(amount)} đ`

  return (
    <div className="flex flex-col gap-4">
      <MethodHeader icon={<MomoMark className="size-7" />} title={t.title} description={t.description} />

      {/* Thông tin | minh họa điện thoại – chiều cao hai cột tương đương, căn giữa theo chiều dọc */}
      <div className="grid grid-cols-1 items-center gap-4 sm:grid-cols-[minmax(0,1fr)_176px] sm:gap-5">
        <InfoList>
          <InfoRow label={t.account} value={t.accountValue} />
          <InfoRow label={t.amount} value={String(amount)} display={amountText} emphasis />
          <InfoRow label={t.content} value={transferContent} copyable />
        </InfoList>
        <PhoneIllustration amountText={amountText} />
      </div>

      {/* Các bước – một hàng ngang gọn trên màn hình rộng */}
      <div>
        <h4 className="m-0 mb-2 text-sm font-semibold text-slate-800">{t.stepsTitle}</h4>
        <ol className="m-0 grid list-none grid-cols-1 gap-2 p-0 sm:grid-cols-3">
          {t.steps.map((step, index) => (
            <li key={step} className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-[13px] leading-5 text-slate-600">
              <span className="grid size-5 shrink-0 place-items-center rounded-full bg-white text-2xs font-bold text-jade-700 ring-1 ring-jade-100">{index + 1}</span>
              {step}
            </li>
          ))}
        </ol>
      </div>
    </div>
  )
}
