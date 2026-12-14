import { TriangleAlert } from 'lucide-react'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { mockUsdt } from '../../data/checkout.mock'
import { vndToUsdt } from '../../lib/pricing'
import { UsdtMark } from '../BrandMarks'
import { InfoList, InfoRow } from '../InfoRow'
import { MockQrCode } from '../MockQrCode'
import { MethodHeader } from './MethodHeader'

export function UsdtPanel({ amount }: { amount: number }) {
  const t = useT().checkout.usdt
  const usdt = vndToUsdt(amount).toFixed(2)

  return (
    <div className="flex flex-col gap-4">
      <MethodHeader icon={<UsdtMark className="size-7" />} title={t.title} description={t.description} />

      {/* Thông tin ví | QR – nút sao chép nằm ngay trên từng dòng nên hai cột cao tương đương */}
      <div className="grid grid-cols-1 items-center gap-4 sm:grid-cols-[minmax(0,1fr)_200px] sm:gap-5">
        <InfoList>
          <InfoRow
            label={t.amount}
            value={usdt}
            display={
              <span className="flex flex-col">
                <span className="text-base text-jade-700 tabular-nums">{usdt} USDT</span>
                <span className="text-2xs font-normal text-slate-500">{t.rate(formatNumberVN(mockUsdt.vndPerUsdt))}</span>
              </span>
            }
            copyable
          />
          <InfoRow
            label={t.network}
            value={mockUsdt.network}
            display={
              <span className="inline-flex items-center gap-1.5 rounded-full bg-[#26a17b]/10 px-2.5 py-0.5 text-xs font-semibold text-[#1a7a5c]">
                <span className="size-1.5 rounded-full bg-[#26a17b]" aria-hidden="true" />
                {mockUsdt.network}
              </span>
            }
          />
          <InfoRow
            label={t.address}
            value={mockUsdt.address}
            display={<span className="text-[13px] tracking-tight">{mockUsdt.address}</span>}
            breakAll
            copyable
          />
        </InfoList>

        <div className="mx-auto w-full max-w-[200px] rounded-2xl bg-white p-2.5 shadow-sm ring-1 ring-slate-200">
          <MockQrCode seed={mockUsdt.address} label={t.qrAlt} logo={<UsdtMark className="size-full text-[10px]" />} />
          <p className="mt-2 mb-0 text-center text-2xs font-semibold text-slate-500">{mockUsdt.networkShort} · USDT</p>
        </div>
      </div>

      <div role="note" className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
        <TriangleAlert aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-amber-600" />
        <div>
          <p className="m-0 text-sm font-semibold text-amber-900">{t.warningTitle}</p>
          <p className="mt-0.5 mb-0 text-xs leading-5 text-amber-800">{t.warning(mockUsdt.network)}</p>
        </div>
      </div>
    </div>
  )
}
