import { useMemo, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Cpu, LoaderCircle, Pencil, Plus, Power, Star, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import {
  aiAdminKeys,
  createAiModel,
  deleteAiModel,
  fetchAiModels,
  setDefaultAiModel,
  toggleAiModel,
  updateAiModel,
  type AdminAiModel,
  type AdminAiModelPreset,
  type AiTaskType,
} from '@/features/admin/api/ai-management-api'
import { AdminPage } from '@/features/admin/components/AdminPage'
import { Button } from '@/features/admin/components/ui/Button'
import { Card } from '@/features/admin/components/ui/Card'
import { formatNumber, formatPrice } from '@/features/admin/lib/plan-format'
import { apiErrorMessage } from '@/lib/api'
import { cn } from '@/lib/utils'

const TASK_TABS: { value: '' | AiTaskType; label: string }[] = [
  { value: '', label: 'Tất cả tác vụ' },
  { value: 'chat', label: 'Chat & Kịch bản' },
  { value: 'portrait', label: 'Stage 4 · Chân dung' },
  { value: 'frame', label: 'Stage 6 · Khung hình' },
  { value: 'tts', label: 'Stage 7 · Lồng tiếng' },
  { value: 'video', label: 'Stage 8a · Clip Video' },
  { value: 'export', label: 'Stage 8b · Export' },
]

const UNIT_LABELS: Record<string, string> = {
  per_clip: '1 ảnh / clip',
  per_5s: 'Mỗi 5 giây',
  per_second: '1 giây',
  per_1k_chars: '1.000 ký tự',
  per_job: '1 lần xuất',
  per_turn: '1 lượt chat',
}

function taskCreditBadgeLabel(m: AdminAiModel): string {
  const task = m.task_type || m.model_type
  if (task === 'video') {
    return `${formatNumber(m.credits_per_unit)} Credit`
  }
  if (task === 'chat') return '0 (Lượt Chat)'
  if (task === 'portrait' || task === 'frame') return '0 (Lượt ảnh/ngày)'
  if (task === 'tts') return '0 (Ký tự gói)'
  if (task === 'export') return '0 (Miễn phí)'
  return '0 (Theo gói)'
}

function taskPreviewCreditText(
  taskType: AiTaskType,
  previewCredits: number,
  pricingUnit: string,
): string {
  if (taskType === 'video') {
    return `${previewCredits} Điểm / ${UNIT_LABELS[pricingUnit] ?? pricingUnit}`
  }
  if (taskType === 'chat') return '0 Điểm (Tính theo lượt Chat/ngày của gói)'
  if (taskType === 'portrait' || taskType === 'frame') return '0 Điểm (Tính theo lượt ảnh/ngày của gói)'
  if (taskType === 'tts') return '0 Điểm (Tính theo số ký tự/chu kỳ của gói)'
  if (taskType === 'export') return '0 Điểm (Xuất ghép clip miễn phí)'
  return '0 Điểm (Tính theo gói)'
}

function estimatePreviewCredits(
  taskType: AiTaskType,
  costVnd: number,
  marginPctInput: string,
  defaultMarginPct: number,
  faceValueVnd: number,
): number {
  if (taskType !== 'video' || costVnd <= 0) return 0
  const parsedMargin = marginPctInput.trim() === '' ? defaultMarginPct : Math.max(0, Math.min(0.95, Number(marginPctInput) / 100))
  const divisor = (1 - parsedMargin) * Math.max(0.1, faceValueVnd)
  return divisor > 0 ? Math.max(1, Math.ceil(costVnd / divisor)) : 0
}

type ModalState = { open: false } | { open: true; model: AdminAiModel | null }

/** Quản trị – Cấu hình & gán Model AI theo tác vụ không cần đụng code (/admin/ai/models). */
function AdminAiModels() {
  const queryClient = useQueryClient()
  const [taskFilter, setTaskFilter] = useState<'' | AiTaskType>('')
  const [modal, setModal] = useState<ModalState>({ open: false })

  const query = useQuery({
    queryKey: aiAdminKeys.models,
    queryFn: fetchAiModels,
  })

  const [taskType, setTaskType] = useState<AiTaskType>('portrait')
  const [driverKey, setDriverKey] = useState('kie')
  const [modelCode, setModelCode] = useState('')
  const [displayName, setDisplayName] = useState('')
  const [providerCostVnd, setProviderCostVnd] = useState('400')
  const [manualCredits, setManualCredits] = useState('10')
  const [marginPctStr, setMarginPctStr] = useState('')
  const [pricingUnit, setPricingUnit] = useState<'per_clip' | 'per_5s' | 'per_second' | 'per_1k_chars' | 'per_job' | 'per_turn'>('per_clip')
  const [isDefault, setIsDefault] = useState(true)

  const modelsData = query.data
  const faceValue = modelsData?.settings.credit_face_value_vnd ?? 10
  const defaultMargin = modelsData?.settings.default_margin_pct ?? 0.1
  const allDrivers = modelsData?.drivers ?? []
  const allPresets = modelsData?.model_presets ?? []

  const driversForTask = useMemo(() => {
    const matching = allDrivers.filter((d) => !d.tasks || d.tasks.length === 0 || d.tasks.includes(taskType))
    return matching.length > 0 ? matching : allDrivers
  }, [allDrivers, taskType])

  const presetsForSelection = useMemo(
    () => allPresets.filter((p) => p.task_type === taskType && p.driver_key === driverKey),
    [allPresets, taskType, driverKey],
  )

  const selectedPreset = useMemo(
    () => presetsForSelection.find((p) => p.model_code === modelCode) ?? null,
    [presetsForSelection, modelCode],
  )

  const applyPreset = (preset: AdminAiModelPreset) => {
    setModelCode(preset.model_code)
    setDisplayName(preset.display_name)
    setProviderCostVnd(String(preset.provider_cost_vnd))
    setManualCredits(String(preset.credits_per_unit))
    setPricingUnit(preset.pricing_unit)
  }

  const handleTaskChange = (nextTask: AiTaskType) => {
    setTaskType(nextTask)
    const allowedDrivers = allDrivers.filter((d) => !d.tasks || d.tasks.length === 0 || d.tasks.includes(nextTask))
    const driverPool = allowedDrivers.length > 0 ? allowedDrivers : allDrivers
    const nextDriver = driverPool.some((d) => d.value === driverKey)
      ? driverKey
      : (driverPool[0]?.value ?? 'kie')
    setDriverKey(nextDriver)

    const matchingPreset = allPresets.find((p) => p.task_type === nextTask && p.driver_key === nextDriver)
    if (matchingPreset) {
      applyPreset(matchingPreset)
    } else {
      setModelCode('')
      if (nextTask === 'chat') setPricingUnit('per_turn')
      else if (nextTask === 'tts') setPricingUnit('per_1k_chars')
      else if (nextTask === 'export') setPricingUnit('per_job')
      else if (nextTask === 'video') setPricingUnit('per_second')
      else setPricingUnit('per_clip')
    }
  }

  const handleDriverChange = (nextDriver: string) => {
    setDriverKey(nextDriver)
    const matchingPreset = allPresets.find((p) => p.task_type === taskType && p.driver_key === nextDriver)
    if (matchingPreset) {
      applyPreset(matchingPreset)
    } else {
      setModelCode('')
      setDisplayName('')
    }
  }

  const handlePresetModelChange = (nextCode: string) => {
    const preset = presetsForSelection.find((p) => p.model_code === nextCode)
    if (preset) {
      applyPreset(preset)
    } else {
      setModelCode(nextCode)
    }
  }

  const openCreate = () => {
    const initialTask = taskFilter || 'portrait'
    const allowedDrivers = allDrivers.filter((d) => !d.tasks || d.tasks.length === 0 || d.tasks.includes(initialTask))
    const initialDriver = (allowedDrivers[0] ?? allDrivers[0])?.value ?? 'kie'
    const initialPreset = allPresets.find((p) => p.task_type === initialTask && p.driver_key === initialDriver)

    setTaskType(initialTask)
    setDriverKey(initialDriver)
    if (initialPreset) {
      setModelCode(initialPreset.model_code)
      setDisplayName(initialPreset.display_name)
      setProviderCostVnd(String(initialPreset.provider_cost_vnd))
      setManualCredits(String(initialPreset.credits_per_unit))
      setPricingUnit(initialPreset.pricing_unit)
    } else {
      setModelCode('')
      setDisplayName('')
      setProviderCostVnd('0')
      setManualCredits('2')
      setPricingUnit(initialTask === 'video' ? 'per_second' : 'per_clip')
    }
    setMarginPctStr('')
    setIsDefault(true)
    setModal({ open: true, model: null })
  }

  const openEdit = (m: AdminAiModel) => {
    setTaskType((m.task_type as AiTaskType) || 'video')
    setDriverKey(m.driver_key || m.provider_name || 'kie')
    setModelCode(m.model_code)
    setDisplayName(m.display_name || m.model_code)
    setProviderCostVnd(String(m.provider_cost_vnd ?? 0))
    setManualCredits(String(m.credits_per_unit ?? 0))
    setMarginPctStr(m.margin_pct !== null ? String(Math.round(m.margin_pct * 10000) / 100) : '')
    setPricingUnit(m.pricing_unit || 'per_clip')
    setIsDefault(Boolean(m.is_default_for_task))
    setModal({ open: true, model: m })
  }

  const invalidate = () => {
    queryClient.invalidateQueries({ queryKey: aiAdminKeys.models })
    queryClient.invalidateQueries({ queryKey: aiAdminKeys.providers })
  }

  const saveMutation = useMutation({
    mutationFn: () => {
      const costNum = Math.max(0, Number(providerCostVnd) || 0)
      const payload = {
        task_type: taskType,
        driver_key: driverKey,
        model_code: modelCode.trim(),
        display_name: displayName.trim(),
        provider_cost_vnd: costNum,
        ...(taskType === 'video' && costNum <= 0
          ? { credits_per_unit: Math.max(0, Math.round(Number(manualCredits) || 0)) }
          : {}),
        margin_pct: marginPctStr.trim() === '' ? null : Math.max(0, Math.min(0.95, (Number(marginPctStr) || 0) / 100)),
        pricing_unit: pricingUnit,
        is_default_for_task: isDefault,
      }
      if (modal.open && modal.model) {
        return updateAiModel(modal.model.id, payload)
      }
      return createAiModel(payload)
    },
    onSuccess: (saved) => {
      invalidate()
      setModal({ open: false })
      toast.success(`Đã lưu model ${saved.display_name ?? saved.model_code} (${saved.credits_per_unit} Credit).`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không lưu được model AI.')),
  })

  const toggleMutation = useMutation({
    mutationFn: (m: AdminAiModel) => toggleAiModel(m.id, !m.is_active),
    onSuccess: (saved) => {
      invalidate()
      toast.success(saved.is_active ? `Đã bật ${saved.display_name}` : `Đã tắt ${saved.display_name}`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không đổi được trạng thái model.')),
  })

  const defaultMutation = useMutation({
    mutationFn: (m: AdminAiModel) => setDefaultAiModel(m.id),
    onSuccess: (saved) => {
      invalidate()
      toast.success(`Đã đặt ${saved.display_name} làm mặc định cho ${saved.task_type}.`)
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không đặt được mặc định.')),
  })

  const deleteMutation = useMutation({
    mutationFn: (m: AdminAiModel) => deleteAiModel(m.id),
    onSuccess: () => {
      invalidate()
      toast.success('Đã xóa model AI.')
    },
    onError: (err) => toast.error(apiErrorMessage(err, 'Không xóa được model.')),
  })

  const filteredModels = useMemo(() => {
    const list = modelsData?.models ?? []
    if (!taskFilter) return list
    return list.filter((m) => m.task_type === taskFilter)
  }, [modelsData, taskFilter])

  const parsedCostNum = Math.max(0, Number(providerCostVnd) || 0)
  const previewCredits = taskType !== 'video'
    ? 0
    : parsedCostNum > 0
      ? estimatePreviewCredits(taskType, parsedCostNum, marginPctStr, defaultMargin, faceValue)
      : Math.max(0, Math.round(Number(manualCredits) || 0))

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault()
    saveMutation.mutate()
  }

  return (
    <AdminPage
      title="Quản lý AI Model theo Tác vụ (No-Code)"
      description="Chọn tác vụ, gán driver/model và nhập giá vốn VNĐ — chỉ bước Tạo Video (Stage 8a) trừ Điểm sáng tạo; Chat, Ảnh và Lồng tiếng dùng định mức theo gói."
      actions={
        <Button onClick={openCreate}>
          <Plus className="size-4" />
          Thêm Model mới
        </Button>
      }
    >
      <div className="mb-4 flex flex-wrap gap-2">
        {TASK_TABS.map((tab) => (
          <button
            key={tab.value || 'all'}
            type="button"
            onClick={() => setTaskFilter(tab.value)}
            className={cn(
              'rounded-full border px-3.5 py-1.5 text-xs font-medium transition-colors',
              taskFilter === tab.value
                ? 'border-emerald-600 bg-emerald-600 text-white'
                : 'border-admin-border bg-admin-bg text-admin-fg hover:bg-slate-100',
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {query.isPending ? (
        <div className="flex items-center gap-2 py-12 text-sm text-admin-muted">
          <LoaderCircle className="size-4 animate-spin" />
          Đang tải danh sách AI models...
        </div>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-sm">
              <thead>
                <tr className="border-b border-admin-border bg-slate-50/70 text-xs uppercase text-admin-muted">
                  <th className="px-4 py-3">Tác vụ</th>
                  <th className="px-4 py-3">Model / Mã API</th>
                  <th className="px-4 py-3">Driver</th>
                  <th className="px-4 py-3 text-right">Giá vốn / đơn vị</th>
                  <th className="px-4 py-3 text-right">Credit trừ khách</th>
                  <th className="px-4 py-3 text-center">Trạng thái</th>
                  <th className="px-4 py-3 text-right">Thao tác</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-admin-border">
                {filteredModels.map((m) => (
                  <tr key={m.id} className="hover:bg-slate-50/50">
                    <td className="px-4 py-3">
                      <span className="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
                        {m.task_type || m.model_type}
                      </span>
                      {m.is_default_for_task && (
                        <span className="ml-1.5 inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                          <Star className="size-3 fill-current" />
                          Mặc định
                        </span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-admin-fg">{m.display_name || m.model_code}</div>
                      <div className="font-mono text-xs text-admin-muted">{m.model_code}</div>
                    </td>
                    <td className="px-4 py-3 text-xs uppercase text-admin-muted">{m.driver_key || m.provider_name}</td>
                    <td className="px-4 py-3 text-right tabular-nums">
                      <div className="font-medium text-admin-fg">{formatPrice(m.provider_cost_vnd)}</div>
                      <div className="text-[11px] text-admin-muted">/ {UNIT_LABELS[m.pricing_unit] ?? m.pricing_unit}</div>
                    </td>
                    <td className="px-4 py-3 text-right font-bold text-emerald-600 tabular-nums">
                      {taskCreditBadgeLabel(m)}
                    </td>
                    <td className="px-4 py-3 text-center">
                      <span
                        className={cn(
                          'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                          m.is_active ? 'bg-emerald-500/15 text-emerald-700' : 'bg-slate-200 text-slate-600',
                        )}
                      >
                        {m.is_active ? 'Đang bật' : 'Đã tắt'}
                      </span>
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex items-center justify-end gap-1">
                        {!m.is_default_for_task && (
                          <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => defaultMutation.mutate(m)}
                            title="Đặt làm mặc định cho tác vụ"
                          >
                            <Star className="size-3.5" />
                          </Button>
                        )}
                        <Button size="sm" variant="ghost" onClick={() => openEdit(m)} title="Chỉnh sửa">
                          <Pencil className="size-3.5" />
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => toggleMutation.mutate(m)}
                          title={m.is_active ? 'Tắt model' : 'Bật model'}
                        >
                          <Power className="size-3.5" />
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => deleteMutation.mutate(m)}
                          title="Xóa model"
                        >
                          <Trash2 className="size-3.5 text-rose-500" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      {modal.open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-lg rounded-2xl border border-admin-border bg-white p-6 shadow-xl">
            <div className="flex items-center justify-between border-b border-admin-border pb-3">
              <div className="flex items-center gap-2">
                <Cpu className="size-5 text-emerald-600" />
                <h2 className="text-lg font-bold text-slate-900">
                  {modal.model ? `Sửa Model: ${modal.model.display_name}` : 'Thêm Model AI mới (No-Code)'}
                </h2>
              </div>
              <button type="button" onClick={() => setModal({ open: false })} className="rounded-lg p-1 text-slate-400 hover:text-slate-700">
                <X className="size-5" />
              </button>
            </div>

            <form className="mt-4 space-y-4" onSubmit={handleSubmit}>
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">1. Chọn Tác vụ</label>
                  <select
                    value={taskType}
                    onChange={(e) => handleTaskChange(e.target.value as AiTaskType)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  >
                    {(modelsData?.task_types ?? []).map((item) => (
                      <option key={item.value} value={item.value}>
                        {item.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">2. Chọn Provider / Driver</label>
                  <select
                    value={driverKey}
                    onChange={(e) => handleDriverChange(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  >
                    {driversForTask.map((d) => (
                      <option key={d.value} value={d.value}>
                        {d.label}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">3. Chọn Model AI</label>
                  <select
                    required
                    value={modelCode}
                    onChange={(e) => handlePresetModelChange(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  >
                    {presetsForSelection.map((preset) => (
                      <option key={preset.model_code} value={preset.model_code}>
                        {preset.display_name}
                      </option>
                    ))}
                    {modelCode !== '' && !presetsForSelection.some((p) => p.model_code === modelCode) && (
                      <option value={modelCode}>{displayName || modelCode}</option>
                    )}
                  </select>
                  <p className="mt-1 text-[11px] text-slate-500">
                    {selectedPreset?.description
                      ? selectedPreset.description
                      : 'Tự động đồng bộ model kỹ thuật theo nhà cung cấp đã chọn.'}
                  </p>
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Tên hiển thị</label>
                  <input
                    required
                    value={displayName}
                    onChange={(e) => setDisplayName(e.target.value)}
                    placeholder="vd: Cloudflare Flux 2 Dev"
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">4. Giá vốn (VNĐ)</label>
                  <input
                    type="number"
                    min="0"
                    step="1"
                    required
                    value={providerCostVnd}
                    onChange={(e) => setProviderCostVnd(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Đơn vị tính</label>
                  <select
                    value={pricingUnit}
                    onChange={(e) => setPricingUnit(e.target.value as typeof pricingUnit)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  >
                    {Object.entries(UNIT_LABELS).map(([k, label]) => (
                      <option key={k} value={k}>
                        {label}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">Biên LN riêng (%)</label>
                  <input
                    type="number"
                    min="0"
                    max="95"
                    step="0.5"
                    value={marginPctStr}
                    onChange={(e) => setMarginPctStr(e.target.value)}
                    placeholder={`${Math.round(defaultMargin * 100)}%`}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                </div>
              </div>

              {parsedCostNum <= 0 && taskType === 'video' && (
                <div>
                  <label className="mb-1 block text-xs font-semibold text-slate-700">
                    Điểm sáng tạo cố định thu của User (khi nhà cung cấp 0đ)
                  </label>
                  <input
                    type="number"
                    min="0"
                    step="1"
                    value={manualCredits}
                    onChange={(e) => setManualCredits(e.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                  />
                  <p className="mt-1 text-[11px] text-slate-500">
                    Cho phép thu Điểm sáng tạo theo bảng giá dự án dù model nhà cung cấp miễn phí (vd: 10 Điểm / 5 giây).
                  </p>
                </div>
              )}

              <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-slate-800">
                5. Điểm sáng tạo áp dụng cho người dùng:{' '}
                <strong className="text-base text-emerald-700">
                  {taskPreviewCreditText(taskType, previewCredits, pricingUnit)}
                </strong>
              </div>

              <label className="flex cursor-pointer items-center gap-2 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={isDefault}
                  onChange={(e) => setIsDefault(e.target.checked)}
                  className="size-4 accent-emerald-600"
                />
                <span>Đặt làm model mặc định cho tác vụ này</span>
              </label>

              <div className="flex justify-end gap-2 pt-2">
                <Button type="button" variant="secondary" onClick={() => setModal({ open: false })}>
                  Hủy
                </Button>
                <Button type="submit" disabled={saveMutation.isPending}>
                  {saveMutation.isPending && <LoaderCircle className="size-4 animate-spin" />}
                  Lưu cấu hình Model
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </AdminPage>
  )
}

export default AdminAiModels
