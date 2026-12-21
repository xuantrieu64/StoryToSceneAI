import { useId, type ReactNode } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { Switch } from '@base-ui/react/switch'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import {
  BadgeDollarSign,
  CalendarClock,
  Hash,
  LoaderCircle,
  PackagePlus,
  PencilLine,
  Save,
  Sparkles,
  Tag,
  Type,
  type LucideIcon,
} from 'lucide-react'
import { Controller, useForm, useWatch, type UseFormRegisterReturn } from 'react-hook-form'
import { toast } from 'sonner'
import { z } from 'zod'
import { getT, useT } from '@/i18n'
import { apiErrorMessage, apiFieldErrors } from '@/lib/api'
import { cn } from '@/lib/utils'
import { createPlan, planKeys, updatePlan, type AdminPlan, type PlanInput } from '../../api/plans-api'
import {
  aiLimitFields,
  formatDuration,
  formatNumber,
  formatPrice,
  projectLimitFields,
  type LimitField,
} from '../../lib/plan-format'
import {
  AdminDialog,
  AdminDialogBody,
  AdminDialogFooter,
  dialogPrimaryButton,
  dialogSecondaryButton,
} from './AdminDialog'

/** Giới hạn kiểu `int` 32-bit của SQL. */
const INT_MAX = 2_147_483_647
/** decimal(12,2) → phần nguyên tối đa 10 chữ số. */
const PRICE_MAX = 9_999_999_999

/** Thông báo lỗi là hàm → đọc theo ngôn ngữ hiện tại lúc kiểm tra. */
const formT = () => getT().admin.plans.form
type NumericField = keyof ReturnType<typeof formT>['fields']

const integer = (field: NumericField, min: number, max = INT_MAX) => {
  const label = () => formT().fields[field]
  const v = () => formT().validation
  return z
    .number({ error: () => v().required(label()) })
    .int({ error: () => v().integer(label()) })
    .min(min, { error: () => (min === 0 ? v().nonNegative(label()) : v().min(label(), formatNumber(min))) })
    .max(max, { error: () => v().max(label(), formatNumber(max)) })
}

const planSchema = z
  .object({
    code: z
      .string()
      .trim()
      .min(1, { error: () => formT().validation.codeRequired })
      .max(50, { error: () => formT().validation.codeMax })
      .regex(/^[a-z0-9_-]+$/, { error: () => formT().validation.codeFormat }),
    name: z
      .string()
      .trim()
      .min(1, { error: () => formT().validation.nameRequired })
      .max(100, { error: () => formT().validation.nameMax }),
    price_vnd: integer('price', 0, PRICE_MAX),
    duration_days: integer('duration', 0, 3650),
    is_active: z.boolean(),
    max_active_projects: integer('projects', 1),
    max_story_words: integer('words', 1),
    max_script_chars: integer('scriptChars', 1),
    daily_ai_chats_limit: integer('aiChats', 0),
    daily_std_images_limit: integer('stdImages', 0),
    daily_prem_images_limit: integer('premImages', 0),
    voice_chars_per_cycle: integer('voiceChars', 0),
    included_video_credits: integer('videoCredits', 0),
  })
  .refine((data) => data.price_vnd <= 0 || data.duration_days >= 1, {
    path: ['duration_days'],
    message: formT().validation.paidDurationRequired,
  })

type PlanFormValues = z.infer<typeof planSchema>

/** Giá trị mặc định khi tạo mới – khớp default của bảng `plans`. */
const emptyPlan: PlanFormValues = {
  code: '',
  name: '',
  price_vnd: 0,
  duration_days: 30,
  is_active: true,
  max_active_projects: 1,
  max_story_words: 10_000,
  max_script_chars: 50_000,
  daily_ai_chats_limit: 10,
  daily_std_images_limit: 5,
  daily_prem_images_limit: 0,
  voice_chars_per_cycle: 3_000,
  included_video_credits: 0,
}

function toFormValues(plan: AdminPlan): PlanFormValues {
  return {
    code: plan.code,
    name: plan.name,
    price_vnd: plan.price_vnd,
    duration_days: plan.duration_days,
    is_active: plan.is_active,
    max_active_projects: plan.max_active_projects,
    max_story_words: plan.max_story_words,
    max_script_chars: plan.max_script_chars,
    daily_ai_chats_limit: plan.daily_ai_chats_limit,
    daily_std_images_limit: plan.daily_std_images_limit,
    daily_prem_images_limit: plan.daily_prem_images_limit,
    voice_chars_per_cycle: plan.voice_chars_per_cycle,
    included_video_credits: plan.included_video_credits,
  }
}

type PlanFormDialogProps = {
  open: boolean
  /** null → thêm mới; có giá trị → chỉnh sửa. */
  plan: AdminPlan | null
  onClose: () => void
}

