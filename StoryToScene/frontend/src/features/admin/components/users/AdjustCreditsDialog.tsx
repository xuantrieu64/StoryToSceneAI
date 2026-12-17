import { useState, type FormEvent } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Coins, LoaderCircle } from 'lucide-react'
import { toast } from 'sonner'
import { adjustAdminUserCredits, userKeys, type AdminUser } from '@/features/admin/api/users-api'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from '@/features/admin/components/plans/AdminDialog'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { formatNumber, useT } from '@/i18n'

type AdjustCreditsDialogProps = {
  user: AdminUser | null
  onClose: () => void
}

export function AdjustCreditsDialog({ user, onClose }: AdjustCreditsDialogProps) {
  const c = useT().admin.users.creditsDialog

  return (
    <AdminDialog
      open={user !== null}
      onClose={onClose}
      icon={<Coins aria-hidden="true" className="size-5" />}
      title={user ? c.title(user.name) : ''}
      description={c.description}
    >
      {user && <AdjustCreditsForm key={user.id} user={user} onClose={onClose} />}
    </AdminDialog>
  )
}

function AdjustCreditsForm({ user, onClose }: { user: AdminUser; onClose: () => void }) {
  const c = useT().admin.users.creditsDialog
  const t = useT()
  const queryClient = useQueryClient()

  const [amount, setAmount] = useState('100')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})

  const currentUsable = user.credits.usable_credits
  const parsedAmount = Number(amount) || 0
  const preview = currentUsable + parsedAmount

  const mutation = useMutation({
    mutationFn: () => adjustAdminUserCredits(user.id, parsedAmount, reason.trim() || undefined),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: userKeys.all })
      toast.success(c.success)
      onClose()
    },
    onError: (err) => {
      const fieldErrs = apiFieldErrors(err)
      if (Object.keys(fieldErrs).length > 0) setErrors(fieldErrs)
      else toast.error(apiErrorMessage(err, c.failed))
    },
  })

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault()
    if (parsedAmount === 0) return
    setErrors({})
    mutation.mutate()
  }

  return (
    <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
      <AdminDialogBody>
        <div className="space-y-4">
          <div className="flex items-center justify-between rounded-xl bg-admin-bg px-4 py-3 ring-1 ring-admin-border">
            <span className="text-xs font-medium text-admin-muted">{c.currentBalance}</span>
            <span className="text-base font-bold text-admin-fg tabular-nums">{formatNumber(currentUsable)}</span>
          </div>

          <div>
            <label htmlFor="adjust-credit-amount" className="block text-xs font-semibold text-slate-700">
              {c.amountLabel}
            </label>
            <input
              id="adjust-credit-amount"
              type="number"
              required
              value={amount}
              onChange={(e) => setAmount(e.target.value)}
              className="mt-1.5 h-10 w-full rounded-xl border border-admin-border bg-white px-3 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
            />
            {errors.amount && <p className="mt-1 text-xs text-rose-600">{errors.amount}</p>}
          </div>

          <div>
            <label htmlFor="adjust-credit-reason" className="block text-xs font-semibold text-slate-700">
              {c.reasonLabel}
            </label>
            <input
              id="adjust-credit-reason"
              type="text"
              maxLength={255}
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              placeholder={c.reasonPlaceholder}
              className="mt-1.5 h-10 w-full rounded-xl border border-admin-border bg-white px-3 text-sm outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
            />
          </div>

          <div className="flex items-center justify-between rounded-xl bg-admin-primary-light/60 px-4 py-3 ring-1 ring-admin-primary-soft">
            <span className="text-xs font-semibold text-admin-primary-strong">{c.previewBalance}</span>
            <span className={preview < 0 ? 'text-base font-bold text-rose-600 tabular-nums' : 'text-base font-bold text-admin-primary-strong tabular-nums'}>
              {formatNumber(preview)}
            </span>
          </div>
        </div>
      </AdminDialogBody>

      <AdminDialogFooter>
        <button type="button" onClick={onClose} className={dialogSecondaryButton} disabled={mutation.isPending}>
          {t.common.cancel}
        </button>
        <button type="submit" className={dialogPrimaryButton} disabled={mutation.isPending || parsedAmount === 0 || preview < 0}>
          {mutation.isPending && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
          {c.submit}
        </button>
      </AdminDialogFooter>
    </form>
  )
}
