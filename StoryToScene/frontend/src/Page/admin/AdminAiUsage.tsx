import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  BarChart3,
  CheckCircle2,
  Coins,
  DollarSign,
  Eye,
  LoaderCircle,
  Lock,
  Receipt,
  RefreshCw,
  RotateCcw,
  ShieldCheck,
  TrendingUp,
  X,
} from 'lucide-react'
import { toast } from 'sonner'
import {
  aiAdminKeys,
  fetchAdminAiReservations,
  fetchAdminCreditTransactions,
  fetchAiUsageAnalytics,
  reconcileAdminReservations,
  releaseAdminReservation,
  type AdminAiReservationItem,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { formatDate, formatNumber, formatPrice } from '@/features/admin/lib/plan-format'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

type UsageTab = 'reservations' | 'usage' | 'credits'

const RESERVATION_STATUS_BADGE: Record<string, { label: string; cls: string }> = {
  holding: { label: 'Đang giữ cọc', cls: 'bg-amber-500/15 text-amber-700' },
  committed: { label: 'Đã chốt trừ', cls: 'bg-emerald-500/15 text-emerald-700' },
  released: { label: 'Đã hoàn cọc', cls: 'bg-sky-500/15 text-sky-700' },
}

const TASK_LABELS: Record<string, string> = {
  video: 'Stage 8a · Tạo Video',
  export: 'Stage 8b · Export',
  frame: 'Stage 6 · Khung hình',
  tts: 'Stage 7 · Lồng tiếng',
  portrait: 'Stage 4 · Nhân vật',
  chat: 'Chat Gemini',
}

/** Quản trị – Đối soát Giữ cọc / Trừ điểm Video, chi phí Provider & sổ cái Credit (/admin/ai/usage & /admin/transactions). */
function AdminAiUsage({ defaultTab = 'reservations' }: { defaultTab?: UsageTab }) {
  const queryClient = useQueryClient()
  const [tab, setTab] = useState<UsageTab>(defaultTab)
  const [taskType, setTaskType] = useState(defaultTab === 'reservations' ? 'video' : '')
  const [status, setStatus] = useState('')
  const [resStatus, setResStatus] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [inspectItem, setInspectItem] = useState<AdminAiReservationItem | null>(null)

  const usageQuery = useQuery({
    queryKey: aiAdminKeys.usage({ taskType, status, dateFrom, dateTo, q, page }),
    queryFn: () =>
      fetchAiUsageAnalytics({
        task_type: taskType || undefined,
        status: status || undefined,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
        q: q || undefined,
        page,
      }),
  })

  const reservationsQuery = useQuery({
    queryKey: aiAdminKeys.reservations({ resStatus, taskType, q, page }),
    queryFn: () =>
      fetchAdminAiReservations({
        status: resStatus || undefined,
        task_type: taskType || undefined,
        q: q || undefined,
        page,
      }),
    enabled: tab === 'reservations',
  })

  const txQuery = useQuery({
    queryKey: aiAdminKeys.transactions({ taskType, q, page }),
    queryFn: () =>
      fetchAdminCreditTransactions({
        task_type: taskType || undefined,
        q: q || undefined,
        page,
      }),
    enabled: tab === 'credits',
  })

  const invalidateAll = () => {
    queryClient.invalidateQueries({ queryKey: ['admin', 'ai', 'reservations'] })
    queryClient.invalidateQueries({ queryKey: ['admin', 'ai', 'usage'] })
    queryClient.invalidateQueries({ queryKey: ['admin', 'credits', 'transactions'] })
  }

  const releaseMutation = useMutation({
    mutationFn: (id: string) => releaseAdminReservation(id),
    onSuccess: (res) => {
      invalidateAll()
      setInspectItem(null)
      toast.success(res.message)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không thể hoàn cọc.')),
  })

  const reconcileMutation = useMutation({
    mutationFn: reconcileAdminReservations,
    onSuccess: (res) => {
      invalidateAll()
      toast.success(res.message)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không thể thu hồi cọc quá hạn.')),
  })

  const summary = usageQuery.data?.summary
  const resSummary = reservationsQuery.data?.summary
  const recentErrors = usageQuery.data?.recent_errors ?? []

  return (
    <AdminPage
      title="Quản lý Giữ cọc, Trừ Điểm Video & Chi phí AI"
      description="Theo dõi đầy đủ 3 bước trên mỗi tác vụ AI: Điểm sáng tạo đang tạm giữ (HOLD) → Chi phí trừ ngân sách Nhà cung cấp → Điểm thực trừ ví User (COMMIT) hoặc hoàn trả (RELEASE)."
      actions={
        tab === 'reservations' ? (
          <Button
            variant="secondary"
            size="sm"
            disabled={reconcileMutation.isPending}
            onClick={() => reconcileMutation.mutate()}
          >
            {reconcileMutation.isPending ? <LoaderCircle className="size-4 animate-spin" /> : <RefreshCw className="size-4" />}
            Thu hồi cọc quá hạn
            {(resSummary?.expired_holding_count ?? 0) > 0 && (
              <span className="ml-1 rounded-full bg-amber-500/20 px-1.5 py-0.5 text-[11px] font-bold text-amber-700">
                {resSummary?.expired_holding_count}
              </span>
            )}
          </Button>
        ) : undefined
      }
    >
      {tab === 'reservations' ? (
        <>
          <div className="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card className="p-4">
              <div className="flex items-center justify-between text-xs text-admin-muted">
                <span>Đang tạm giữ chờ tạo (HOLD)</span>
                <Lock className="size-4 text-amber-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-amber-600 tabular-nums">
                {formatNumber(resSummary?.holding_credits ?? 0)} Điểm
              </p>
              <p className="mt-1 text-xs text-admin-muted">
                {formatNumber(resSummary?.holding_count ?? 0)} phiếu đang giữ · Riêng Video: {formatNumber(resSummary?.video_holding_credits ?? 0)} Điểm
              </p>
            </Card>

            <Card className="p-4">
              <div className="flex items-center justify-between text-xs text-admin-muted">
                <span>Đã trừ User khi thành công</span>
                <CheckCircle2 className="size-4 text-emerald-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-emerald-600 tabular-nums">
                {formatNumber(resSummary?.committed_credits ?? 0)} Điểm
              </p>
              <p className="mt-1 text-xs text-admin-muted">
                Riêng tạo Video thành công: {formatNumber(resSummary?.video_committed_credits ?? 0)} Điểm
              </p>
            </Card>

            <Card className="p-4">
              <div className="flex items-center justify-between text-xs text-admin-muted">
                <span>Đã hoàn lại User (Lỗi / Quá hạn)</span>
                <RotateCcw className="size-4 text-sky-600" />
              </div>
              <p className="mt-2 text-2xl font-bold text-sky-600 tabular-nums">
                {formatNumber(resSummary?.released_credits ?? 0)} Điểm
              </p>
              <p className="mt-1 text-xs text-admin-muted">Hoàn về đúng ngăn gói / mua lẻ ban đầu</p>
            </Card>

            <Card className="p-4">
              <div className="flex items-center justify-between text-xs text-admin-muted">
                <span>Tổng đã trừ ở Nhà cung cấp</span>
                <DollarSign className="size-4 text-slate-700" />
              </div>
              <p className="mt-2 text-2xl font-bold text-admin-fg tabular-nums">
                {formatPrice(resSummary?.total_provider_cost_vnd ?? 0)}
              </p>
              <p className="mt-1 text-xs text-admin-muted">Model free nhà cung cấp ghi nhận 0đ</p>
            </Card>
          </div>

          {(resSummary?.providers ?? []).length > 0 && (
            <Card className="mb-5 p-4">
              <div className="mb-2.5 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-admin-muted">
                <ShieldCheck className="size-4 text-emerald-600" />
                Ngân sách đã trừ theo từng Nhà cung cấp AI
              </div>
              <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4 xl:grid-cols-7">
                {(resSummary?.providers ?? []).map((p) => (
                  <div key={p.id} className="rounded-lg border border-admin-border bg-slate-50/70 px-3 py-2 text-xs">
                    <div className="font-bold uppercase text-admin-fg">{p.provider_name}</div>
                    <div className="mt-0.5 font-semibold text-emerald-700 tabular-nums">
                      {formatPrice(p.used_budget_vnd)}
                    </div>
                    <div className="text-[11px] text-admin-muted">
                      {p.monthly_budget_vnd !== null ? `/ ${formatPrice(p.monthly_budget_vnd)}` : 'Không giới hạn'}
                    </div>
                  </div>
                ))}
              </div>
            </Card>
          )}
        </>
      ) : (
        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <Card className="p-4">
            <div className="flex items-center justify-between text-xs text-admin-muted">
              <span>Tổng Điểm đã trừ</span>
              <Coins className="size-4 text-emerald-600" />
            </div>
            <p className="mt-2 text-2xl font-bold text-admin-fg tabular-nums">
              {formatNumber(summary?.total_credits_charged ?? 0)}
            </p>
            <p className="mt-1 text-xs text-admin-muted">
              Quy đổi: {formatPrice(summary?.total_credits_value_vnd ?? 0)} ({summary?.credit_face_value_vnd ?? 10}đ/Điểm)
            </p>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs text-admin-muted">
              <span>Chi phí Provider ước tính</span>
              <DollarSign className="size-4 text-sky-600" />
            </div>
            <p className="mt-2 text-2xl font-bold text-admin-fg tabular-nums">
              {formatPrice(summary?.total_provider_cost_vnd ?? 0)}
            </p>
            <p className="mt-1 text-xs text-admin-muted">
              {formatNumber(summary?.success_requests ?? 0)} lượt thành công
            </p>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs text-admin-muted">
              <span>Chênh lệch (Doanh thu − Giá vốn)</span>
              <TrendingUp className="size-4 text-emerald-600" />
            </div>
            <p
              className={cn(
                'mt-2 text-2xl font-bold tabular-nums',
                (summary?.estimated_margin_vnd ?? 0) >= 0 ? 'text-emerald-600' : 'text-rose-600',
              )}
            >
              {formatPrice(summary?.estimated_margin_vnd ?? 0)}
            </p>
            <p className="mt-1 text-xs text-admin-muted">Tổng {formatNumber(summary?.total_requests ?? 0)} lượt gọi AI</p>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs text-admin-muted">
              <span>Số lượt lỗi Provider</span>
              <AlertTriangle className="size-4 text-rose-500" />
            </div>
            <p className="mt-2 text-2xl font-bold text-rose-600 tabular-nums">
              {formatNumber(summary?.failed_requests ?? 0)}
            </p>
            <p className="mt-1 text-xs text-admin-muted">Không trừ Điểm user khi lỗi</p>
          </Card>
        </div>
      )}

      {tab !== 'reservations' && recentErrors.length > 0 && (
        <Card className="mb-6 border-rose-500/30 bg-rose-500/5 p-4">
          <div className="mb-2 flex items-center gap-2 text-sm font-semibold text-rose-700">
            <AlertTriangle className="size-4" />
            Lỗi Provider gần nhất ({recentErrors.length})
          </div>
          <div className="space-y-1.5 text-xs">
            {recentErrors.slice(0, 5).map((err) => (
              <div key={err.id} className="flex flex-wrap items-baseline justify-between gap-2 rounded-md bg-white/80 px-3 py-1.5">
                <span className="font-semibold uppercase text-slate-800">
                  {err.provider_name ?? 'provider'} · {err.task_type}
                </span>
                <span className="flex-1 text-rose-700">{err.error_message}</span>
                <span className="text-slate-400">{err.created_at ? formatDate(err.created_at) : ''}</span>
              </div>
            ))}
          </div>
        </Card>
      )}

      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap gap-2">
          <Button
            variant={tab === 'reservations' ? 'primary' : 'secondary'}
            size="sm"
            onClick={() => { setTab('reservations'); setPage(1) }}
          >
            <Lock className="size-4" />
            Giữ cọc & Trừ điểm Video
          </Button>
          <Button
            variant={tab === 'usage' ? 'primary' : 'secondary'}
            size="sm"
            onClick={() => { setTab('usage'); setPage(1) }}
          >
            <BarChart3 className="size-4" />
            Nhật ký gọi AI
          </Button>
          <Button
            variant={tab === 'credits' ? 'primary' : 'secondary'}
            size="sm"
            onClick={() => { setTab('credits'); setPage(1) }}
          >
            <Receipt className="size-4" />
            Sổ cái giao dịch Điểm
          </Button>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <input
            type="text"
            value={q}
            onChange={(e) => { setQ(e.target.value); setPage(1) }}
            placeholder="Tìm email / tên / dự án / job..."
            className="rounded-lg border border-admin-border bg-white px-3 py-1.5 text-xs"
          />
          <select
            value={taskType}
            onChange={(e) => { setTaskType(e.target.value); setPage(1) }}
            className="rounded-lg border border-admin-border bg-white px-2.5 py-1.5 text-xs"
          >
            <option value="">Tất cả tác vụ</option>
            <option value="video">Stage 8a · Video</option>
            <option value="export">Stage 8b · Export</option>
            <option value="frame">Stage 6 · Khung hình</option>
            <option value="tts">Stage 7 · Lồng tiếng</option>
            <option value="portrait">Stage 4 · Nhân vật</option>
            {tab !== 'reservations' && <option value="chat">Chat Gemini</option>}
          </select>
          {tab === 'reservations' && (
            <select
              value={resStatus}
              onChange={(e) => { setResStatus(e.target.value); setPage(1) }}
              className="rounded-lg border border-admin-border bg-white px-2.5 py-1.5 text-xs"
            >
              <option value="">Mọi trạng thái giữ cọc</option>
              <option value="holding">Đang giữ (holding)</option>
              <option value="committed">Đã chốt trừ (committed)</option>
              <option value="released">Đã hoàn cọc (released)</option>
            </select>
          )}
          {tab === 'usage' && (
            <>
              <select
                value={status}
                onChange={(e) => { setStatus(e.target.value); setPage(1) }}
                className="rounded-lg border border-admin-border bg-white px-2.5 py-1.5 text-xs"
              >
                <option value="">Mọi trạng thái</option>
                <option value="success">Thành công</option>
                <option value="failed">Lỗi</option>
              </select>
              <input
                type="date"
                value={dateFrom}
                onChange={(e) => { setDateFrom(e.target.value); setPage(1) }}
                className="rounded-lg border border-admin-border bg-white px-2 py-1.5 text-xs"
              />
              <input
                type="date"
                value={dateTo}
                onChange={(e) => { setDateTo(e.target.value); setPage(1) }}
                className="rounded-lg border border-admin-border bg-white px-2 py-1.5 text-xs"
              />
            </>
          )}
        </div>
      </div>

      {tab === 'reservations' ? (
        <Card className="overflow-hidden">
          {reservationsQuery.isPending ? (
            <div className="flex items-center gap-2 p-8 text-sm text-admin-muted">
              <LoaderCircle className="size-4 animate-spin" />
              Đang tải dữ liệu giữ cọc & trừ điểm AI...
            </div>
          ) : (reservationsQuery.data?.reservations ?? []).length === 0 ? (
            <div className="p-8 text-center text-sm text-admin-muted">
              Chưa có phiếu giữ cọc AI nào khớp bộ lọc.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-admin-border bg-slate-50/70 uppercase text-admin-muted">
                    <th className="px-4 py-3">Thời gian & Job</th>
                    <th className="px-4 py-3">User & Số dư ví</th>
                    <th className="px-4 py-3">Model / Nhà cung cấp</th>
                    <th className="px-4 py-3 text-right">1. Giữ khi tạo (HOLD)</th>
                    <th className="px-4 py-3 text-right">2. Trừ Nhà cung cấp</th>
                    <th className="px-4 py-3 text-right">3. Trừ / Hoàn User</th>
                    <th className="px-4 py-3 text-right">Thao tác</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-admin-border">
                  {(reservationsQuery.data?.reservations ?? []).map((item) => {
                    const badge = RESERVATION_STATUS_BADGE[item.status] ?? RESERVATION_STATUS_BADGE.holding
                    return (
                      <tr key={item.id} className="hover:bg-slate-50/50">
                        <td className="px-4 py-3 align-top">
                          <div className="font-medium text-admin-fg">
                            {item.task_type ? TASK_LABELS[item.task_type] ?? item.task_type : item.job_type ?? 'AI Job'}
                          </div>
                          <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                            <span className={cn('rounded-full px-2 py-0.5 text-[11px] font-semibold', badge.cls)}>
                              {badge.label}
                            </span>
                            {item.job_status && (
                              <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600">
                                {item.job_status}
                              </span>
                            )}
                            {item.is_expired && (
                              <span className="rounded bg-rose-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                Quá hạn giữ
                              </span>
                            )}
                          </div>
                          <div className="mt-1 text-[11px] text-admin-muted">
                            {item.created_at ? formatDate(item.created_at) : ''}
                            {item.project ? ` · ${item.project.title}` : ''}
                          </div>
                        </td>
                        <td className="px-4 py-3 align-top">
                          <div className="font-medium text-admin-fg">{item.user?.full_name ?? '—'}</div>
                          <div className="text-admin-muted">{item.user?.email}</div>
                          {item.wallet && (
                            <div className="mt-1 text-[11px] text-slate-600 tabular-nums">
                              Ví còn: <strong>{formatNumber(item.wallet.available_credits)}</strong>
                              {item.wallet.held_total > 0 && ` (Đang giữ ${formatNumber(item.wallet.held_total)})`}
                            </div>
                          )}
                        </td>
                        <td className="px-4 py-3 align-top">
                          <div className="font-semibold text-admin-fg">
                            {item.model?.display_name ?? item.model?.model_code ?? '—'}
                          </div>
                          <div className="font-mono text-[11px] text-admin-muted">
                            {item.provider?.provider_name?.toUpperCase() ?? '—'}
                            {item.model ? ` · ${item.model.credits_per_unit} Điểm/${item.model.pricing_unit}` : ''}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right align-top tabular-nums">
                          <div className="font-bold text-amber-700">
                            {formatNumber(item.held_initial_credits)} Điểm
                          </div>
                          <div className="text-[11px] text-admin-muted">
                            Gói {formatNumber(item.held_initial_plan)} · Lẻ {formatNumber(item.held_initial_purchased)}
                          </div>
                          {item.status === 'holding' && (
                            <div className="text-[11px] font-semibold text-amber-600">
                              Còn giữ: {formatNumber(item.held_remaining_credits)}
                            </div>
                          )}
                        </td>
                        <td className="px-4 py-3 text-right align-top tabular-nums">
                          <div className="font-semibold text-admin-fg">
                            {formatPrice(item.provider_cost_vnd)}
                          </div>
                          {item.provider && (
                            <div className="text-[11px] text-admin-muted">
                              Đã dùng: {formatPrice(item.provider.used_budget_vnd)}
                            </div>
                          )}
                        </td>
                        <td className="px-4 py-3 text-right align-top tabular-nums">
                          {item.user_charged_credits > 0 && (
                            <div className="font-bold text-emerald-700">
                              −{formatNumber(item.user_charged_credits)} Điểm (Thành công)
                            </div>
                          )}
                          {item.user_refunded_credits > 0 && (
                            <div className="font-semibold text-sky-700">
                              +{formatNumber(item.user_refunded_credits)} Điểm (Hoàn cọc)
                            </div>
                          )}
                          {item.user_charged_credits === 0 && item.user_refunded_credits === 0 && (
                            <span className="text-admin-muted">
                              {item.status === 'holding' ? 'Đang chờ job...' : '0 Điểm'}
                            </span>
                          )}
                        </td>
                        <td className="px-4 py-3 text-right align-top">
                          <div className="flex items-center justify-end gap-1">
                            <Button
                              size="sm"
                              variant="ghost"
                              onClick={() => setInspectItem(item)}
                              title="Xem chi tiết chuỗi HOLD -> Provider -> COMMIT"
                            >
                              <Eye className="size-3.5" />
                            </Button>
                            {item.status === 'holding' && (
                              <Button
                                size="sm"
                                variant="danger"
                                disabled={releaseMutation.isPending}
                                onClick={() => releaseMutation.mutate(item.id)}
                                title="Hoàn trả toàn bộ Điểm đang tạm giữ về ví user"
                              >
                                Hoàn cọc
                              </Button>
                            )}
                          </div>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      ) : tab === 'usage' ? (
        <Card className="overflow-hidden">
          {usageQuery.isPending ? (
            <div className="flex items-center gap-2 p-8 text-sm text-admin-muted">
              <LoaderCircle className="size-4 animate-spin" />
              Đang tải nhật ký sử dụng AI...
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-admin-border bg-slate-50/70 uppercase text-admin-muted">
                    <th className="px-4 py-3">Thời gian</th>
                    <th className="px-4 py-3">Người dùng</th>
                    <th className="px-4 py-3">Tác vụ / Model</th>
                    <th className="px-4 py-3 text-right">Điểm thu khách</th>
                    <th className="px-4 py-3 text-right">Giá vốn NCC</th>
                    <th className="px-4 py-3">Trạng thái</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-admin-border">
                  {(usageQuery.data?.logs ?? []).map((item) => (
                    <tr key={item.id}>
                      <td className="px-4 py-2.5 whitespace-nowrap text-admin-muted">
                        {item.created_at ? formatDate(item.created_at) : ''}
                      </td>
                      <td className="px-4 py-2.5">
                        <div className="font-medium text-admin-fg">{item.user?.full_name ?? 'Hệ thống'}</div>
                        <div className="text-admin-muted">{item.user?.email}</div>
                      </td>
                      <td className="px-4 py-2.5">
                        <span className="font-semibold text-admin-fg">{item.task_type}</span> ·{' '}
                        <span className="text-admin-muted">{item.model_display_name ?? item.model_code ?? item.provider_name}</span>
                      </td>
                      <td className="px-4 py-2.5 text-right font-semibold text-emerald-700 tabular-nums">
                        {item.credits_charged} Điểm
                      </td>
                      <td className="px-4 py-2.5 text-right tabular-nums text-admin-fg">
                        {formatPrice(item.provider_cost_vnd)}
                      </td>
                      <td className="px-4 py-2.5">
                        {item.status === 'success' ? (
                          <span className="rounded-full bg-emerald-500/15 px-2 py-0.5 font-semibold text-emerald-700">OK</span>
                        ) : (
                          <span className="rounded-full bg-rose-500/15 px-2 py-0.5 font-semibold text-rose-700" title={item.error_message ?? ''}>
                            Lỗi
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      ) : (
        <Card className="overflow-hidden">
          {txQuery.isPending ? (
            <div className="flex items-center gap-2 p-8 text-sm text-admin-muted">
              <LoaderCircle className="size-4 animate-spin" />
              Đang tải sổ cái Điểm sáng tạo...
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-admin-border bg-slate-50/70 uppercase text-admin-muted">
                    <th className="px-4 py-3">Thời gian</th>
                    <th className="px-4 py-3">Người dùng</th>
                    <th className="px-4 py-3">Loại / Tác vụ</th>
                    <th className="px-4 py-3 text-right">Biến động Gói</th>
                    <th className="px-4 py-3 text-right">Biến động Mua lẻ</th>
                    <th className="px-4 py-3 text-right">Giá vốn NCC</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-admin-border">
                  {(txQuery.data?.data ?? []).map((tx) => (
                    <tr key={tx.id}>
                      <td className="px-4 py-2.5 whitespace-nowrap text-admin-muted">
                        {tx.created_at ? formatDate(tx.created_at) : ''}
                      </td>
                      <td className="px-4 py-2.5">
                        <div className="font-medium text-admin-fg">{tx.user?.full_name ?? '—'}</div>
                        <div className="text-admin-muted">{tx.user?.email}</div>
                      </td>
                      <td className="px-4 py-2.5">
                        <span className="font-semibold text-admin-fg">{tx.type}</span>
                        {tx.task_type && <span className="ml-1.5 text-admin-muted">({tx.task_type})</span>}
                      </td>
                      <td className="px-4 py-2.5 text-right tabular-nums">
                        {tx.plan_credits_change > 0 ? `+${tx.plan_credits_change}` : tx.plan_credits_change} →{' '}
                        <strong>{tx.plan_credits_after}</strong>
                      </td>
                      <td className="px-4 py-2.5 text-right tabular-nums">
                        {tx.usable_credits_change > 0 ? `+${tx.usable_credits_change}` : tx.usable_credits_change} →{' '}
                        <strong>{tx.usable_credits_after}</strong>
                      </td>
                      <td className="px-4 py-2.5 text-right tabular-nums text-admin-fg">
                        {tx.provider_cost_vnd > 0 ? formatPrice(tx.provider_cost_vnd) : '—'}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      )}

      {inspectItem && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-2xl rounded-2xl border border-admin-border bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between border-b border-slate-200 pb-3">
              <div>
                <h2 className="text-base font-bold text-slate-900">
                  Chi tiết Giữ cọc & Trừ điểm ({inspectItem.model?.display_name ?? inspectItem.job_type})
                </h2>
                <p className="mt-0.5 font-mono text-xs text-slate-500">
                  Reservation: {inspectItem.id} {inspectItem.ai_job_id ? `· Job: ${inspectItem.ai_job_id}` : ''}
                </p>
              </div>
              <button
                type="button"
                aria-label="Đóng hộp thoại chi tiết"
                onClick={() => setInspectItem(null)}
                className="rounded-lg p-1 text-slate-400 hover:text-slate-700"
              >
                <X className="size-5" />
              </button>
            </div>

            <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
              <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-xs">
                <div className="font-semibold text-amber-800">1. Tạm giữ khi tạo (HOLD)</div>
                <div className="mt-1 text-lg font-bold text-amber-700 tabular-nums">
                  {formatNumber(inspectItem.held_initial_credits)} Điểm
                </div>
                <div className="text-amber-700/80">
                  Gói: {formatNumber(inspectItem.held_initial_plan)} · Lẻ: {formatNumber(inspectItem.held_initial_purchased)}
                </div>
              </div>
              <div className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                <div className="font-semibold text-slate-700">2. Trừ Nhà cung cấp</div>
                <div className="mt-1 text-lg font-bold text-slate-900 tabular-nums">
                  {formatPrice(inspectItem.provider_cost_vnd)}
                </div>
                <div className="text-slate-500">
                  Provider: {inspectItem.provider?.provider_name?.toUpperCase() ?? '—'}
                </div>
              </div>
              <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 text-xs">
                <div className="font-semibold text-emerald-800">3. Thực trừ / Hoàn User</div>
                <div className="mt-1 text-lg font-bold text-emerald-700 tabular-nums">
                  −{formatNumber(inspectItem.user_charged_credits)} / +{formatNumber(inspectItem.user_refunded_credits)} Điểm
                </div>
                <div className="text-emerald-700/80">Trạng thái: {inspectItem.status}</div>
              </div>
            </div>

            {inspectItem.job_error && (
              <div className="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                <strong>Lỗi Job:</strong> {inspectItem.job_error}
              </div>
            )}

            <div className="mt-4 max-h-64 overflow-y-auto rounded-xl border border-slate-200">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-slate-200 bg-slate-50 text-[11px] uppercase text-slate-500">
                    <th className="px-3 py-2">Thời điểm</th>
                    <th className="px-3 py-2">Bước</th>
                    <th className="px-3 py-2">Chi tiết</th>
                    <th className="px-3 py-2 text-right">Giá vốn NCC</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {inspectItem.timeline.length === 0 ? (
                    <tr>
                      <td colSpan={4} className="px-3 py-4 text-center text-slate-400">
                        Chưa có sự kiện ghi sổ nào.
                      </td>
                    </tr>
                  ) : (
                    inspectItem.timeline.map((ev, idx) => (
                      <tr key={idx}>
                        <td className="px-3 py-2 whitespace-nowrap text-slate-500">
                          {ev.created_at ? formatDate(ev.created_at) : '—'}
                        </td>
                        <td className="px-3 py-2 font-semibold text-slate-800">{ev.type}</td>
                        <td className="px-3 py-2 text-slate-600">
                          {ev.source === 'ledger'
                            ? `Gói: ${ev.plan_delta ?? 0}, Lẻ: ${ev.usable_delta ?? 0}, Giữ(Gói/Lẻ): ${ev.held_plan_delta ?? 0}/${ev.held_usable_delta ?? 0}`
                            : ev.error_message
                              ? `Lỗi (${ev.provider_name}): ${ev.error_message}`
                              : `Thành công (${ev.provider_name} · ${ev.model_code ?? ''}): thu ${ev.credits_charged ?? 0} Điểm`}
                        </td>
                        <td className="px-3 py-2 text-right tabular-nums text-slate-800">
                          {formatPrice(ev.provider_cost_vnd)}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>

            <div className="mt-4 flex justify-end gap-2">
              {inspectItem.status === 'holding' && (
                <Button
                  variant="danger"
                  disabled={releaseMutation.isPending}
                  onClick={() => releaseMutation.mutate(inspectItem.id)}
                >
                  Hoàn cọc thủ công về ví User
                </Button>
              )}
              <Button variant="secondary" onClick={() => setInspectItem(null)}>
                Đóng
              </Button>
            </div>
          </div>
        </div>
      )}
    </AdminPage>
  )
}

export default AdminAiUsage
