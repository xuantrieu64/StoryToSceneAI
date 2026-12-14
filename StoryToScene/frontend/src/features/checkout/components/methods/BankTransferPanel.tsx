import { Info, Landmark } from 'lucide-react'
import { useT } from '@/i18n'
import { formatNumberVN } from '@/lib/format'
import { mockBankAccount } from '../../data/checkout.mock'
import { CopyButton } from '../CopyButton'
import { InfoList, InfoRow } from '../InfoRow'
import { MethodHeader } from './MethodHeader'

type BankTransferPanelProps = {
  amount: number
  transferContent: string
}

export function BankTransferPanel({ amount, transferContent }: BankTransferPanelProps) {
  const t = useT().checkout.bank
  const amountText = `${formatNumberVN(amount)} đ`

  const allInfo = [
    `${t.bankName}: ${mockBankAccount.bankName}`,
    `${t.accountName}: ${mockBankAccount.accountName}`,
    `${t.accountNumber}: ${mockBankAccount.accountNumber}`,
    `${t.transferContent}: ${transferContent}`,
    `${t.amount}: ${amountText}`,
  ].join('\n')

  return (
    <div className="flex flex-col gap-4">
      <MethodHeader icon={<Landmark aria-hidden="true" className="size-5" />} title={t.title} description={t.description} />

      <InfoList>
        <InfoRow
          label={t.bankName}
          value={mockBankAccount.bankName}
          display={
            <span className="flex items-center gap-2">
              <span className="rounded-md bg-jade-500 px-1.5 py-0.5 text-2xs font-bold tracking-wide text-white">{mockBankAccount.bankShort}</span>
              {mockBankAccount.bankName}
            </span>
          }
        />
        <InfoRow label={t.accountName} value={mockBankAccount.accountName} copyable />
        <InfoRow
          label={t.accountNumber}
          value={mockBankAccount.accountNumber.replace(/\s/g, '')}
          display={<span className="tracking-wide tabular-nums">{mockBankAccount.accountNumber}</span>}
          copyable
        />
        <InfoRow label={t.transferContent} value={transferContent} display={<span className="text-jade-700">{transferContent}</span>} copyable />
        <InfoRow label={t.amount} value={String(amount)} display={amountText} emphasis copyable />
      </InfoList>

      <CopyButton variant="block" value={allInfo} label={t.title.toLowerCase()}>
        {t.copyAll}
      </CopyButton>

      <p className="m-0 flex items-start gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-xs leading-5 text-slate-600">
        <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-jade-600" />
        {t.note}
      </p>
    </div>
  )
}
