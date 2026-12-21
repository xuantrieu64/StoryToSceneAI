import { useState, type FormEvent } from 'react'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle,
  CheckCircle2,
  Code2,
  CreditCard,
  ReceiptText,
  RefreshCw,
  RotateCcw,
  Webhook,
} from 'lucide-react'
import { toast } from 'sonner'
import {
  adminSubscriptionKeys,
  fetchAdminSubscriptions,
  fetchAdminSubscriptionStats,
  fetchAdminWebhookLogs,
  manualActivateAdminSubscription,
  refundAdminSubscription,
  type AdminSubscriptionOrder,
  type AdminSubscriptionStatus,
  type AdminWebhookLog,
} from '@/features/admin/api/subscriptions-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from '@/features/admin/components/plans/AdminDialog'
import { Badge, Button, Card, EmptyState, ErrorState, Pagination, SearchInput, Skeleton } from '@/features/admin/components/ui'
import { formatDate, formatDateTime, formatNumber, useT } from '@/i18n'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

type ActiveTab = 'orders' | 'webhooks'

const ORDER_STATUS_TONES: Record<AdminSubscriptionStatus, 'success' | 'warning' | 'danger' | 'neutral' | 'primary'> = {
  paid: 'success',
  pending: 'warning',
  underpaid: 'danger',
  manual_review: 'warning',
  expired: 'neutral',
  cancelled: 'neutral',
  refunded: 'primary',
}

const ORDER_FILTER_OPTIONS: readonly ('' | AdminSubscriptionStatus)[] = [
  '',
  'underpaid',
  'manual_review',
  'pending',
  'paid',
  'expired',
  'cancelled',
  'refunded',
]

const WEBHOOK_FILTER_OPTIONS: readonly string[] = [
  '',
  'paid',
  'underpaid',
  'manual_review',
  'ignored_no_order_code',
  'ignored_order_not_found',
  'ignored_missing_account',
  'ignored_account_mismatch',
  'duplicate_ignored',
]

function webhookTone(status: string): 'success' | 'warning' | 'danger' | 'neutral' {
  if (status === 'paid') return 'success'
  if (status === 'underpaid' || status === 'manual_review') return 'warning'
  if (status.startsWith('ignored_')) return 'danger'
  return 'neutral'
}

