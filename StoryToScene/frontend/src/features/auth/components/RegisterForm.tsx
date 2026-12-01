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
/** Nơi hiện thông báo "chưa kết nối máy chủ" – ngay dưới nút vừa bấm. */
type NoticeAt = string | null

/** Nút hiện/ẩn mật khẩu nằm trong ô nhập. */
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
  const {
    register: registerAccount,
    loginWithGoogle,
    verifyEmail,
    resendOtp,
  } = useAuth()
  const id = useId()
  const [notice, setNotice] = useState<NoticeAt>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('error')
  const [showPassword, setShowPassword] = useState(false)
  const [showConfirm, setShowConfirm] = useState(false)
  const [stage, setStage] = useState<'details' | 'verify'>('details')
  const [pendingEmail, setPendingEmail] = useState('')
  const [twoFactorToken, setTwoFactorToken] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const { register, handleSubmit, control, formState, trigger, setError, setFocus, getValues } = useForm<RegisterValues>({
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

  async function beginRegistration(values: RegisterValues) {
    setNotice(null)
    setSubmitting(true)
    try {
      const response = await registerAccount({
        name: values.fullName,
        email: values.email,
        password: values.password,
        password_confirmation: values.confirmPassword,
      })
      setPendingEmail(response.email)
      setStage('verify')
      setNotice('Mã xác minh đã được gửi đến email của bạn.')
      setNoticeTone('info')
    } catch (error) {
      showApiFailure(error, 'Không thể kết nối máy chủ.')
    } finally {
      setSubmitting(false)
    }
  }

  /** Tạo tài khoản để gửi mã; sau đó nút này sẽ gọi endpoint gửi lại OTP. */
  const sendCode = async () => {
    setNotice(null)
    if (stage === 'details') {
      const valid = await trigger(['fullName', 'email', 'password', 'confirmPassword', 'agree'])
      if (!valid) {
        setFocus('email')
        return
      }
      await beginRegistration(getValues())
      return
    }

    setSubmitting(true)
    try {
      const response = await resendOtp(pendingEmail)
      setNotice(response.message)
      setNoticeTone('info')
    } catch (error) {
      showApiFailure(error, 'Không thể gửi lại mã xác minh.')
    } finally {
      setSubmitting(false)
    }
  }

  const handleGoogleCredential = async (credential: string) => {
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

  const submitAccount = async (values: RegisterValues) => {
    setNotice(null)
    if (stage === 'details') {
      await beginRegistration(values)
      return
    }

    if (!/^\d{6}$/.test(values.code)) {
      setError('code', { type: 'manual', message: 'Mã xác minh phải gồm 6 chữ số.' })
      return
    }

    setSubmitting(true)
    try {
      await verifyEmail(pendingEmail, values.code)
      navigate(authRoutes.dashboard, { replace: true })
    } catch (error) {
      showApiFailure(error, 'Không thể xác minh email.')
    } finally {
      setSubmitting(false)
    }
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

  const codeLabelId = `${id}-code-label`

  return (
    <form noValidate onSubmit={handleSubmit(submitAccount)}>
      {stage === 'details' && <div className="flex flex-col gap-4">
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
      </div>}

      {/* Xác minh email */}
      <fieldset className="mt-5 rounded-2xl border border-jade-100 bg-jade-50/40 p-4 sm:p-5">
        <legend className="sr-only">Xác minh email</legend>
        {stage === 'verify' && (
          <p className="mb-3 text-sm leading-5 text-slate-600">
            Nhập mã gồm {OTP_LENGTH} chữ số đã gửi đến <strong className="text-slate-800">{pendingEmail}</strong>.
          </p>
        )}
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3">
            <MailCheck aria-hidden="true" className="mt-0.5 size-6 shrink-0 text-jade-600" strokeWidth={1.75} />
            <div>
              <p className="text-sm leading-5 font-semibold text-slate-800">Xác minh email</p>
              <p className="mt-0.5 text-xs leading-5 text-slate-500">
                {stage === 'verify' ? 'Mã xác minh được gửi qua email.' : `Nhấn gửi mã để nhận mã xác minh ${OTP_LENGTH} số qua email.`}
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={sendCode}
            disabled={submitting}
            className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-lg bg-jade-700 px-4 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-jade-800 focus-visible:ring-3 focus-visible:ring-jade-500/40 focus-visible:outline-none"
          >
            <Send aria-hidden="true" className="size-4" />
            {submitting ? 'Đang gửi...' : stage === 'verify' ? 'Gửi lại mã' : 'Tạo tài khoản và gửi mã'}
          </button>
        </div>

        <p id={codeLabelId} className="mt-4 mb-2 text-sm leading-5 font-semibold text-slate-800">
          {stage === 'verify' ? 'Nhập mã xác minh' : 'Mã xác minh'}
          <span aria-hidden="true" className="ml-0.5 text-rose-500">
            *
          </span>
        </p>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="min-w-0 flex-1">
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
                disabled={stage !== 'verify'}
                invalid={!!errors.code}
                describedBy={errors.code ? `${id}-code-error` : undefined}
              />
              )}
            />
          </div>
        </div>
        {errors.code && (
          <p id={`${id}-code-error`} className="mt-1.5 text-xs leading-4 text-rose-600">
            {errors.code.message}
          </p>
        )}
      </fieldset>

      {/* Điều khoản */}
      {stage === 'details' && <div className="mt-5">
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
      </div>}

      <PrimaryButton
        type="submit"
        disabled={submitting}
        className="mt-5 h-[52px] gap-2 rounded-xl bg-jade-700 text-base shadow-[0_12px_24px_-12px_rgb(3_108_69/0.7)] hover:bg-jade-800"
      >
        {submitting
          ? stage === 'verify' ? 'Đang xác minh...' : 'Đang đăng ký...'
          : stage === 'verify' ? 'Xác minh email và tiếp tục' : 'Đăng ký tài khoản'}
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

      {stage === 'details' && <p className="mt-6 text-center text-[15px] leading-6 text-slate-700">
        Đã có tài khoản?{' '}
        <Link to={authRoutes.login} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
          Đăng nhập ngay
        </Link>
      </p>}
    </form>
  )
}
