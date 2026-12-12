import { useId, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { ArrowRight, Eye, EyeOff, Lock, Mail } from 'lucide-react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { z } from 'zod'
import { authRoutes } from '../auth-config'
import { FormNotice, OrDivider, PrimaryButton, TextField } from './FormControls'
import { GoogleLoginButton } from './GoogleLoginButton'
import { useAuth } from '@/auth/useAuth'
import { getT, useT } from '@/i18n'
import { isApiError } from '@/lib/api'
import { TwoFactorVerificationForm } from './TwoFactorVerificationForm'

/** Thông báo lỗi là hàm → đọc theo ngôn ngữ hiện tại lúc kiểm tra. */
const emailField = z.email({ error: () => getT().auth.validation.email })

const passwordSchema = z.object({
  email: emailField,
  password: z.string().min(1, { error: () => getT().auth.validation.passwordRequired }),
})

/** Kiểu nút chính / nút Google cỡ lớn theo thiết kế Login. */
const bigPrimary = 'h-[52px] gap-2 rounded-xl bg-jade-700 text-base hover:bg-jade-800 shadow-[0_12px_24px_-12px_rgb(3_108_69/0.7)]'
const bigGoogle = 'h-[52px] gap-3 rounded-xl text-base font-semibold [&_svg]:size-5'

/** Đăng nhập bằng email và mật khẩu. */
function PasswordForm({ onSubmitted, onForgot, submitting }: { onSubmitted: (values: z.infer<typeof passwordSchema>) => void; onForgot: () => void; submitting: boolean }) {
  const t = useT()
  const f = t.auth.form
  const id = useId()
  const [showPassword, setShowPassword] = useState(false)
  const { register, handleSubmit, formState } = useForm<z.infer<typeof passwordSchema>>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { email: '', password: '' },
  })

  return (
    <form noValidate onSubmit={handleSubmit(onSubmitted)} className="flex flex-col gap-5">
      <TextField
        id={`${id}-email`}
        label={f.email}
        icon={Mail}
        inputSize="lg"
        type="email"
        autoComplete="email"
        placeholder={f.emailPlaceholder}
        error={formState.errors.email?.message}
        {...register('email')}
      />
      <TextField
        id={`${id}-password`}
        label={f.password}
        icon={Lock}
        inputSize="lg"
        type={showPassword ? 'text' : 'password'}
        autoComplete="current-password"
        placeholder={f.passwordPlaceholder}
        error={formState.errors.password?.message}
        labelAside={
          <button type="button" onClick={onForgot} className="text-sm leading-5 font-semibold text-jade-600 hover:text-jade-700 hover:underline">
            {f.forgotPassword}
          </button>
        }
        endAdornment={
          <button
            type="button"
            onClick={() => setShowPassword((v) => !v)}
            aria-label={showPassword ? f.hidePassword : f.showPassword}
            aria-pressed={showPassword}
            className="flex size-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none"
          >
            {showPassword ? <Eye aria-hidden="true" className="size-5" /> : <EyeOff aria-hidden="true" className="size-5" />}
          </button>
        }
        {...register('password')}
      />
      <PrimaryButton type="submit" className={bigPrimary} disabled={submitting}>
        {submitting ? f.loggingIn : t.auth.login}
        <ArrowRight aria-hidden="true" className="size-5" />
      </PrimaryButton>
    </form>
  )
}

export function LoginForm() {
  const t = useT()
  const [notice, setNotice] = useState<string | null>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('error')
  const [submitting, setSubmitting] = useState(false)
  const [twoFactorToken, setTwoFactorToken] = useState<string | null>(null)
  const { login, loginWithGoogle } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const requestedPath = (location.state as { from?: unknown } | null)?.from
  const from = (() => {
    if (typeof requestedPath !== 'string') return authRoutes.dashboard
    try {
      const target = new URL(requestedPath, window.location.origin)
      return target.origin === window.location.origin
        ? `${target.pathname}${target.search}${target.hash}`
        : authRoutes.dashboard
    } catch {
      return authRoutes.dashboard
    }
  })()

  const handlePasswordLogin = async (values: z.infer<typeof passwordSchema>) => {
    setNotice(null)
    setNoticeTone('error')
    setSubmitting(true)
    try {
      const result = await login({ email: values.email, password: values.password })
      if ('requires_2fa' in result) {
        setTwoFactorToken(result.two_factor_token)
        setNotice(t.auth.form.codeSent)
        return
      }
      navigate(from, { replace: true })
    } catch (error) {
      setNotice(isApiError(error) ? error.message : t.auth.form.loginFailed)
    } finally {
      setSubmitting(false)
    }
  }

  const handleGoogleLogin = async (credential: string) => {
    setNotice(null)
    setNoticeTone('error')
    setSubmitting(true)
    try {
      const result = await loginWithGoogle(credential)
      if ('requires_2fa' in result) {
        setTwoFactorToken(result.two_factor_token)
        setNotice(t.auth.form.codeSent)
        return
      }
      navigate(from, { replace: true })
    } catch (error) {
      setNotice(isApiError(error) ? error.message : t.auth.form.googleRejectedLogin)
    } finally {
      setSubmitting(false)
    }
  }

  if (twoFactorToken) {
    return (
      <TwoFactorVerificationForm
        token={twoFactorToken}
        onComplete={() => navigate(from, { replace: true })}
        onCancel={() => {
          setTwoFactorToken(null)
          setNotice(null)
        }}
      />
    )
  }

  return (
    <div>
      <GoogleLoginButton className={bigGoogle} onCredential={handleGoogleLogin} onFailure={setNotice} />
      <OrDivider label={t.auth.form.or} />

      <PasswordForm
        onSubmitted={handlePasswordLogin}
        onForgot={() => {
          setNotice(t.auth.form.resetUnavailable)
          setNoticeTone('info')
        }}
        submitting={submitting}
      />

      {notice && <FormNotice tone={noticeTone}>{notice}</FormNotice>}

      <p className="mt-7 text-center text-[15px] leading-6 text-slate-700">
        {t.auth.form.noAccount}{' '}
        <Link to={authRoutes.register} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
          {t.auth.form.registerNow}
        </Link>
      </p>
    </div>
  )
}
