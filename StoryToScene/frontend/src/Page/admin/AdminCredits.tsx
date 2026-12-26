import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Coins, LoaderCircle, Plus, Receipt, X } from 'lucide-react'
import { toast } from 'sonner'
import {
  aiAdminKeys,
  fetchAdminCreditPackages,
  saveAdminCreditPackage,
  type AdminCreditPackage,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { formatDate, formatNumber, formatPrice } from '@/features/admin/lib/plan-format'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

/** Quản trị – Gói nạp Credit lẻ & đơn mua Credit (/admin/credits). */
function AdminCredits() {
  const queryClient = useQueryClient()
  const query = useQuery({
    queryKey: aiAdminKeys.creditPackages,
    queryFn: fetchAdminCreditPackages,
  })

  const [editing, setEditing] = useState<AdminCreditPackage | null | undefined>(undefined)
  const [code, setCode] = useState('')
  const [name, setName] = useState('')
  const [priceVnd, setPriceVnd] = useState('10000')
  const [creditAmount, setCreditAmount] = useState('1000')
  const [isFeatured, setIsFeatured] = useState(false)
  const [isActive, setIsActive] = useState(true)

  const openModal = (pkg: AdminCreditPackage | null) => {
    setCode(pkg?.code ?? '')
    setName(pkg?.name ?? '')
    setPriceVnd(String(pkg?.price_vnd ?? 10000))
    setCreditAmount(String(pkg?.credit_amount ?? 1000))
    setIsFeatured(Boolean(pkg?.is_featured))
    setIsActive(pkg ? Boolean(pkg.is_active) : true)
    setEditing(pkg)
  }

  const saveMutation = useMutation({
    mutationFn: () =>
      saveAdminCreditPackage(editing ? editing.id : null, {
        code: code.trim(),
        name: name.trim(),
        price_vnd: Math.max(1000, Number(priceVnd) || 10000),
        credit_amount: Math.max(1, Number(creditAmount) || 100),
        is_featured: isFeatured,
        is_active: isActive,
      }),
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: aiAdminKeys.creditPackages })
      setEditing(undefined)
      toast.success(`Đã lưu gói nạp ${saved.name}.`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không lưu được gói nạp Credit.')),
  })

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }

  const packages = query.data?.packages ?? []
  const purchases = query.data?.purchases ?? []

  return (
    <AdminPage
      title="Quản lý Gói nạp Credit lẻ (Top-Up)"
      description="Cấu hình các gói mua thêm Credit vĩnh viễn qua VietQR (TOP{id}) và theo dõi đơn nạp tiền."
      actions={
        <Button onClick={() => openModal(null)}>
          <Plus className="size-4" />
          Thêm gói nạp
        </Button>
      }
    >
      {query.isPending ? (
        <div className="flex items-center gap-2 py-12 text-sm text-admin-muted">
          <LoaderCircle className="size-4 animate-spin" />
          Đang tải dữ liệu gói nạp...
        </div>
      ) : (
        <div className="space-y-6">
          <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
            {packages.map((pkg) => (
              <Card key={pkg.id} className="flex flex-col justify-between gap-3 p-5">
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-mono text-xs text-admin-muted">{pkg.code}</span>
                    <span
                      className={cn(
                        'rounded-full px-2 py-0.5 text-[11px] font-semibold',
                        pkg.is_active ? 'bg-emerald-500/15 text-emerald-700' : 'bg-slate-200 text-slate-600',
                      )}
                    >
                      {pkg.is_active ? 'Đang bán' : 'Đang ẩn'}
                    </span>
                  </div>
                  <h3 className="mt-1 text-base font-bold text-admin-fg">{pkg.name}</h3>
                  <p className="mt-2 flex items-center gap-1.5 text-xl font-bold text-emerald-600 tabular-nums">
                    <Coins className="size-5" />
                    +{formatNumber(pkg.credit_amount)} Credit
                  </p>
                  <p className="text-sm font-medium text-admin-muted">{formatPrice(pkg.price_vnd)}</p>
                </div>
                <Button size="sm" variant="secondary" onClick={() => openModal(pkg)}>
                  Chỉnh sửa gói
                </Button>
              </Card>
            ))}
          </div>

          <Card className="overflow-hidden">
            <div className="flex items-center gap-2 border-b border-admin-border px-4 py-3 text-sm font-semibold text-admin-fg">
              <Receipt className="size-4 text-emerald-600" />
              Lịch sử đơn nạp Credit ({purchases.length})
            </div>
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-left text-xs">
                <thead>
                  <tr className="border-b border-admin-border bg-slate-50/70 uppercase text-admin-muted">
                    <th className="px-4 py-2.5">Mã đơn</th>
                    <th className="px-4 py-2.5">Người dùng</th>
                    <th className="px-4 py-2.5">Gói nạp</th>
                    <th className="px-4 py-2.5 text-right">Credit</th>
                    <th className="px-4 py-2.5 text-right">Số tiền</th>
                    <th className="px-4 py-2.5">Trạng thái</th>
                    <th className="px-4 py-2.5">Ngày tạo</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-admin-border">
                  {purchases.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-6 text-center text-admin-muted">
                        Chưa có đơn nạp Credit nào.
                      </td>
                    </tr>
                  ) : (
                    purchases.map((row) => (
                      <tr key={row.id}>
                        <td className="px-4 py-2.5 font-mono font-semibold text-admin-fg">{row.order_code || `#${row.id}`}</td>
                        <td className="px-4 py-2.5">
                          <div className="font-medium text-admin-fg">{row.user?.full_name ?? '—'}</div>
                          <div className="text-admin-muted">{row.user?.email}</div>
                        </td>
                        <td className="px-4 py-2.5">{row.package_name ?? '—'}</td>
                        <td className="px-4 py-2.5 text-right font-semibold text-emerald-600 tabular-nums">
                          +{formatNumber(row.credit_amount)}
                        </td>
                        <td className="px-4 py-2.5 text-right tabular-nums">{formatPrice(row.amount_paid)}</td>
                        <td className="px-4 py-2.5">
                          <span className="rounded-full bg-slate-100 px-2 py-0.5 font-semibold text-slate-700">
                            {row.payment_status}
                          </span>
                        </td>
                        <td className="px-4 py-2.5 text-admin-muted">{row.created_at ? formatDate(row.created_at) : ''}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}

      {editing !== undefined && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-md rounded-2xl border border-admin-border bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between border-b border-slate-200 pb-3">
              <h2 className="text-base font-bold text-slate-900">{editing ? 'Sửa gói nạp Credit' : 'Thêm gói nạp Credit'}</h2>
              <button type="button" onClick={() => setEditing(undefined)} className="text-slate-400 hover:text-slate-700">
                <X className="size-5" />
              </button>
            </div>
            <form className="mt-4 space-y-3" onSubmit={handleSubmit}>
              <div>
                <label className="mb-1 block text-xs font-semibold text-slate-700">Mã gói</label>
                <input
                  required
                  value={code}
                  onChange={(e) => setCode(e.target.value)}
                  placeholder="vd: topup-1000"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-semibold text-slate-700">Tên gói</label>
                <input
                  required
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="vd: Gói 1.000 Credit"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Số Credit</label>
                  <input
                    type="number"
                    min="1"
                    required
                    value={creditAmount}
                    onChange={(e) => setCreditAmount(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Giá bán (VNĐ)</label>
                  <input
                    type="number"
                    min="1000"
                    step="1000"
                    required
                    value={priceVnd}
                    onChange={(e) => setPriceVnd(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>
              </div>
              <div className="flex gap-4 pt-1 text-sm text-slate-700">
                <label className="flex items-center gap-2">
                  <input type="checkbox" checked={isFeatured} onChange={(e) => setIsFeatured(e.target.checked)} />
                  Nổi bật
                </label>
                <label className="flex items-center gap-2">
                  <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
                  Đang mở bán
                </label>
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="secondary" onClick={() => setEditing(undefined)}>
                  Hủy
                </Button>
                <Button type="submit" disabled={saveMutation.isPending}>
                  Lưu gói
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminPage>
  )
}

export default AdminCredits
