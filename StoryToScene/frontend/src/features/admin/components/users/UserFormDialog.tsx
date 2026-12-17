import { useState, type FormEvent } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { LoaderCircle, UserCog, UserPlus } from 'lucide-react'
import { toast } from 'sonner'
import {
  createAdminUser,
  updateAdminUser,
  userKeys,
  type AdminUser,
  type AdminUserPlanOption,
  type UserRole,
  type UserStatus,
} from '@/features/admin/api/users-api'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from '@/features/admin/components/plans/AdminDialog'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { useT } from '@/i18n'

type UserFormDialogProps = {
  open: boolean
  user: AdminUser | null
  plans: AdminUserPlanOption[]
  onClose: () => void
  onSaved?: (saved: AdminUser) => void
}

const inputCls =
  'mt-1.5 h-10 w-full rounded-xl border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none transition focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15'

export function UserFormDialog({ open, user, plans, onClose, onSaved }: UserFormDialogProps) {
  const f = useT().admin.users.form
  const isEdit = user !== null

  return (
    <AdminDialog
      open={open}
      onClose={onClose}
      icon={isEdit ? <UserCog aria-hidden="true" className="size-5" /> : <UserPlus aria-hidden="true" className="size-5" />}
      title={isEdit && user ? f.editTitle(user.name) : f.createTitle}
      description={isEdit ? f.editDesc : f.createDesc}
    >
      {open && (
        <UserFormBody
          key={user ? `edit-${user.id}` : 'create'}
          user={user}
          plans={plans}
          onClose={onClose}
          onSaved={onSaved}
        />
      )}
    </AdminDialog>
  )
}

