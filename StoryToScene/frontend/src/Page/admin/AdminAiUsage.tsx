import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, BarChart3, Coins, DollarSign, LoaderCircle, Receipt, TrendingUp } from 'lucide-react'
import {
  aiAdminKeys,
  fetchAdminCreditTransactions,
  fetchAiUsageAnalytics,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { formatDate, formatNumber, formatPrice } from '@/features/admin/lib/plan-format'
import { cn } from '@/lib/utils'

/** Quản trị – Đối soát giao dịch Credit, chi phí Provider & nhật ký lỗi AI (/admin/ai/usage). */
function AdminAiUsage() {
  const [tab, setTab] = useState<'usage' | 'credits'>('usage')
  const [taskType, setTaskType] = useState('')
  const [status, setStatus] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)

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

  const summary = usageQuery.data?.summary
  const recentErrors = usageQuery.data?.recent_errors ?? []

  return (
    <AdminPage
      title="Theo dõi Giao dịch Credit & Chi phí AI"
      description="Đối soát tổng Credit người dùng đã tiêu, giá vốn đã trả cho từng nhà cung cấp và danh sách lỗi gần nhất."
    >
      <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Card className="p-4">
          <div className="flex items-center justify-between text-xs text-admin-muted">
            <span>Tổng Credit đã trừ</span>
            <Coins className="size-4 text-emerald-600" />
          </div>
          <p className="mt-2 text-2xl font-bold text-admin-fg tabular-nums">
            {formatNumber(summary?.total_credits_charged ?? 0)}
          </p>
          <p className="mt-1 text-xs text-admin-muted">
            Quy đổi: {formatPrice(summary?.total_credits_value_vnd ?? 0)} ({summary?.credit_face_value_vnd ?? 10}đ/Credit)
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
          <p className="mt-1 text-xs text-admin-muted">Không trừ Credit user khi lỗi</p>
        </Card>
      </div>

      {recentErrors.length > 0 && (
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
        <div className="flex gap-2">
          <Button variant={tab === 'usage' ? 'primary' : 'secondary'} size="sm" onClick={() => { setTab('usage'); setPage(1) }}>
            <BarChart3 className="size-4" />
            Nhật ký gọi AI
          </Button>
          <Button variant={tab === 'credits' ? 'primary' : 'secondary'} size="sm" onClick={() => { setTab('credits'); setPage(1) }}>
            <Receipt className="size-4" />
            Sổ cái giao dịch Credit
          </Button>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <input
            type="text"
            value={q}
            onChange={(e) => { setQ(e.target.value); setPage(1) }}
            placeholder="Tìm email / tên user..."
            className="rounded-lg border border-admin-border bg-white px-3 py-1.5 text-xs"
          />
          <select
            value={taskType}
            onChange={(e) => { setTaskType(e.target.value); setPage(1) }}
            className="rounded-lg border border-admin-border bg-white px-2.5 py-1.5 text-xs"
          >
            <option value="">Tất cả tác vụ</option>
            <option value="chat">chat</option>
            <option value="portrait">portrait</option>
            <option value="frame">frame</option>
            <option value="tts">tts</option>
            <option value="video">video</option>
            <option value="export">export</option>
          </select>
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

      {tab === 'usage' ? (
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
                    <th className="px-4 py-3 text-right">Credit khách</th>
                    <th className="px-4 py-3 text-right">Giá vốn</th>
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
                        {item.credits_charged} Credit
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
              Đang tải sổ cái Credit...
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-admin-border bg-slate-50/70 uppercase text-admin-muted">
                    <th className="px-4 py-3">Thời gian</th>
                    <th className="px-4 py-3">Người dùng</th>
                    <th className="px-4 py-3">Loại / Tác vụ</th>
                    <th className="px-4 py-3 text-right">Biến động Plan</th>
                    <th className="px-4 py-3 text-right">Biến động Mua lẻ</th>
                    <th className="px-4 py-3 text-right">Giá vốn đối soát</th>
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
    </AdminPage>
  )
}

export default AdminAiUsage
