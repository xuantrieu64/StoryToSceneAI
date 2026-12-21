import type { ReactNode } from 'react'
import { Package, Pencil, Sparkles } from 'lucide-react'
import type { AdminPlan } from '../../api/plans-api'
import { aiLimitFields, formatDateTime, formatDuration, formatLimit, formatPrice, projectLimitFields, type LimitField } from '../../lib/plan-format'
import { AdminDialog, AdminDialogBody, AdminDialogFooter, dialogPrimaryButton, dialogSecondaryButton } from './AdminDialog'
import { PlanStatusBadge } from './PlanStatusBadge'
import { useT } from '@/i18n'

type PlanDetailDialogProps = {
  plan: AdminPlan | null
  onClose: () => void
  onEdit: (plan: AdminPlan) => void
}

/** Hộp thoại xem chi tiết một gói cước. */
export function PlanDetailDialog({ plan, onClose, onEdit }: PlanDetailDialogProps) {
  const p = useT().admin.plans
  return (
    <AdminDialog
      open={plan !== null}
      onClose={onClose}
      icon={<Package aria-hidden="true" className="size-5" />}
      title={plan ? plan.name : p.detailTitle}
      description={plan ? p.codeAndId(plan.code, plan.id) : undefined}
    >
      {plan && (
        <>
          <AdminDialogBody>
            <div className="flex flex-wrap items-end justify-between gap-3 rounded-xl bg-linear-to-br from-admin-primary-light to-white p-4 ring-1 ring-admin-primary-soft">
              <div>
                <p className="text-xs font-semibold tracking-[0.04em] text-admin-primary-strong uppercase">{p.price}</p>
                <p className="mt-0.5 text-2xl leading-8 font-bold tracking-[-0.02em] text-admin-fg">
                  {formatPrice(plan.price_vnd)}
                  <span className="ml-1.5 text-sm font-medium text-admin-muted">/ {formatDuration(plan.duration_days, true)}</span>
                </p>
              </div>
              <PlanStatusBadge active={plan.is_active} />
            </div>

            <DetailSection title={p.projectLimits}>
              <LimitList plan={plan} fields={projectLimitFields} />
            </DetailSection>

            <DetailSection title={p.aiLimits} icon={<Sparkles aria-hidden="true" className="size-4 text-admin-primary-strong" />}>
              <LimitList plan={plan} fields={aiLimitFields} />
            </DetailSection>

            <dl className="mt-5 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-sm">
              <div>
                <dt className="text-xs text-admin-muted">ID</dt>
                <dd className="font-medium text-slate-800">#{plan.id}</dd>
              </div>
              <div>
                <dt className="text-xs text-admin-muted">{p.createdAt}</dt>
                <dd className="font-medium text-slate-800">{formatDateTime(plan.created_at)}</dd>
              </div>
              {plan.user_quotas_count !== undefined && (
                <div>
                  <dt className="text-xs text-admin-muted">{p.activeUsers}</dt>
                  <dd className="font-medium text-slate-800">{plan.user_quotas_count}</dd>
                </div>
              )}
              {plan.user_subscriptions_count !== undefined && (
                <div>
                  <dt className="text-xs text-admin-muted">{p.totalOrders}</dt>
                  <dd className="font-medium text-slate-800">{plan.user_subscriptions_count}</dd>
                </div>
              )}
            </dl>
          </AdminDialogBody>
          <AdminDialogFooter>
            <button type="button" onClick={onClose} className={dialogSecondaryButton}>
              {p.close}
            </button>
            <button type="button" onClick={() => onEdit(plan)} className={dialogPrimaryButton}>
              <Pencil aria-hidden="true" className="size-4" /> {p.edit}
            </button>
          </AdminDialogFooter>
        </>
      )}
    </AdminDialog>
  )
}

function DetailSection({ title, icon, children }: { title: string; icon?: ReactNode; children: ReactNode }) {
  return (
    <section className="mt-5">
      <h3 className="mb-2.5 flex items-center gap-2 text-sm font-bold text-admin-fg">
        {icon}
        {title}
      </h3>
      {children}
    </section>
  )
}

function LimitList({ plan, fields }: { plan: AdminPlan; fields: LimitField[] }) {
  return (
    <ul className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
      {fields.map(({ key, label, unit, icon: Icon }) => (
        <li key={key} className="flex items-center gap-3 rounded-xl px-3 py-2.5 ring-1 ring-admin-border">
          <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-admin-bg text-admin-muted">
            <Icon aria-hidden="true" className="size-4" />
          </span>
          <span className="min-w-0">
            <span className="block truncate text-xs text-admin-muted">{label}</span>
            <span className={plan[key] === 0 ? 'text-sm font-semibold text-slate-400' : 'text-sm font-semibold text-admin-fg'}>{formatLimit(plan[key], unit)}</span>
          </span>
        </li>
      ))}
    </ul>
  )
}