function UserFormBody({
  user,
  plans,
  onClose,
  onSaved,
}: {
  user: AdminUser | null
  plans: AdminUserPlanOption[]
  onClose: () => void
  onSaved?: (saved: AdminUser) => void
}) {
  const f = useT().admin.users.form
  const u = useT().admin.users
  const t = useT()
  const queryClient = useQueryClient()
  const isEdit = user !== null

  const defaultPlanId = user?.plan?.id
    ? String(user.plan.id)
    : (() => {
        const freePlan = plans.find((p) => p.code.toLowerCase() === 'free')
        return freePlan ? String(freePlan.id) : ''
      })()

  const [fullName, setFullName] = useState(user?.full_name ?? user?.name ?? '')
  const [email, setEmail] = useState(user?.email ?? '')
  const [password, setPassword] = useState('')
  const [role, setRole] = useState<UserRole>(user?.role ?? 'user')
  const [status, setStatus] = useState<UserStatus>(user?.status ?? 'Active')
  const [planId, setPlanId] = useState<string>(defaultPlanId)
  const [initialCredits, setInitialCredits] = useState('0')
  const [emailVerified, setEmailVerified] = useState(user?.email_verified ?? true)
  const [errors, setErrors] = useState<Record<string, string>>({})

  const mutation = useMutation({
    mutationFn: async () => {
      const parsedPlanId = planId ? Number(planId) : null
      if (isEdit && user) {
        return updateAdminUser(user.id, {
          full_name: fullName.trim(),
          email: email.trim(),
          ...(password ? { password } : {}),
          role,
          status,
          email_verified: emailVerified,
          plan_id: parsedPlanId,
        })
      }

      return createAdminUser({
        full_name: fullName.trim(),
        email: email.trim(),
        password,
        role,
        status,
        email_verified: emailVerified,
        plan_id: parsedPlanId,
        initial_credits: Math.max(0, Number(initialCredits) || 0),
      })
    },
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: userKeys.all })
      toast.success(isEdit ? f.updated(saved.name) : f.created(saved.name))
      onSaved?.(saved)
      onClose()
    },
    onError: (err) => {
      const fieldErrs = apiFieldErrors(err)
      if (Object.keys(fieldErrs).length > 0) {
        setErrors(fieldErrs)
      } else {
        toast.error(apiErrorMessage(err, f.saveFailed))
      }
    },
  })

  const handleSubmit = (event: FormEvent) => {
    event.preventDefault()
    setErrors({})
    mutation.mutate()
  }

  return (
    <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col">
      <AdminDialogBody>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label htmlFor="admin-user-fullname" className="block text-xs font-semibold text-slate-700">
              {f.fullName} <span className="text-rose-500">*</span>
            </label>
            <input
              id="admin-user-fullname"
              type="text"
              required
              minLength={2}
              maxLength={255}
              value={fullName}
              onChange={(e) => setFullName(e.target.value)}
              placeholder={f.fullNamePlaceholder}
              className={inputCls}
            />
            {errors.full_name && <p className="mt-1 text-xs text-rose-600">{errors.full_name}</p>}
          </div>

          <div>
            <label htmlFor="admin-user-email" className="block text-xs font-semibold text-slate-700">
              {f.email} <span className="text-rose-500">*</span>
            </label>
            <input
              id="admin-user-email"
              type="email"
              required
              maxLength={255}
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder={f.emailPlaceholder}
              className={inputCls}
            />
            {errors.email && <p className="mt-1 text-xs text-rose-600">{errors.email}</p>}
          </div>

          <div className="sm:col-span-2">
            <label htmlFor="admin-user-password" className="block text-xs font-semibold text-slate-700">
              {isEdit ? f.passwordOptional : f.password} {!isEdit && <span className="text-rose-500">*</span>}
            </label>
            <input
              id="admin-user-password"
              type="password"
              required={!isEdit}
              minLength={8}
              maxLength={255}
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder={f.passwordPlaceholder}
              className={inputCls}
            />
            {errors.password && <p className="mt-1 text-xs text-rose-600">{errors.password}</p>}
          </div>

          <div>
            <label htmlFor="admin-user-role" className="block text-xs font-semibold text-slate-700">
              {f.role}
            </label>
            <select id="admin-user-role" value={role} onChange={(e) => setRole(e.target.value as UserRole)} className={inputCls}>
              <option value="user">{u.roles.user}</option>
              <option value="admin">{u.roles.admin}</option>
            </select>
            {errors.role && <p className="mt-1 text-xs text-rose-600">{errors.role}</p>}
          </div>

          <div>
            <label htmlFor="admin-user-status" className="block text-xs font-semibold text-slate-700">
              {f.status}
            </label>
            <select id="admin-user-status" value={status} onChange={(e) => setStatus(e.target.value as UserStatus)} className={inputCls}>
              <option value="Active">{u.statusLabels.Active}</option>
              <option value="Suspended">{u.statusLabels.Suspended}</option>
              <option value="Banned">{u.statusLabels.Banned}</option>
            </select>
            {errors.status && <p className="mt-1 text-xs text-rose-600">{errors.status}</p>}
          </div>

          <div>
            <label htmlFor="admin-user-plan" className="block text-xs font-semibold text-slate-700">
              {f.plan}
            </label>
            <select id="admin-user-plan" value={planId} onChange={(e) => setPlanId(e.target.value)} className={inputCls}>
              {plans.map((plan) => (
                <option key={plan.id} value={String(plan.id)}>
                  {plan.name} ({plan.code.toUpperCase()})
                </option>
              ))}
            </select>
            {errors.plan_id && <p className="mt-1 text-xs text-rose-600">{errors.plan_id}</p>}
          </div>

          {!isEdit && (
            <div>
              <label htmlFor="admin-user-credits" className="block text-xs font-semibold text-slate-700">
                {f.initialCredits}
              </label>
              <input
                id="admin-user-credits"
                type="number"
                min={0}
                max={10000000}
                value={initialCredits}
                onChange={(e) => setInitialCredits(e.target.value)}
                className={inputCls}
              />
              {errors.initial_credits && <p className="mt-1 text-xs text-rose-600">{errors.initial_credits}</p>}
            </div>
          )}

          <div className="flex items-center gap-2.5 pt-1 sm:col-span-2">
            <input
              id="admin-user-verified"
              type="checkbox"
              checked={emailVerified}
              onChange={(e) => setEmailVerified(e.target.checked)}
              className="size-4 rounded border-admin-border text-admin-primary focus:ring-admin-primary/40"
            />
            <label htmlFor="admin-user-verified" className="text-sm font-medium text-slate-700 select-none">
              {f.emailVerified}
            </label>
          </div>
        </div>
      </AdminDialogBody>

      <AdminDialogFooter>
        <button type="button" onClick={onClose} className={dialogSecondaryButton} disabled={mutation.isPending}>
          {t.common.cancel}
        </button>
        <button type="submit" className={dialogPrimaryButton} disabled={mutation.isPending}>
          {mutation.isPending && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
          {mutation.isPending ? f.saving : isEdit ? f.save : f.create}
        </button>
      </AdminDialogFooter>
    </form>
  )
}
