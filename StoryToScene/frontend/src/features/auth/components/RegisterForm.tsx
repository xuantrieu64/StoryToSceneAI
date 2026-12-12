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

/** Thông báo lỗi là hàm → đọc theo ngôn ngữ hiện tại lúc kiểm tra. */
const v = () => getT().auth.validation

const registerSchema = z
  .object({
    fullName: z.string().trim().min(2, { error: () => v().fullName }),
    email: z.email({ error: () => v().email }),
    password: z
      .string()
      .min(MIN_PASSWORD, { error: () => v().passwordMin(MIN_PASSWORD) })
      .regex(/[a-z]/, { error: () => v().passwordLower })
      .regex(/[A-Z]/, { error: () => v().passwordUpper })
      .regex(/\d/, { error: () => v().passwordDigit })
      .regex(/[^A-Za-z0-9]/, { error: () => v().passwordSpecial }),
    confirmPassword: z.string().min(1, { error: () => v().confirmRequired }),
    code: z.string(),
    agree: z.boolean().refine((value) => value, { error: () => v().agree }),
  })
  .refine((values) => values.password === values.confirmPassword, {
    path: ['confirmPassword'],
    error: () => v().confirmMismatch,
  })

type RegisterValues = z.infer<typeof registerSchema>
/** Nơi hiện thông báo "chưa kết nối máy chủ" – ngay dưới nút vừa bấm. */
type NoticeAt = string | null

/** Nút hiện/ẩn mật khẩu nằm trong ô nhập. */
function VisibilityToggle({ shown, onToggle }: { shown: boolean; onToggle: () => void }) {
  const f = useT().auth.form
  return (
    <button
      type="button"
      onClick={onToggle}
      aria-label={shown ? f.hidePassword : f.showPassword}
      aria-pressed={shown}
      className="flex size-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none"
    >
      {shown ? <Eye aria-hidden="true" className="size-5" /> : <EyeOff aria-hidden="true" className="size-5" />}
    </button>
  )
}

export function RegisterForm() {
  const t = useT()
  const f = t.auth.form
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
      setNotice(f.codeSent)
      setNoticeTone('info')
    } catch (error) {
      showApiFailure(error, f.serverUnreachable)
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
      showApiFailure(error, f.resendFailed)
    } finally {
      setSubmitting(false)
    }
  }

  const handleGoogleCredential = async (credential: string) => {
    if (!agreed) {
      setError('agree', { message: t.auth.validation.agreeGoogle })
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
      showApiFailure(error, f.googleRejectedRegister)
    }
  }

  const submitAccount = async (values: RegisterValues) => {
    setNotice(null)
    if (stage === 'details') {
      await beginRegistration(values)
      return
    }

    if (!/^\d{6}$/.test(values.code)) {
      setError('code', { type: 'manual', message: t.auth.validation.otpLength })
      return
    }

    setSubmitting(true)
    try {
      await verifyEmail(pendingEmail, values.code)
      navigate(authRoutes.dashboard, { replace: true })
    } catch (error) {
      showApiFailure(error, f.verifyEmailFailed)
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
      </div>}

      {/* Xác minh email */}
      <fieldset className="mt-5 rounded-2xl border border-jade-100 bg-jade-50/40 p-4 sm:p-5">
        <legend className="sr-only">{f.verifyEmail}</legend>
        {stage === 'verify' && (
          <p className="mb-3 text-sm leading-5 text-slate-600">
            {f.enterCodeSentTo(OTP_LENGTH)} <strong className="text-slate-800">{pendingEmail}</strong>.
          </p>
        )}
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="flex items-start gap-3">
            <MailCheck aria-hidden="true" className="mt-0.5 size-6 shrink-0 text-jade-600" strokeWidth={1.75} />
            <div>
              <p className="text-sm leading-5 font-semibold text-slate-800">{f.verifyEmail}</p>
              <p className="mt-0.5 text-xs leading-5 text-slate-500">
                {stage === 'verify' ? f.codeSentViaEmail : f.pressSendCode(OTP_LENGTH)}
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
            {submitting ? f.sending : stage === 'verify' ? f.resendCode : f.createAndSend}
          </button>
        </div>

        <p id={codeLabelId} className="mt-4 mb-2 text-sm leading-5 font-semibold text-slate-800">
          {stage === 'verify' ? f.enterCode : f.verificationCode}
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
      </div>}

      <PrimaryButton
        type="submit"
        disabled={submitting}
        className="mt-5 h-[52px] gap-2 rounded-xl bg-jade-700 text-base shadow-[0_12px_24px_-12px_rgb(3_108_69/0.7)] hover:bg-jade-800"
      >
        {submitting
          ? stage === 'verify' ? f.verifying : f.registering
          : stage === 'verify' ? f.verifyAndContinue : f.registerAccount}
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

      {stage === 'details' && <p className="mt-6 text-center text-[15px] leading-6 text-slate-700">
        {f.hasAccount}{' '}
        <Link to={authRoutes.login} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
          {f.loginNow}
        </Link>
      </p>}
    </form>
  )
}
