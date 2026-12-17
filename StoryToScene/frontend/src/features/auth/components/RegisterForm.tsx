// src/features/auth/components/RegisterForm.tsx
import { useId, useState } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { ArrowRight, Eye, EyeOff, Lock, Mail, MailCheck, Send, UserRound } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import { z } from 'zod'
import { siteLinks } from '@/config/site-links'
import { ActionLink } from '@/features/home/components/shared/ActionLink'
import { authRoutes } from '../auth-config'
import { FormNotice, OrDivider, PrimaryButton, TextField } from './FormControls'
import { GoogleLoginButton } from './GoogleLoginButton'
import { useAuth } from '@/auth/useAuth'
import { getT, useT } from '@/i18n'
import { isApiError } from '@/lib/api'
import { OtpInput } from './OtpInput'
import { PasswordStrength } from './PasswordStrength'
import { TwoFactorVerificationForm } from './TwoFactorVerificationForm'

const MIN_PASSWORD = 10
const OTP_LENGTH = 6
const OTP_PATTERN = /^\d{6}$/

const registerSchema = z
  .object({
    // Thông báo lỗi là hàm → đọc theo ngôn ngữ hiện tại lúc kiểm tra.
    fullName: z.string().trim().min(2, { error: () => getT().auth.validation.fullName }),
    email: z.email({ error: () => getT().auth.validation.email }),
    password: z
      .string()
      .min(MIN_PASSWORD, { error: () => getT().auth.validation.passwordMin(MIN_PASSWORD) })
      .regex(/[a-z]/, { error: () => getT().auth.validation.passwordLower })
      .regex(/[A-Z]/, { error: () => getT().auth.validation.passwordUpper })
      .regex(/\d/, { error: () => getT().auth.validation.passwordDigit })
      .regex(/[^A-Za-z0-9]/, { error: () => getT().auth.validation.passwordSpecial }),
    confirmPassword: z.string().min(1, { error: () => getT().auth.validation.confirmRequired }),
    code: z.string(),
    agree: z.boolean().refine((v) => v, { error: () => getT().auth.validation.agree }),
  })
  .refine((v) => v.password === v.confirmPassword, {
    path: ['confirmPassword'],
    error: () => getT().auth.validation.confirmMismatch,
  })

type RegisterValues = z.infer<typeof registerSchema>
type Stage = 'details' | 'verify'
type NoticeAt = string | null

function VisibilityToggle({ shown, onToggle }: { shown: boolean; onToggle: () => void }) {
  return (
    <button
      type="button"
      onClick={onToggle}
      aria-label={shown ? getT().auth.form.hidePassword : getT().auth.form.showPassword}
      aria-pressed={shown}
      className="flex size-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none"
    >
      {shown ? <Eye aria-hidden="true" className="size-5" /> : <EyeOff aria-hidden="true" className="size-5" />}
    </button>
  )
}

