import { useEffect, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, Coins, LoaderCircle, Power, RefreshCw, Save, ShieldAlert } from 'lucide-react'
import { toast } from 'sonner'
import {
  aiAdminKeys,
  fetchAiSystemSettings,
  updateAiSystemSettings,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

/** Quản trị – Công tắc tổng AI & quy đổi Credit (/admin/settings). */
function AdminSettings() {
  const queryClient = useQueryClient()
  const settingsQuery = useQuery({
    queryKey: aiAdminKeys.settings,
    queryFn: fetchAiSystemSettings,
  })

  const [appAiEnabled, setAppAiEnabled] = useState(true)
  const [maintenanceMessage, setMaintenanceMessage] = useState('')
  const [faceValueVnd, setFaceValueVnd] = useState('10')
  const [marginPctPercent, setMarginPctPercent] = useState('10')
  const [recalculateModels, setRecalculateModels] = useState(false)

  useEffect(() => {
    const s = settingsQuery.data
    if (!s) return
    setAppAiEnabled(Boolean(s.app_ai_enabled))
    setMaintenanceMessage(s.maintenance_message ?? '')
    setFaceValueVnd(String(s.credit_face_value_vnd))
    setMarginPctPercent(String(Math.round((s.default_margin_pct ?? 0.1) * 10000) / 100))
  }, [settingsQuery.data])

  const saveMutation = useMutation({
    mutationFn: updateAiSystemSettings,
    onSuccess: (saved) => {
      queryClient.setQueryData(aiAdminKeys.settings, saved)
      queryClient.invalidateQueries({ queryKey: aiAdminKeys.models })
      toast.success(
        saved.recalculated_models && saved.recalculated_models > 0
          ? `Đã lưu cài đặt và tính lại giá Credit cho ${saved.recalculated_models} model.`
          : 'Đã lưu cài đặt hệ thống AI & Credit.',
      )
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không lưu được cài đặt hệ thống.')),
  })

  const handleQuickToggle = () => {
    const next = !appAiEnabled
    setAppAiEnabled(next)
    saveMutation.mutate({
      app_ai_enabled: next,
      maintenance_message: maintenanceMessage.trim() || null,
    })
  }

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault()
    const parsedFace = Number(faceValueVnd)
    const parsedMarginPct = Number(marginPctPercent)
    saveMutation.mutate({
      app_ai_enabled: appAiEnabled,
      maintenance_message: maintenanceMessage.trim() || null,
      credit_face_value_vnd: Number.isFinite(parsedFace) && parsedFace > 0 ? parsedFace : 10,
      default_margin_pct: Number.isFinite(parsedMarginPct) ? Math.max(0, Math.min(0.95, parsedMarginPct / 100)) : 0.1,
      recalculate_models: recalculateModels,
    })
  }

  const exampleCost = 400
  const parsedFace = Math.max(0.1, Number(faceValueVnd) || 10)
  const parsedMargin = Math.max(0, Math.min(0.95, (Number(marginPctPercent) || 0) / 100))
  const exampleCredits = Math.ceil(exampleCost / ((1 - parsedMargin) * parsedFace))

  return (
    <AdminPage
      title="Cài đặt hệ thống AI & Công tắc tổng"
      description="Bật/tắt toàn bộ lệnh gọi AI khi bảo trì sự cố, đồng thời quy định mệnh giá Credit và biên lợi nhuận mặc định."
      actions={
        <Button
          variant="secondary"
          size="sm"
          onClick={() => settingsQuery.refetch()}
          disabled={settingsQuery.isFetching}
        >
          <RefreshCw className={cn('size-4', settingsQuery.isFetching && 'animate-spin')} />
          Tải lại
        </Button>
      }
    >
      {settingsQuery.isPending ? (
        <div className="flex items-center gap-2 py-12 text-sm text-admin-muted">
          <LoaderCircle className="size-4 animate-spin" />
          Đang tải cấu hình hệ thống...
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-6 lg:col-span-2">
            <div className="flex flex-wrap items-center justify-between gap-4 border-b border-admin-border pb-5">
              <div className="flex items-start gap-3">
                <span
                  className={cn(
                    'grid size-11 shrink-0 place-items-center rounded-xl',
                    appAiEnabled ? 'bg-emerald-500/15 text-emerald-600' : 'bg-rose-500/15 text-rose-600',
                  )}
                >
                  {appAiEnabled ? <Power className="size-5" /> : <ShieldAlert className="size-5" />}
                </span>
                <div>
                  <h2 className="text-base font-semibold text-admin-fg">Công tắc tổng AI (Kill-Switch)</h2>
                  <p className="mt-0.5 text-sm text-admin-muted">
                    {appAiEnabled
                      ? 'Hệ thống AI đang hoạt động bình thường cho toàn bộ người dùng.'
                      : 'Hệ thống AI đang TẠM DỪNG — mọi yêu cầu Chat/Ảnh/TTS/Video/Export đều trả lỗi 503 và không trừ Credit.'}
                  </p>
                </div>
              </div>

              <Button
                type="button"
                variant={appAiEnabled ? 'danger' : 'primary'}
                onClick={handleQuickToggle}
                disabled={saveMutation.isPending}
              >
                <Power className="size-4" />
                {appAiEnabled ? 'Tắt toàn bộ AI ngay' : 'Mở lại toàn bộ AI'}
              </Button>
            </div>

            <form className="mt-5 space-y-5" onSubmit={handleSubmit}>
              <div>
                <label className="mb-1.5 block text-sm font-medium text-admin-fg">
                  Thông báo bảo trì hiển thị cho người dùng (khi tắt AI)
                </label>
                <input
                  type="text"
                  value={maintenanceMessage}
                  onChange={(e) => setMaintenanceMessage(e.target.value)}
                  maxLength={255}
                  placeholder="Hệ thống AI đang bảo trì, vui lòng quay lại sau."
                  className="w-full rounded-lg border border-admin-border bg-admin-bg px-3.5 py-2 text-sm text-admin-fg focus:border-emerald-500 focus:outline-none"
                />
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="mb-1.5 block text-sm font-medium text-admin-fg">
                    Mệnh giá 1 Credit (VNĐ)
                  </label>
                  <input
                    type="number"
                    min="0.1"
                    step="any"
                    value={faceValueVnd}
                    onChange={(e) => setFaceValueVnd(e.target.value)}
                    className="w-full rounded-lg border border-admin-border bg-admin-bg px-3.5 py-2 text-sm text-admin-fg focus:border-emerald-500 focus:outline-none"
                  />
                  <p className="mt-1 text-xs text-admin-muted">Mặc định cố định: 1 Credit = 10đ.</p>
                </div>

                <div>
                  <label className="mb-1.5 block text-sm font-medium text-admin-fg">
                    Biên lợi nhuận mặc định (%)
                  </label>
                  <input
                    type="number"
                    min="0"
                    max="95"
                    step="0.5"
                    value={marginPctPercent}
                    onChange={(e) => setMarginPctPercent(e.target.value)}
                    className="w-full rounded-lg border border-admin-border bg-admin-bg px-3.5 py-2 text-sm text-admin-fg focus:border-emerald-500 focus:outline-none"
                  />
                  <p className="mt-1 text-xs text-admin-muted">Mặc định: 10% (những model không đặt biên riêng sẽ dùng mức này).</p>
                </div>
              </div>

              <label className="flex cursor-pointer items-center gap-2.5 text-sm text-admin-fg">
                <input
                  type="checkbox"
                  checked={recalculateModels}
                  onChange={(e) => setRecalculateModels(e.target.checked)}
                  className="size-4 rounded border-admin-border accent-emerald-600"
                />
                <span>Đồng thời tính lại đơn giá Credit cho toàn bộ model đang có giá vốn VNĐ</span>
              </label>

              <div className="flex justify-end pt-2">
                <Button type="submit" disabled={saveMutation.isPending}>
                  {saveMutation.isPending ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                  Lưu cài đặt hệ thống
                </Button>
              </div>
            </form>
          </Card>

          <Card className="space-y-4 p-6">
            <div className="flex items-center gap-2.5">
              <Coins className="size-5 text-emerald-600" />
              <h3 className="text-base font-semibold text-admin-fg">Công thức quy đổi tự động</h3>
            </div>
            <p className="text-sm leading-6 text-admin-muted">
              Khi bạn thêm hoặc cập nhật giá vốn VNĐ cho model AI, hệ thống tự quy đổi sang Credit người dùng theo công thức:
            </p>
            <div className="rounded-lg border border-admin-border bg-admin-bg p-3 font-mono text-xs text-admin-fg">
              Credit = ceil( Giá_vốn / ((1 - Biên_LN) × {parsedFace}đ) )
            </div>
            <div className="rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-3 text-sm text-admin-fg">
              <p className="font-medium">Ví dụ thực tế:</p>
              <p className="mt-1 text-admin-muted">
                Model giá gốc <strong>{exampleCost}đ/ảnh</strong>, biên{' '}
                <strong>{(parsedMargin * 100).toFixed(1)}%</strong>, mệnh giá <strong>{parsedFace}đ</strong>:
              </p>
              <p className="mt-1 text-base font-bold text-emerald-600">= {exampleCredits} Credit / ảnh</p>
            </div>
            {!appAiEnabled && (
              <div className="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-700">
                <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                <span>Chế độ bảo trì đang bật. Đừng quên bật lại công tắc tổng sau khi xử lý xong.</span>
              </div>
            )}
          </Card>
        </div>
      )}
    </AdminPage>
  )
}

export default AdminSettings