export default function AdminSubscriptions() {
  const t = useT()
  const s = t.admin.subscriptions
  const queryClient = useQueryClient()

  const [tab, setTab] = useState<ActiveTab>('orders')
  const [orderSearch, setOrderSearch] = useState('')
  const [orderStatus, setOrderStatus] = useState<'' | AdminSubscriptionStatus>('')
  const [orderPage, setOrderPage] = useState(1)

  const [webhookSearch, setWebhookSearch] = useState('')
  const [webhookStatus, setWebhookStatus] = useState('')
  const [webhookPage, setWebhookPage] = useState(1)

  const [activatingOrder, setActivatingOrder] = useState<AdminSubscriptionOrder | null>(null)
  const [txCodeInput, setTxCodeInput] = useState('')
  const [amountInput, setAmountInput] = useState('')
  const [activateReason, setActivateReason] = useState('')

  const [refundingOrder, setRefundingOrder] = useState<AdminSubscriptionOrder | null>(null)
  const [refundReason, setRefundReason] = useState('')
  const [refundRef, setRefundRef] = useState('')

  const [inspectingLog, setInspectingLog] = useState<AdminWebhookLog | null>(null)

  const statsQuery = useQuery({
    queryKey: adminSubscriptionKeys.stats,
    queryFn: fetchAdminSubscriptionStats,
  })

  const ordersQuery = useQuery({
    queryKey: adminSubscriptionKeys.orders({ q: orderSearch, status: orderStatus, page: orderPage }),
    queryFn: () => fetchAdminSubscriptions({ q: orderSearch, status: orderStatus, page: orderPage, per_page: 15 }),
    placeholderData: keepPreviousData,
    enabled: tab === 'orders',
  })

  const webhooksQuery = useQuery({
    queryKey: adminSubscriptionKeys.webhookLogs({ q: webhookSearch, status: webhookStatus, page: webhookPage }),
    queryFn: () => fetchAdminWebhookLogs({ q: webhookSearch, status: webhookStatus, page: webhookPage, per_page: 20 }),
    placeholderData: keepPreviousData,
    enabled: tab === 'webhooks',
  })

  const invalidateAll = () => {
    void queryClient.invalidateQueries({ queryKey: adminSubscriptionKeys.stats })
    void queryClient.invalidateQueries({ queryKey: ['admin', 'subscriptions'] })
    void queryClient.invalidateQueries({ queryKey: ['admin', 'webhook-logs'] })
  }

  const activateMutation = useMutation({
    mutationFn: (vars: { orderId: number; bank_transaction_code: string; reason: string; received_amount?: number }) =>
      manualActivateAdminSubscription(vars.orderId, {
        bank_transaction_code: vars.bank_transaction_code,
        reason: vars.reason,
        received_amount: vars.received_amount,
      }),
    onSuccess: (res) => {
      toast.success(res.message)
      setActivatingOrder(null)
      invalidateAll()
    },
    onError: (err) => {
      toast.error(apiErrorMessage(err) || s.activateDialog.failed)
    },
  })

  const refundMutation = useMutation({
    mutationFn: (vars: { orderId: number; reason: string; refund_reference?: string }) =>
      refundAdminSubscription(vars.orderId, {
        reason: vars.reason,
        refund_reference: vars.refund_reference,
      }),
    onSuccess: (res) => {
      toast.success(res.message)
      setRefundingOrder(null)
      invalidateAll()
    },
    onError: (err) => {
      toast.error(apiErrorMessage(err) || s.refundDialog.failed)
    },
  })

  const openActivateDialog = (order: AdminSubscriptionOrder) => {
    setActivatingOrder(order)
    setTxCodeInput(order.transaction_code ?? '')
    const suggested = Math.max(order.received_amount, order.amount_paid)
    setAmountInput(String(suggested))
    setActivateReason('')
  }

  const openRefundDialog = (order: AdminSubscriptionOrder) => {
    setRefundingOrder(order)
    setRefundReason('')
    setRefundRef('')
  }

  const handleActivateSubmit = (event: FormEvent) => {
    event.preventDefault()
    if (!activatingOrder) return
    const parsedAmount = amountInput.trim() !== '' ? Number(amountInput) : undefined
    activateMutation.mutate({
      orderId: activatingOrder.id,
      bank_transaction_code: txCodeInput.trim(),
      reason: activateReason.trim(),
      received_amount: parsedAmount !== undefined && Number.isFinite(parsedAmount) ? parsedAmount : undefined,
    })
  }

  const handleRefundSubmit = (event: FormEvent) => {
    event.preventDefault()
    if (!refundingOrder) return
    refundMutation.mutate({
      orderId: refundingOrder.id,
      reason: refundReason.trim(),
      refund_reference: refundRef.trim() || undefined,
    })
  }

  const stats = statsQuery.data
  const orders = ordersQuery.data?.data ?? []
  const ordersMeta = ordersQuery.data?.meta
  const webhookLogs = webhooksQuery.data?.data ?? []
  const webhooksMeta = webhooksQuery.data?.meta

  return (
    <AdminPage
      title={s.title}
      description={s.description}
      actions={
        <Button
          variant="secondary"
          size="sm"
          onClick={() => {
            invalidateAll()
            if (tab === 'orders') void ordersQuery.refetch()
            else void webhooksQuery.refetch()
          }}
        >
          <RefreshCw aria-hidden="true" className={cn((ordersQuery.isFetching || webhooksQuery.isFetching) && 'animate-spin')} />
          {s.filters.refresh}
        </Button>
      }
    >
      {/* KPI Cards */}
      <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Card className="p-4">
          <div className="flex items-center justify-between gap-2">
            <span className="text-xs font-medium text-admin-muted">{s.stats.totalOrders}</span>
            <ReceiptText aria-hidden="true" className="size-4 text-slate-400" />
          </div>
          <p className="mt-2 mb-0 text-2xl font-bold text-admin-fg tabular-nums">
            {stats ? formatNumber(stats.total_orders) : '—'}
          </p>
        </Card>

        <Card className="p-4">
          <div className="flex items-center justify-between gap-2">
            <span className="text-xs font-medium text-admin-muted">{s.stats.paidOrders}</span>
            <CheckCircle2 aria-hidden="true" className="size-4 text-green-600" />
          </div>
          <p className="mt-2 mb-0 text-2xl font-bold text-admin-fg tabular-nums">
            {stats ? formatNumber(stats.paid_orders) : '—'}
          </p>
          <p className="mt-1 mb-0 text-xs text-admin-muted tabular-nums">
            {stats ? s.stats.revenue(formatNumber(stats.total_revenue_vnd)) : ''}
          </p>
        </Card>

        <Card className="p-4">
          <div className="flex items-center justify-between gap-2">
            <span className="text-xs font-medium text-admin-muted">{s.stats.attentionOrders}</span>
            <AlertTriangle aria-hidden="true" className="size-4 text-amber-500" />
          </div>
          <p className="mt-2 mb-0 text-2xl font-bold text-amber-600 tabular-nums">
            {stats ? formatNumber(stats.attention_orders) : '—'}
          </p>
          <p className="mt-1 mb-0 text-xs text-admin-muted">{s.stats.attentionHint}</p>
        </Card>

        <Card className="p-4">
          <div className="flex items-center justify-between gap-2">
            <span className="text-xs font-medium text-admin-muted">{s.stats.unmatchedWebhooks}</span>
            <Webhook aria-hidden="true" className="size-4 text-slate-400" />
          </div>
          <p className="mt-2 mb-0 text-2xl font-bold text-admin-fg tabular-nums">
            {stats ? formatNumber(stats.unmatched_webhook_logs) : '—'}
          </p>
          <p className="mt-1 mb-0 text-xs text-admin-muted">{s.stats.unmatchedHint}</p>
        </Card>
      </div>

      {/* Tabs */}
      <div className="mb-4 flex flex-wrap gap-2 border-b border-admin-border pb-3">
        <button
          type="button"
          onClick={() => setTab('orders')}
          className={cn(
            'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors',
            tab === 'orders'
              ? 'bg-admin-primary text-admin-primary-foreground shadow-2xs'
              : 'bg-admin-card text-slate-600 ring-1 ring-admin-border hover:bg-admin-bg',
          )}
        >
          <CreditCard aria-hidden="true" className="size-4" />
          {s.tabs.orders}
        </button>
        <button
          type="button"
          onClick={() => setTab('webhooks')}
          className={cn(
            'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition-colors',
            tab === 'webhooks'
              ? 'bg-admin-primary text-admin-primary-foreground shadow-2xs'
              : 'bg-admin-card text-slate-600 ring-1 ring-admin-border hover:bg-admin-bg',
          )}
        >
          <Webhook aria-hidden="true" className="size-4" />
          {s.tabs.webhooks}
        </button>
      </div>

      {tab === 'orders' && (
        <Card className="p-4 sm:p-5">
          <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <SearchInput
              value={orderSearch}
              onValueChange={(value) => {
                setOrderSearch(value)
                setOrderPage(1)
              }}
              placeholder={s.filters.searchOrders}
              className="w-full lg:max-w-sm"
            />
            <div className="flex flex-wrap gap-1.5">
              {ORDER_FILTER_OPTIONS.map((option) => (
                <button
                  key={option || 'all'}
                  type="button"
                  onClick={() => {
                    setOrderStatus(option)
                    setOrderPage(1)
                  }}
                  className={cn(
                    'rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors',
                    orderStatus === option
                      ? 'bg-admin-primary-light text-admin-primary-strong ring-1 ring-admin-primary-border'
                      : 'bg-admin-bg text-slate-600 hover:bg-slate-100',
                  )}
                >
                  {option === '' ? s.filters.allStatuses : s.statuses[option]}
                </button>
              ))}
            </div>
          </div>

          {ordersQuery.isPending && <Skeleton className="h-48 w-full rounded-xl" />}
          {ordersQuery.isError && (
            <ErrorState
              title={s.table.loadOrdersFailed}
              description={apiErrorMessage(ordersQuery.error)}
              onRetry={() => void ordersQuery.refetch()}
            />
          )}
          {!ordersQuery.isPending && !ordersQuery.isError && orders.length === 0 && (
            <EmptyState title={s.table.emptyOrders} />
          )}

          {!ordersQuery.isPending && !ordersQuery.isError && orders.length > 0 && (
            <>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[920px] border-collapse text-left text-sm">
                  <thead>
                    <tr className="border-b border-admin-border text-xs font-semibold text-admin-muted uppercase">
                      <th className="py-3 pr-4">{s.table.orderCode}</th>
                      <th className="px-4 py-3">{s.table.customer}</th>
                      <th className="px-4 py-3">{s.table.plan}</th>
                      <th className="px-4 py-3">{s.table.amount}</th>
                      <th className="px-4 py-3">{s.table.status}</th>
                      <th className="px-4 py-3">{s.table.dates}</th>
                      <th className="py-3 pl-4 text-right">{s.table.actions}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {orders.map((order) => {
                      const canSettle = order.payment_status !== 'paid' && order.payment_status !== 'refunded'
                      const shortfall = Math.max(0, order.amount_paid - order.received_amount)

                      return (
                        <tr key={order.id} className="align-top hover:bg-slate-50/70">
                          <td className="py-3.5 pr-4">
                            <p className="m-0 font-mono text-xs font-bold text-admin-fg">{order.order_code}</p>
                            {order.transaction_code && (
                              <p className="mt-1 mb-0 font-mono text-[11px] text-admin-muted">{order.transaction_code}</p>
                            )}
                          </td>

                          <td className="px-4 py-3.5">
                            <p className="m-0 font-semibold text-admin-fg">{order.user?.name || '—'}</p>
                            <p className="mt-0.5 mb-0 text-xs text-admin-muted">{order.user?.email || '—'}</p>
                          </td>

                          <td className="px-4 py-3.5">
                            <p className="m-0 font-semibold text-admin-fg">{order.plan?.name ?? '—'}</p>
                            <p className="mt-0.5 mb-0 text-xs text-admin-muted">{order.plan?.code ?? ''}</p>
                          </td>

                          <td className="px-4 py-3.5 tabular-nums">
                            <p className="m-0 font-semibold text-admin-fg">{formatNumber(order.amount_paid)} đ</p>
                            {order.received_amount > 0 && (
                              <p className="mt-0.5 mb-0 text-xs text-admin-muted">
                                {s.table.received(formatNumber(order.received_amount))}
                              </p>
                            )}
                            {order.payment_status === 'underpaid' && shortfall > 0 && (
                              <p className="mt-0.5 mb-0 text-xs font-semibold text-red-600">
                                {s.table.shortfall(formatNumber(shortfall))}
                              </p>
                            )}
                          </td>

                          <td className="px-4 py-3.5">
                            <Badge tone={ORDER_STATUS_TONES[order.payment_status]}>
                              {s.statuses[order.payment_status]}
                            </Badge>
                          </td>

                          <td className="px-4 py-3.5 text-xs text-admin-muted tabular-nums">
                            {order.created_at && <p className="m-0">{formatDateTime(order.created_at)}</p>}
                            {order.end_date && (
                              <p className="mt-0.5 mb-0 font-medium text-slate-700">
                                {s.table.validUntil(formatDate(order.end_date))}
                              </p>
                            )}
                          </td>

                          <td className="py-3.5 pl-4 text-right">
                            {canSettle ? (
                              <div className="flex flex-wrap justify-end gap-1.5">
                                <Button size="sm" onClick={() => openActivateDialog(order)}>
                                  <CheckCircle2 aria-hidden="true" className="size-3.5" />
                                  {s.table.manualActivate}
                                </Button>
                                <Button variant="secondary" size="sm" onClick={() => openRefundDialog(order)}>
                                  <RotateCcw aria-hidden="true" className="size-3.5" />
                                  {s.table.markRefunded}
                                </Button>
                              </div>
                            ) : (
                              <span className="text-xs text-slate-400">—</span>
                            )}
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>

              {ordersMeta && ordersMeta.last_page > 1 && (
                <Pagination
                  className="mt-4 border-t border-slate-100 pt-4"
                  page={ordersMeta.current_page}
                  lastPage={ordersMeta.last_page}
                  onPageChange={setOrderPage}
                  summary={s.table.showing(formatNumber(ordersMeta.total))}
                />
              )}
            </>
          )}
        </Card>
      )}

      {tab === 'webhooks' && (
        <Card className="p-4 sm:p-5">
          <div className="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <SearchInput
              value={webhookSearch}
              onValueChange={(value) => {
                setWebhookSearch(value)
                setWebhookPage(1)
              }}
              placeholder={s.filters.searchWebhooks}
              className="w-full lg:max-w-sm"
            />
            <div className="flex flex-wrap gap-1.5">
              {WEBHOOK_FILTER_OPTIONS.map((option) => (
                <button
                  key={option || 'all'}
                  type="button"
                  onClick={() => {
                    setWebhookStatus(option)
                    setWebhookPage(1)
                  }}
                  className={cn(
                    'rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors',
                    webhookStatus === option
                      ? 'bg-admin-primary-light text-admin-primary-strong ring-1 ring-admin-primary-border'
                      : 'bg-admin-bg text-slate-600 hover:bg-slate-100',
                  )}
                >
                  {option === '' ? s.filters.allStatuses : (s.webhookStatuses[option] ?? option)}
                </button>
              ))}
            </div>
          </div>

          {webhooksQuery.isPending && <Skeleton className="h-48 w-full rounded-xl" />}
          {webhooksQuery.isError && (
            <ErrorState
              title={s.webhooksTable.loadFailed}
              description={apiErrorMessage(webhooksQuery.error)}
              onRetry={() => void webhooksQuery.refetch()}
            />
          )}
          {!webhooksQuery.isPending && !webhooksQuery.isError && webhookLogs.length === 0 && (
            <EmptyState title={s.webhooksTable.empty} />
          )}

          {!webhooksQuery.isPending && !webhooksQuery.isError && webhookLogs.length > 0 && (
            <>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[900px] border-collapse text-left text-sm">
                  <thead>
                    <tr className="border-b border-admin-border text-xs font-semibold text-admin-muted uppercase">
                      <th className="py-3 pr-4">{s.webhooksTable.time}</th>
                      <th className="px-4 py-3">{s.webhooksTable.txCode}</th>
                      <th className="px-4 py-3">{s.webhooksTable.orderCode}</th>
                      <th className="px-4 py-3">{s.webhooksTable.account}</th>
                      <th className="px-4 py-3">{s.webhooksTable.amount}</th>
                      <th className="px-4 py-3">{s.webhooksTable.status}</th>
                      <th className="px-4 py-3">{s.webhooksTable.ip}</th>
                      <th className="py-3 pl-4 text-right">{s.webhooksTable.payload}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {webhookLogs.map((log) => (
                      <tr key={log.id} className="align-top hover:bg-slate-50/70">
                        <td className="py-3 pr-4 text-xs text-admin-muted tabular-nums">
                          {log.created_at ? formatDateTime(log.created_at) : '—'}
                        </td>
                        <td className="px-4 py-3 font-mono text-xs text-admin-fg">
                          {log.transaction_code ?? '—'}
                        </td>
                        <td className="px-4 py-3 font-mono text-xs font-semibold text-admin-fg">
                          {log.order_code ?? '—'}
                        </td>
                        <td className="px-4 py-3 font-mono text-xs text-admin-muted">
                          {log.receiving_account ?? '—'}
                        </td>
                        <td className="px-4 py-3 font-semibold text-admin-fg tabular-nums">
                          {formatNumber(log.amount)} đ
                        </td>
                        <td className="px-4 py-3">
                          <Badge tone={webhookTone(log.status)}>
                            {s.webhookStatuses[log.status] ?? log.status}
                          </Badge>
                        </td>
                        <td className="px-4 py-3 font-mono text-xs text-admin-muted">
                          {log.ip_address ?? '—'}
                        </td>
                        <td className="py-3 pl-4 text-right">
                          <Button variant="secondary" size="sm" onClick={() => setInspectingLog(log)}>
                            <Code2 aria-hidden="true" className="size-3.5" />
                            {s.webhooksTable.viewPayload}
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {webhooksMeta && webhooksMeta.last_page > 1 && (
                <Pagination
                  className="mt-4 border-t border-slate-100 pt-4"
                  page={webhooksMeta.current_page}
                  lastPage={webhooksMeta.last_page}
                  onPageChange={setWebhookPage}
                  summary={s.table.showing(formatNumber(webhooksMeta.total))}
                />
              )}
            </>
          )}
        </Card>
      )}

      {/* Dialog Kích hoạt thủ công */}
      <AdminDialog
        open={activatingOrder !== null}
        title={activatingOrder ? s.activateDialog.title(activatingOrder.order_code) : ''}
        description={s.activateDialog.description}
        icon={<CheckCircle2 aria-hidden="true" className="size-5" />}
        onClose={() => !activateMutation.isPending && setActivatingOrder(null)}
      >
        <form onSubmit={handleActivateSubmit} className="flex min-h-0 flex-1 flex-col">
          <AdminDialogBody>
            <div className="flex flex-col gap-4">
              <div>
                <label htmlFor="manual-tx-code" className="mb-1.5 block text-sm font-semibold text-admin-fg">
                  {s.activateDialog.txCodeLabel}
                </label>
                <input
                  id="manual-tx-code"
                  type="text"
                  required
                  minLength={3}
                  maxLength={100}
                  value={txCodeInput}
                  onChange={(e) => setTxCodeInput(e.target.value)}
                  placeholder={s.activateDialog.txCodePlaceholder}
                  className="h-10 w-full rounded-lg border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                />
              </div>

              <div>
                <label htmlFor="manual-amount" className="mb-1.5 block text-sm font-semibold text-admin-fg">
                  {s.activateDialog.amountLabel}
                </label>
                <input
                  id="manual-amount"
                  type="number"
                  min={0}
                  step="1000"
                  value={amountInput}
                  onChange={(e) => setAmountInput(e.target.value)}
                  className="h-10 w-full rounded-lg border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                />
                <p className="mt-1 mb-0 text-xs text-admin-muted">{s.activateDialog.amountHint}</p>
              </div>

              <div>
                <label htmlFor="manual-reason" className="mb-1.5 block text-sm font-semibold text-admin-fg">
                  {s.activateDialog.reasonLabel}
                </label>
                <textarea
                  id="manual-reason"
                  required
                  minLength={3}
                  maxLength={500}
                  rows={3}
                  value={activateReason}
                  onChange={(e) => setActivateReason(e.target.value)}
                  placeholder={s.activateDialog.reasonPlaceholder}
                  className="w-full rounded-lg border border-admin-border bg-white p-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                />
              </div>
            </div>
          </AdminDialogBody>
          <AdminDialogFooter>
            <button
              type="button"
              disabled={activateMutation.isPending}
              onClick={() => setActivatingOrder(null)}
              className={dialogSecondaryButton}
            >
              {t.common.cancel}
            </button>
            <button type="submit" disabled={activateMutation.isPending} className={dialogPrimaryButton}>
              {activateMutation.isPending ? s.activateDialog.submitting : s.activateDialog.submit}
            </button>
          </AdminDialogFooter>
        </form>
      </AdminDialog>

      {/* Dialog Đánh dấu hoàn tiền */}
      <AdminDialog
        open={refundingOrder !== null}
        title={refundingOrder ? s.refundDialog.title(refundingOrder.order_code) : ''}
        description={s.refundDialog.description}
        icon={<RotateCcw aria-hidden="true" className="size-5" />}
        onClose={() => !refundMutation.isPending && setRefundingOrder(null)}
      >
        <form onSubmit={handleRefundSubmit} className="flex min-h-0 flex-1 flex-col">
          <AdminDialogBody>
            <div className="flex flex-col gap-4">
              <div>
                <label htmlFor="refund-ref" className="mb-1.5 block text-sm font-semibold text-admin-fg">
                  {s.refundDialog.refLabel}
                </label>
                <input
                  id="refund-ref"
                  type="text"
                  maxLength={100}
                  value={refundRef}
                  onChange={(e) => setRefundRef(e.target.value)}
                  placeholder={s.refundDialog.refPlaceholder}
                  className="h-10 w-full rounded-lg border border-admin-border bg-white px-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                />
              </div>

              <div>
                <label htmlFor="refund-reason" className="mb-1.5 block text-sm font-semibold text-admin-fg">
                  {s.refundDialog.reasonLabel}
                </label>
                <textarea
                  id="refund-reason"
                  required
                  minLength={3}
                  maxLength={500}
                  rows={3}
                  value={refundReason}
                  onChange={(e) => setRefundReason(e.target.value)}
                  placeholder={s.refundDialog.reasonPlaceholder}
                  className="w-full rounded-lg border border-admin-border bg-white p-3 text-sm text-admin-fg outline-none focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15"
                />
              </div>
            </div>
          </AdminDialogBody>
          <AdminDialogFooter>
            <button
              type="button"
              disabled={refundMutation.isPending}
              onClick={() => setRefundingOrder(null)}
              className={dialogSecondaryButton}
            >
              {t.common.cancel}
            </button>
            <button type="submit" disabled={refundMutation.isPending} className={dialogPrimaryButton}>
              {refundMutation.isPending ? s.refundDialog.submitting : s.refundDialog.submit}
            </button>
          </AdminDialogFooter>
        </form>
      </AdminDialog>

      {/* Dialog xem Payload JSON */}
      <AdminDialog
        open={inspectingLog !== null}
        title={s.payloadDialog.title}
        description={inspectingLog ? `${inspectingLog.transaction_code ?? ''} · ${inspectingLog.status}` : undefined}
        icon={<Code2 aria-hidden="true" className="size-5" />}
        onClose={() => setInspectingLog(null)}
      >
        <AdminDialogBody>
          <pre className="m-0 overflow-x-auto rounded-xl bg-slate-900 p-4 text-xs leading-5 text-slate-100">
            {JSON.stringify(inspectingLog?.payload_json ?? {}, null, 2)}
          </pre>
        </AdminDialogBody>
        <AdminDialogFooter>
          <button type="button" onClick={() => setInspectingLog(null)} className={dialogSecondaryButton}>
            {s.payloadDialog.close}
          </button>
        </AdminDialogFooter>
      </AdminDialog>
    </AdminPage>
  )
}