/** Hộp thoại Thêm / Chỉnh sửa gói cước. */
export function PlanFormDialog({ open, plan, onClose }: PlanFormDialogProps) {
  const p = useT().admin.plans
  const f = p.form
  const editing = plan !== null
  return (
    <AdminDialog
      open={open}
      onClose={onClose}
      icon={
        editing ? (
          <PencilLine aria-hidden="true" className="size-5" />
        ) : (
          <PackagePlus aria-hidden="true" className="size-5" />
        )
      }
      title={editing ? f.editTitle(plan.name) : f.addTitle}
      description={editing ? p.codeAndId(plan.code, plan.id) : f.addDescription}
    >
      {/* key: mỗi lần mở với gói khác → form khởi tạo lại giá trị */}
      {open && <PlanForm key={plan?.id ?? 'new'} plan={plan} onDone={onClose} />}
    </AdminDialog>
  )
}

function PlanForm({ plan, onDone }: { plan: AdminPlan | null; onDone: () => void }) {
  const t = useT()
  const p = t.admin.plans
  const f = p.form
  const id = useId()
  const queryClient = useQueryClient()
  const isDefaultFree = Boolean(plan && (plan.is_default_free || plan.code.toLowerCase() === 'free'))

  const { register, handleSubmit, control, setError, formState } = useForm<PlanFormValues>({
    resolver: zodResolver(planSchema),
    defaultValues: plan ? toFormValues(plan) : emptyPlan,
    mode: 'onTouched',
  })
  const { errors, isDirty } = formState

  const save = useMutation({
    mutationFn: (values: PlanInput) => (plan ? updatePlan(plan.id, values) : createPlan(values)),
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: planKeys.all })
      queryClient.invalidateQueries({ queryKey: ['plans'] })
      toast.success(plan ? f.updated(saved.name) : f.added(saved.name))
      onDone()
    },
    onError: (err) => {
      for (const [field, message] of Object.entries(apiFieldErrors(err))) {
        if (field in emptyPlan) setError(field as keyof PlanFormValues, { message })
      }
      toast.error(apiErrorMessage(err, f.saveFailed))
    },
  })

  const [price, duration] = useWatch({ control, name: ['price_vnd', 'duration_days'] })
  const num = (name: keyof PlanFormValues) => register(name, { valueAsNumber: true })

  return (
    <form
      noValidate
      onSubmit={handleSubmit((values) => save.mutate(values))}
      className="flex min-h-0 flex-1 flex-col"
    >
      <AdminDialogBody>
        <div className="flex flex-col gap-6">
          <FormSection title={f.basics} icon={Tag}>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <FormField
                id={`${id}-code`}
                label={f.code}
                icon={Hash}
                required
                error={errors.code?.message}
                hint={isDefaultFree ? f.defaultFreeCodeHint : f.codeHint}
              >
                <input
                  id={`${id}-code`}
                  autoComplete="off"
                  spellCheck={false}
                  readOnly={isDefaultFree}
                  placeholder={f.codePlaceholder}
                  className={cn(inputClass, 'pl-9 font-mono', isDefaultFree && 'cursor-not-allowed bg-slate-100 text-slate-500')}
                  aria-invalid={!!errors.code}
                  {...register('code')}
                />
              </FormField>
              <FormField id={`${id}-name`} label={f.name} icon={Type} required error={errors.name?.message}>
                <input
                  id={`${id}-name`}
                  autoComplete="off"
                  placeholder={f.namePlaceholder}
                  className={cn(inputClass, 'pl-9')}
                  aria-invalid={!!errors.name}
                  {...register('name')}
                />
              </FormField>
              <FormField
                id={`${id}-price`}
                label={f.price}
                icon={BadgeDollarSign}
                unit="₫"
                required
                error={errors.price_vnd?.message}
                hint={isDefaultFree ? p.defaultFreeProtected : Number.isFinite(price) ? f.priceDisplay(formatPrice(price)) : f.priceHint}
              >
                <input
                  id={`${id}-price`}
                  {...numberInputProps}
                  step={1000}
                  readOnly={isDefaultFree}
                  className={cn(inputClass, 'pr-9 pl-9', isDefaultFree && 'cursor-not-allowed bg-slate-100 text-slate-500')}
                  aria-invalid={!!errors.price_vnd}
                  {...num('price_vnd')}
                />
              </FormField>
              <FormField
                id={`${id}-duration`}
                label={f.duration}
                icon={CalendarClock}
                unit={f.durationUnit}
                required
                error={errors.duration_days?.message}
                hint={Number.isFinite(duration) ? formatDuration(duration, true) : f.durationHint}
              >
                <input
                  id={`${id}-duration`}
                  {...numberInputProps}
                  min={0}
                  className={cn(inputClass, 'pr-14 pl-9')}
                  aria-invalid={!!errors.duration_days}
                  {...num('duration_days')}
                />
              </FormField>
            </div>

            <Controller
              control={control}
              name="is_active"
              render={({ field }) => (
                <label
                  htmlFor={`${id}-active`}
                  className={cn(
                    'mt-4 flex items-center justify-between gap-4 rounded-xl bg-admin-bg px-4 py-3 ring-1 ring-admin-border',
                    isDefaultFree ? 'cursor-not-allowed opacity-80' : 'cursor-pointer',
                  )}
                >
                  <span>
                    <span className="block text-sm font-semibold text-slate-800">{f.active}</span>
                    <span className="block text-xs leading-5 text-admin-muted">
                      {isDefaultFree ? p.defaultFreeProtected : field.value ? f.activeOn : f.activeOff}
                    </span>
                  </span>
                  <Switch.Root
                    id={`${id}-active`}
                    disabled={isDefaultFree}
                    checked={field.value}
                    onCheckedChange={(checked) => field.onChange(checked)}
                    className="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full bg-slate-300 p-0.5 transition-colors focus-visible:ring-2 focus-visible:ring-admin-primary/40 focus-visible:outline-none disabled:cursor-not-allowed data-[checked]:bg-admin-primary"
                  >
                    <Switch.Thumb className="size-5 rounded-full bg-admin-card shadow transition-transform data-[checked]:translate-x-5" />
                  </Switch.Root>
                </label>
              )}
            />
          </FormSection>

          <FormSection title={p.projectLimits} icon={projectLimitFields[0].icon}>
            <LimitGrid fields={projectLimitFields} idPrefix={id} errors={errors} register={num} />
          </FormSection>

          <FormSection title={p.aiLimits} icon={Sparkles} description={f.aiHint}>
            <LimitGrid fields={aiLimitFields} idPrefix={id} errors={errors} register={num} />
          </FormSection>
        </div>
      </AdminDialogBody>

      <AdminDialogFooter>
        <span className="mr-auto text-xs text-slate-400 max-sm:hidden">
          <span className="text-red-500">*</span> {f.required}
        </span>
        <button type="button" onClick={onDone} className={dialogSecondaryButton}>
          {t.common.cancel}
        </button>
        <button
          type="submit"
          disabled={save.isPending || (plan !== null && !isDirty)}
          className={dialogPrimaryButton}
        >
          {save.isPending ? (
            <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />
          ) : (
            <Save aria-hidden="true" className="size-4" />
          )}
          {save.isPending ? f.saving : plan ? t.common.saveChanges : f.addTitle}
        </button>
      </AdminDialogFooter>
    </form>
  )
}