export function RegisterForm() {
  const navigate = useNavigate()
  const id = useId()
  const t = useT()
  const f = t.auth.form

  // ⚠️ Đổi tên register → registerAccount NGAY TỪ ĐẦU để không bị shadow bởi useForm
  const { register: registerAccount, loginWithGoogle, verifyEmail, resendOtp } = useAuth()

  const [stage, setStage] = useState<Stage>('details')
  const [pendingEmail, setPendingEmail] = useState('')
  const [twoFactorPending, setTwoFactorPending] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [resending, setResending] = useState(false)
  const [notice, setNotice] = useState<NoticeAt>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('error')
  const [showPassword, setShowPassword] = useState(false)
  const [showConfirm, setShowConfirm] = useState(false)

  const { register, handleSubmit, control, formState, setError, setFocus } = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: { fullName: '', email: '', password: '', confirmPassword: '', code: '', agree: false },
  })
  const { errors } = formState
  const password = useWatch({ control, name: 'password' })
  const agreed = useWatch({ control, name: 'agree' })

  function showApiFailure(error: unknown, fallback: string) {
    if (!isApiError(error)) {
      setNotice(fallback)
      setNoticeTone('error')
      return
    }
    // Backend dùng `name` / `password_confirmation` / `otp`; form dùng tên khác → map
    const fieldMap: Record<string, keyof RegisterValues> = {
      name: 'fullName',
      email: 'email',
      password: 'password',
      password_confirmation: 'confirmPassword',
      otp: 'code',
    }
    for (const [field, messages] of Object.entries(error.fieldErrors ?? {})) {
      const formField = fieldMap[field]
      const message = messages[0]
      if (formField && message) setError(formField, { type: 'server', message })
    }
    setNotice(error.message)
    setNoticeTone('error')
  }

  /**
   * 1 entry duy nhất cho submit — tuỳ stage mà gọi API khác nhau:
   * - stage 'details' → POST /auth/register
   * - stage 'verify'  → POST /auth/verify-email
   */
  async function submitAccount(values: RegisterValues) {
    setNotice(null)

    if (stage === 'verify' && !OTP_PATTERN.test(values.code)) {
      setError('code', { type: 'manual', message: t.auth.validation.otpLength })
      return
    }

    setSubmitting(true)
    try {
      if (stage === 'details') {
        const response = await registerAccount({
          name: values.fullName.trim(),
          email: values.email.trim(),
          password: values.password,
          password_confirmation: values.confirmPassword,
        })
        setPendingEmail(response.email)
        setStage('verify')
        setNotice(response.message || f.codeSent)
        setNoticeTone('info')
      } else {
        await verifyEmail(pendingEmail, values.code)
        navigate(`${authRoutes.login}?verified=1&email=${encodeURIComponent(pendingEmail)}`,
        { replace: true },)
      }
    } catch (error) {
      showApiFailure(error, f.serverUnreachable)
    } finally {
      setSubmitting(false)
    }
  }

  /** Chỉ dùng ở stage 'verify' — gửi lại OTP cho email đang chờ. */
  async function resendVerificationCode() {
    if (!pendingEmail || resending) return
    setNotice(null)
    setResending(true)
    try {
      const response = await resendOtp(pendingEmail)  // authService.resendOtp → POST /auth/resend-otp
      setNotice(response.message)
      setNoticeTone('info')
    } catch (error) {
      showApiFailure(error, f.resendFailed)
    } finally {
      setResending(false)
    }
  }

  async function handleGoogleCredential(credential: string) {
    if (!agreed) {
      setError('agree', { message: t.auth.validation.agreeGoogle })
      setFocus('agree')
      return
    }
    setNotice(null)
    try {
      const result = await loginWithGoogle(credential)
      if ('requires_2fa' in result) {
        setTwoFactorPending(true)
        return
      }
      navigate(authRoutes.dashboard, { replace: true })
    } catch (error) {
      showApiFailure(error, f.googleRejectedRegister)
    }
  }

  function backToDetails() {
    setStage('details')
    setNotice(null)
    setPendingEmail('')
  }

  if (twoFactorPending) {
    return (
      <TwoFactorVerificationForm
        onComplete={() => navigate(authRoutes.dashboard, { replace: true })}
        onCancel={() => setTwoFactorPending(false)}
      />
    )
  }

  const codeErrorId = `${id}-code-error`

  return (
    <form noValidate onSubmit={handleSubmit(submitAccount)}>
      {/* ─── Stage 1: điền thông tin ─── */}
      {stage === 'details' && (
        <div className="flex flex-col gap-4">
          <TextField
            id={`${id}-name`}
            label={f.fullName}
            requiredMark
            aria-required
            leadingIcon={UserRound}
            type="text"
            autoComplete="name"
            placeholder={f.fullNamePlaceholder}
            error={errors.fullName?.message}
            {...register('fullName')}
          />
          <TextField
            id={`${id}-email`}
            label={f.email}
            requiredMark
            aria-required
            leadingIcon={Mail}
            type="email"
            autoComplete="email"
            placeholder={f.emailPlaceholder}
            error={errors.email?.message}
            {...register('email')}
          />
          <div>
            <TextField
              id={`${id}-password`}
              label={f.password}
              requiredMark
              aria-required
              leadingIcon={Lock}
              type={showPassword ? 'text' : 'password'}
              autoComplete="new-password"
              placeholder={f.passwordMinPlaceholder(MIN_PASSWORD)}
              error={errors.password?.message}
              endAdornment={<VisibilityToggle shown={showPassword} onToggle={() => setShowPassword((v) => !v)} />}
              {...register('password')}
            />
            <PasswordStrength id={`${id}-strength`} password={password} />
          </div>
          <TextField
            id={`${id}-confirm`}
            label={f.confirmPassword}
            requiredMark
            aria-required
            leadingIcon={Lock}
            type={showConfirm ? 'text' : 'password'}
            autoComplete="new-password"
            placeholder={f.confirmPlaceholder}
            error={errors.confirmPassword?.message}
            endAdornment={<VisibilityToggle shown={showConfirm} onToggle={() => setShowConfirm((v) => !v)} />}
            {...register('confirmPassword')}
          />
        </div>
      )}

      {/* ─── Stage 2: nhập OTP ─── */}
      {stage === 'verify' && (
        <fieldset className="rounded-2xl border border-jade-100 bg-jade-50/40 p-4 sm:p-5">
          <legend className="sr-only">{f.verifyEmail}</legend>

          <div className="flex items-start gap-3">
            <MailCheck aria-hidden="true" className="mt-0.5 size-6 shrink-0 text-jade-600" strokeWidth={1.75} />
            <div>
              <p className="text-sm leading-5 font-semibold text-slate-800">{f.verifyEmail}</p>
              <p className="mt-0.5 text-xs leading-5 text-slate-500">
                {f.enterCodeSentTo(OTP_LENGTH)}{' '}
                <strong className="text-slate-800">{pendingEmail}</strong>.
              </p>
            </div>
          </div>

          <div className="mt-4">
            <Controller
              control={control}
              name="code"
              render={({ field }) => (
                <OtpInput
                  id={`${id}-code`}
                  length={OTP_LENGTH}
                  value={field.value}
                  onChange={field.onChange}
                  onBlur={field.onBlur}
                  invalid={!!errors.code}
                  describedBy={errors.code ? codeErrorId : undefined}
                />
              )}
            />
            {errors.code && (
              <p id={codeErrorId} className="mt-1.5 text-xs leading-4 text-rose-600">
                {errors.code.message}
              </p>
            )}
          </div>

          <div className="mt-4 flex flex-wrap items-center gap-3">
            <button
              type="button"
              onClick={resendVerificationCode}
              disabled={resending || submitting}
              className="inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-jade-200 bg-white px-3 text-sm font-semibold text-jade-700 transition-colors hover:bg-jade-50 disabled:cursor-not-allowed disabled:opacity-60"
            >
              <Send aria-hidden="true" className="size-4" />
              {resending ? f.sending : f.resendCode}
            </button>
            <button
              type="button"
              onClick={backToDetails}
              disabled={submitting}
              className="text-sm font-medium text-slate-600 hover:text-slate-800 hover:underline disabled:opacity-60"
            >
              {f.changeEmail}
            </button>
          </div>
        </fieldset>
      )}

      {/* ─── Checkbox điều khoản (chỉ stage details) ─── */}
      {stage === 'details' && (
        <div className="mt-5">
          <label htmlFor={`${id}-agree`} className="flex cursor-pointer items-start gap-3 text-sm leading-5 text-slate-700">
            <input
              id={`${id}-agree`}
              type="checkbox"
              aria-invalid={errors.agree ? true : undefined}
              aria-describedby={errors.agree ? `${id}-agree-error` : undefined}
              className="mt-0.5 size-5 shrink-0 cursor-pointer rounded accent-jade-600"
              {...register('agree')}
            />
            <span>
              {f.agreeLead}{' '}
              <ActionLink href={siteLinks.terms} className="font-semibold text-jade-700 hover:underline">
                {f.terms}
              </ActionLink>{' '}
              {f.and}{' '}
              <ActionLink href={siteLinks.privacy} className="font-semibold text-jade-700 hover:underline">
                {f.privacy}
              </ActionLink>{' '}
              {f.agreeTail}
            </span>
          </label>
          {errors.agree && (
            <p id={`${id}-agree-error`} className="mt-1.5 text-xs leading-4 text-rose-600">
              {errors.agree.message}
            </p>
          )}
        </div>
      )}

      {/* ─── Nút submit chính (đổi text theo stage) ─── */}
      <PrimaryButton
        type="submit"
        disabled={submitting}
        className="mt-5 h-[52px] gap-2 rounded-xl bg-jade-700 text-base shadow-[0_12px_24px_-12px_rgb(3_108_69/0.7)] hover:bg-jade-800"
      >
        {submitting
          ? stage === 'verify'
            ? f.verifying
            : f.registering
          : stage === 'verify'
            ? f.verifyAndContinue
            : f.registerAccount}
        <ArrowRight aria-hidden="true" className="size-5" />
      </PrimaryButton>

      {notice && <FormNotice tone={noticeTone}>{notice}</FormNotice>}

      {stage === 'details' && (
        <>
          <OrDivider label={f.orLower} />
          <GoogleLoginButton
            className="h-[52px] gap-3 rounded-xl text-base font-semibold [&_svg]:size-5"
            onCredential={handleGoogleCredential}
            onFailure={setNotice}
          />
        </>
      )}

      {stage === 'details' && (
        <p className="mt-6 text-center text-[15px] leading-6 text-slate-700">
          {f.hasAccount}{' '}
          <Link to={authRoutes.login} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
            {f.loginNow}
          </Link>
        </p>
      )}
    </form>
  )
}