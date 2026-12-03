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
import { isApiError } from '@/lib/api'
import { OtpInput } from './OtpInput'
import { PasswordStrength } from './PasswordStrength'
import { TwoFactorVerificationForm } from './TwoFactorVerificationForm'

const MIN_PASSWORD = 10
const OTP_LENGTH = 6
const OTP_PATTERN = /^\d{6}$/

const registerSchema = z
  .object({
    fullName: z.string().trim().min(2, 'Vui lòng nhập họ và tên.'),
    email: z.email('Vui lòng nhập email hợp lệ.'),
    password: z
      .string()
      .min(MIN_PASSWORD, `Mật khẩu cần tối thiểu ${MIN_PASSWORD} ký tự.`)
      .regex(/[a-z]/, 'Mật khẩu cần có chữ thường.')
      .regex(/[A-Z]/, 'Mật khẩu cần có chữ hoa.')
      .regex(/\d/, 'Mật khẩu cần có chữ số.')
      .regex(/[^A-Za-z0-9]/, 'Mật khẩu cần có ký tự đặc biệt.'),
    confirmPassword: z.string().min(1, 'Vui lòng nhập lại mật khẩu.'),
    code: z.string(),
    agree: z.boolean().refine((v) => v, 'Bạn cần đồng ý Điều khoản sử dụng và Chính sách bảo mật.'),
  })
  .refine((v) => v.password === v.confirmPassword, {
    path: ['confirmPassword'],
    message: 'Mật khẩu xác nhận không khớp.',
  })

type RegisterValues = z.infer<typeof registerSchema>
type Stage = 'details' | 'verify'
type NoticeAt = string | null