/* --------------------------------- Phụ trợ --------------------------------- */

const inputClass =
  'h-10 w-full min-w-0 rounded-lg border border-admin-border bg-admin-card px-3 text-sm text-admin-fg outline-none placeholder:text-slate-400 focus:border-admin-primary focus:ring-2 focus:ring-admin-primary/15 aria-[invalid=true]:border-red-400 aria-[invalid=true]:focus:ring-red-500/15 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none'

const numberInputProps = { type: 'number', inputMode: 'numeric', min: 0, step: 1 } as const

function FormSection({
  title,
  description,
  icon: Icon,
  children,
}: {
  title: string
  description?: string
  icon: LucideIcon
  children: ReactNode
}) {
  return (
    <fieldset className="min-w-0">
      <legend className="mb-3 flex w-full items-center gap-2 border-b border-slate-100 pb-2">
        <Icon aria-hidden="true" className="size-4 text-admin-primary-strong" />
        <span className="text-sm font-bold text-admin-fg">{title}</span>
        {description && (
          <span className="ml-auto text-xs font-normal text-slate-400 max-sm:hidden">{description}</span>
        )}
      </legend>
      {children}
    </fieldset>
  )
}

type FormFieldProps = {
  id: string
  label: string
  icon: LucideIcon
  unit?: string
  required?: boolean
  hint?: string
  error?: string
  children: ReactNode
}

function FormField({ id, label, icon: Icon, unit, required, hint, error, children }: FormFieldProps) {
  return (
    <div className="min-w-0">
      <label htmlFor={id} className="mb-1.5 block text-xs font-bold text-slate-700">
        {label} {required && <span className="text-red-500">*</span>}
      </label>
      <div className="relative">
        <Icon
          aria-hidden="true"
          className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
        />
        {children}
        {unit && (
          <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs font-medium text-slate-400">
            {unit}
          </span>
        )}
      </div>
      {error ? (
        <p role="alert" className="mt-1 text-xs leading-5 text-admin-danger">
          {error}
        </p>
      ) : (
        hint && <p className="mt-1 text-xs leading-5 text-slate-400">{hint}</p>
      )}
    </div>
  )
}

function LimitGrid({
  fields,
  idPrefix,
  errors,
  register,
}: {
  fields: LimitField[]
  idPrefix: string
  errors: Partial<Record<keyof PlanFormValues, { message?: string }>>
  register: (name: keyof PlanFormValues) => UseFormRegisterReturn
}) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
      {fields.map((field) => {
        const fieldId = `${idPrefix}-${field.key}`
        const error = errors[field.key]?.message
        return (
          <FormField
            key={field.key}
            id={fieldId}
            label={field.label}
            icon={field.icon}
            unit={field.unit}
            required
            error={error}
          >
            <input
              id={fieldId}
              {...numberInputProps}
              className={cn(inputClass, 'pr-16 pl-9')}
              aria-invalid={!!error}
              {...register(field.key)}
            />
          </FormField>
        )
      })}
    </div>
  )
}
