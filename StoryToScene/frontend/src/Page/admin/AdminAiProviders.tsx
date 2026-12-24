import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertCircle, CheckCircle2, LoaderCircle, Plug, Power, RotateCcw, Save, ShieldAlert } from 'lucide-react'
import { toast } from 'sonner'
import {
  aiAdminKeys,
  fetchAiProviders,
  resetAiProviderBudget,
  toggleAiProvider,
  updateAiProvider,
  type AdminAiProvider,
  type AiProviderHealthStatus,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { formatPrice } from '@/features/admin/lib/plan-format'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

const HEALTH_STYLE: Record<AiProviderHealthStatus, { label: string; badge: string }> = {
  ok: { label: 'Sẵn sàng', badge: 'bg-emerald-500/15 text-emerald-700 border-emerald-500/30' },
  low_credit: { label: 'Hết hạn mức', badge: 'bg-amber-500/15 text-amber-700 border-amber-500/30' },
  error: { label: 'Đang lỗi API', badge: 'bg-rose-500/15 text-rose-700 border-rose-500/30' },
  disabled: { label: 'Đã tắt', badge: 'bg-slate-500/15 text-slate-600 border-slate-500/30' },
}

function ProviderCard({ provider }: { provider: AdminAiProvider }) {
  const queryClient = useQueryClient()
  const [budget, setBudget] = useState(provider.monthly_budget_vnd !== null ? String(provider.monthly_budget_vnd) : '')
  const [thresholdPct, setThresholdPct] = useState(String(Math.round((provider.alert_threshold_pct ?? 0.8) * 100)))

  const invalidate = () => queryClient.invalidateQueries({ queryKey: aiAdminKeys.providers })

  const toggleMutation = useMutation({
    mutationFn: () => toggleAiProvider(provider.id, !provider.is_active),
    onSuccess: (saved) => {
      invalidate()
      toast.success(saved.is_active ? `Đã bật ${saved.provider_name}` : `Đã tắt ${saved.provider_name}`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không đổi được trạng thái provider.')),
  })

  const saveBudgetMutation = useMutation({
    mutationFn: () =>
      updateAiProvider(provider.id, {
        monthly_budget_vnd: budget.trim() === '' ? null : Math.max(0, Number(budget) || 0),
        alert_threshold_pct: Math.max(0.1, Math.min(1, (Number(thresholdPct) || 80) / 100)),
        health_status: provider.is_active && provider.health_status === 'error' ? 'ok' : undefined,
      }),
    onSuccess: () => {
      invalidate()
      toast.success(`Đã cập nhật ngân sách tháng cho ${provider.provider_name}.`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không lưu được ngân sách.')),
  })

  const resetMutation = useMutation({
    mutationFn: () => resetAiProviderBudget(provider.id),
    onSuccess: () => {
      invalidate()
      toast.success(`Đã reset chi tiêu tháng cho ${provider.provider_name} về 0đ.`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không reset được ngân sách.')),
  })

  const health = HEALTH_STYLE[provider.health_status] ?? HEALTH_STYLE.ok
  const hasBudget = provider.monthly_budget_vnd !== null && provider.monthly_budget_vnd > 0

  return (
    <Card className="flex flex-col justify-between gap-4 p-5">
      <div className="space-y-3">
        <div className="flex items-start justify-between gap-3">
          <div className="flex items-center gap-2.5">
            <span className="grid size-10 place-items-center rounded-xl bg-emerald-500/10 text-emerald-600">
              <Plug className="size-5" />
            </span>
            <div>
              <h3 className="text-base font-bold uppercase tracking-wide text-admin-fg">{provider.provider_name}</h3>
              <p className="text-xs text-admin-muted">{provider.models_count} model đang liên kết</p>
            </div>
          </div>
          <span className={cn('inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold', health.badge)}>
            {health.label}
          </span>
        </div>

        <div className="space-y-1.5 rounded-lg border border-admin-border bg-admin-bg p-3">
          <div className="flex items-center justify-between text-xs">
            <span className="text-admin-muted">Chi tiêu tháng (chủ dự án)</span>
            <span className="font-semibold text-admin-fg tabular-nums">
              {formatPrice(provider.used_budget_vnd)} /{' '}
              {hasBudget ? formatPrice(provider.monthly_budget_vnd!) : 'Không giới hạn'}
            </span>
          </div>
          {hasBudget && (
            <div className="h-2 w-full overflow-hidden rounded-full bg-slate-200">
              <div
                className={cn(
                  'h-full transition-all',
                  provider.usage_percent >= 100
                    ? 'bg-rose-500'
                    : provider.usage_percent >= (provider.alert_threshold_pct ?? 0.8) * 100
                      ? 'bg-amber-500'
                      : 'bg-emerald-500',
                )}
                style={{ width: `${Math.min(100, provider.usage_percent)}%` }}
              />
            </div>
          )}
          {hasBudget && (
            <p className="text-[11px] text-admin-muted">
              Còn lại: <strong>{formatPrice(provider.remaining_budget_vnd ?? 0)}</strong> ({provider.usage_percent}% đã dùng)
            </p>
          )}
        </div>

        {provider.last_error_message && (
          <div className="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 p-2.5 text-xs text-rose-700">
            <AlertCircle className="mt-0.5 size-4 shrink-0" />
            <span className="line-clamp-3 break-words">{provider.last_error_message}</span>
          </div>
        )}

        <div className="grid grid-cols-2 gap-2.5 pt-1">
          <div>
            <label className="mb-1 block text-xs font-medium text-admin-muted">Ngân sách tháng (VNĐ)</label>
            <input
              type="number"
              min="0"
              step="10000"
              value={budget}
              onChange={(e) => setBudget(e.target.value)}
              placeholder="Bỏ trống = không giới hạn"
              className="w-full rounded-lg border border-admin-border bg-admin-bg px-2.5 py-1.5 text-xs text-admin-fg focus:border-emerald-500 focus:outline-none"
            />
          </div>
          <div>
            <label className="mb-1 block text-xs font-medium text-admin-muted">Ngưỡng cảnh báo (%)</label>
            <input
              type="number"
              min="10"
              max="100"
              value={thresholdPct}
              onChange={(e) => setThresholdPct(e.target.value)}
              className="w-full rounded-lg border border-admin-border bg-admin-bg px-2.5 py-1.5 text-xs text-admin-fg focus:border-emerald-500 focus:outline-none"
            />
          </div>
        </div>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-admin-border pt-3">
        <div className="flex items-center gap-1.5">
          <Button
            size="sm"
            variant={provider.is_active ? 'secondary' : 'primary'}
            onClick={() => toggleMutation.mutate()}
            disabled={toggleMutation.isPending}
          >
            <Power className="size-3.5" />
            {provider.is_active ? 'Tắt' : 'Bật'}
          </Button>
          <Button
            size="sm"
            variant="ghost"
            onClick={() => resetMutation.mutate()}
            disabled={resetMutation.isPending}
            title="Reset chi tiêu tháng về 0đ"
          >
            <RotateCcw className="size-3.5" />
            Reset
          </Button>
        </div>
        <Button size="sm" onClick={() => saveBudgetMutation.mutate()} disabled={saveBudgetMutation.isPending}>
          <Save className="size-3.5" />
          Lưu hạn mức
        </Button>
      </div>
    </Card>
  )
}

/** Quản trị – Nhà cung cấp AI & Hạn mức chủ dự án (/admin/ai/providers). */
function AdminAiProviders() {
  const query = useQuery({
    queryKey: aiAdminKeys.providers,
    queryFn: fetchAiProviders,
  })

  const providers = query.data ?? []
  const errorCount = providers.filter((p) => p.health_status === 'error' || p.health_status === 'low_credit').length

  return (
    <AdminPage
      title="Nhà cung cấp AI & Hạn mức Chủ dự án"
      description="Theo dõi ngân sách API theo tháng của từng provider, nhận diện lỗi / cạn tiền và bật tắt nhanh tức thì."
      actions={
        errorCount > 0 ? (
          <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-500/30 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-700">
            <ShieldAlert className="size-3.5" />
            {errorCount} provider cần chú ý
          </span>
        ) : (
          <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-700">
            <CheckCircle2 className="size-3.5" />
            Tất cả provider ổn định
          </span>
        )
      }
    >
      {query.isPending ? (
        <div className="flex items-center gap-2 py-12 text-sm text-admin-muted">
          <LoaderCircle className="size-4 animate-spin" />
          Đang tải danh sách nhà cung cấp AI...
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {providers.map((provider) => (
            <ProviderCard key={`${provider.id}-${provider.used_budget_vnd}-${provider.is_active}`} provider={provider} />
          ))}
        </div>
      )}
    </AdminPage>
  )
}

export default AdminAiProviders