function VisibilityToggle({ shown, onToggle }: { shown: boolean; onToggle: () => void }) {
  return (
    <button
      type="button"
      onClick={onToggle}
      aria-label={shown ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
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

  // ⚠️ Đổi tên register → registerAccount NGAY TỪ ĐẦU để không bị shadow bởi useForm
  const { register: registerAccount, loginWithGoogle, verifyEmail, resendOtp } = useAuth()

  const [stage, setStage] = useState<Stage>('details')
  const [pendingEmail, setPendingEmail] = useState('')
  const [twoFactorToken, setTwoFactorToken] = useState<string | null>(null)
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
      setError('code', { type: 'manual', message: 'Mã xác minh phải gồm 6 chữ số.' })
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
        setNotice(response.message || 'Mã xác minh đã được gửi đến email của bạn.')
        setNoticeTone('info')
      } else {
        await verifyEmail(pendingEmail, values.code)  // verifyEmail tự acceptSession + set user
        navigate(`${authRoutes.login}?verified=1&email=${encodeURIComponent(pendingEmail)}`,
        { replace: true },)
      }
    } catch (error) {
      showApiFailure(error, 'Không thể kết nối máy chủ.')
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
      showApiFailure(error, 'Không thể gửi lại mã xác minh.')
    } finally {
      setResending(false)
    }
  }

  async function handleGoogleCredential(credential: string) {
    if (!agreed) {
      setError('agree', { message: 'Bạn cần đồng ý Điều khoản sử dụng và Chính sách bảo mật trước khi đăng ký bằng Google.' })
      setFocus('agree')
      return
    }
    setNotice(null)
    try {
      const result = await loginWithGoogle(credential)
      if ('requires_2fa' in result) {
        setTwoFactorToken(result.two_factor_token)
        return
      }
      navigate(authRoutes.dashboard, { replace: true })
    } catch (error) {
      showApiFailure(error, 'Google từ chối đăng ký.')
    }
  }

  function backToDetails() {
    setStage('details')
    setNotice(null)
    setPendingEmail('')
  }

  if (twoFactorToken) {
    return (
      <TwoFactorVerificationForm
        token={twoFactorToken}
        onComplete={() => navigate(authRoutes.dashboard, { replace: true })}
        onCancel={() => setTwoFactorToken(null)}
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
            label="Họ và tên"
            requiredMark
            aria-required
            leadingIcon={UserRound}
            type="text"
            autoComplete="name"
            placeholder="Nguyễn Văn A"
            error={errors.fullName?.message}
            {...register('fullName')}
          />
          <TextField
            id={`${id}-email`}
            label="Email"
            requiredMark
            aria-required
            leadingIcon={Mail}
            type="email"
            autoComplete="email"
            placeholder="ten@example.com"
            error={errors.email?.message}
            {...register('email')}
          />
          <div>
            <TextField
              id={`${id}-password`}
              label="Mật khẩu"
              requiredMark
              aria-required
              leadingIcon={Lock}
              type={showPassword ? 'text' : 'password'}
              autoComplete="new-password"
              placeholder={`Tối thiểu ${MIN_PASSWORD} ký tự`}
              error={errors.password?.message}
              endAdornment={<VisibilityToggle shown={showPassword} onToggle={() => setShowPassword((v) => !v)} />}
              {...register('password')}
            />
            <PasswordStrength id={`${id}-strength`} password={password} />
          </div>
          <TextField
            id={`${id}-confirm`}
            label="Xác nhận mật khẩu"
            requiredMark
            aria-required
            leadingIcon={Lock}
            type={showConfirm ? 'text' : 'password'}
            autoComplete="new-password"
            placeholder="Nhập lại mật khẩu"
            error={errors.confirmPassword?.message}
            endAdornment={<VisibilityToggle shown={showConfirm} onToggle={() => setShowConfirm((v) => !v)} />}
            {...register('confirmPassword')}
          />
        </div>
      )}

      {/* ─── Stage 2: nhập OTP ─── */}
      {stage === 'verify' && (
        <fieldset className="rounded-2xl border border-jade-100 bg-jade-50/40 p-4 sm:p-5">
          <legend className="sr-only">Xác minh email</legend>

          <div className="flex items-start gap-3">
            <MailCheck aria-hidden="true" className="mt-0.5 size-6 shrink-0 text-jade-600" strokeWidth={1.75} />
            <div>
              <p className="text-sm leading-5 font-semibold text-slate-800">Xác minh email</p>
              <p className="mt-0.5 text-xs leading-5 text-slate-500">
                Nhập mã gồm {OTP_LENGTH} chữ số đã gửi đến{' '}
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
              {resending ? 'Đang gửi...' : 'Gửi lại mã'}
            </button>
            <button
              type="button"
              onClick={backToDetails}
              disabled={submitting}
              className="text-sm font-medium text-slate-600 hover:text-slate-800 hover:underline disabled:opacity-60"
            >
              Đổi email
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
              Tôi đồng ý với{' '}
              <ActionLink href={siteLinks.terms} className="font-semibold text-jade-700 hover:underline">
                Điều khoản sử dụng
              </ActionLink>{' '}
              và{' '}
              <ActionLink href={siteLinks.privacy} className="font-semibold text-jade-700 hover:underline">
                Chính sách bảo mật
              </ActionLink>{' '}
              của StoryToScene.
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
            ? 'Đang xác minh...'
            : 'Đang đăng ký...'
          : stage === 'verify'
            ? 'Xác minh email và tiếp tục'
            : 'Đăng ký tài khoản'}
        <ArrowRight aria-hidden="true" className="size-5" />
      </PrimaryButton>

      {notice && <FormNotice tone={noticeTone}>{notice}</FormNotice>}

      {stage === 'details' && (
        <>
          <OrDivider label="Hoặc" />
          <GoogleLoginButton
            className="h-[52px] gap-3 rounded-xl text-base font-semibold [&_svg]:size-5"
            onCredential={handleGoogleCredential}
            onFailure={setNotice}
          />
        </>
      )}

      {stage === 'details' && (
        <p className="mt-6 text-center text-[15px] leading-6 text-slate-700">
          Đã có tài khoản?{' '}
          <Link to={authRoutes.login} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
            Đăng nhập ngay
          </Link>
        </p>
      )}
    </form>
  )
}