import { useEffect, useId, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { ArrowRight, Eye, EyeOff, Lock, Mail } from 'lucide-react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { z } from 'zod'
import { authRoutes } from '../auth-config'
import { FormNotice, OrDivider, PrimaryButton, TextField } from './FormControls'
import { GoogleLoginButton } from './GoogleLoginButton'
import { useAuth } from '@/auth/useAuth'
import { isApiError } from '@/lib/api'
import { TwoFactorVerificationForm } from './TwoFactorVerificationForm'

const emailField = z.email('Vui lòng nhập email hợp lệ.')

const passwordSchema = z.object({
  email: emailField,
  password: z.string().min(1, 'Vui lòng nhập mật khẩu.'),
})

type PasswordValues = z.infer<typeof passwordSchema>

/** Kiểu nút chính / nút Google cỡ lớn theo thiết kế Login. */
const bigPrimary = 'h-[52px] gap-2 rounded-xl bg-jade-700 text-base hover:bg-jade-800 shadow-[0_12px_24px_-12px_rgb(3_108_69/0.7)]'
const bigGoogle = 'h-[52px] gap-3 rounded-xl text-base font-semibold [&_svg]:size-5'

/** Đăng nhập bằng email và mật khẩu. */
function PasswordForm({
  onSubmitted,
  onForgot,
  submitting,
  remember,
  onRememberChange,
  defaultEmail = '',
}: {
  onSubmitted: (values: PasswordValues) => void;
  onForgot: () => void;
  submitting: boolean,
  remember: boolean,
  onRememberChange: (remember: boolean) => void,
  defaultEmail?: string
}) {
  const id = useId()
  const [showPassword, setShowPassword] = useState(false)
  const { register, handleSubmit, formState, reset } = useForm<PasswordValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { email: defaultEmail, password: '' },
  })

    // Nếu defaultEmail thay đổi (user verify xong, navigate tới login), cập nhật lại email
  useEffect(() => {
    if (defaultEmail) {
      reset((prev) => ({ ...prev, email: defaultEmail }))
    }
  }, [defaultEmail, reset])

  return (
    <form noValidate onSubmit={handleSubmit(onSubmitted)} className="flex flex-col gap-5">
      <TextField
        id={`${id}-email`}
        label="Email"
        icon={Mail}
        inputSize="lg"
        type="email"
        autoComplete="email"
        placeholder="ten@example.com"
        error={formState.errors.email?.message}
        {...register('email')}
      />
      <TextField
        id={`${id}-password`}
        label="Mật khẩu"
        icon={Lock}
        inputSize="lg"
        type={showPassword ? 'text' : 'password'}
        autoComplete="current-password"
        placeholder="Nhập mật khẩu"
        error={formState.errors.password?.message}
        labelAside={
          <button type="button" onClick={onForgot} className="text-sm leading-5 font-semibold text-jade-600 hover:text-jade-700 hover:underline">
            Quên mật khẩu?
          </button>
        }
        endAdornment={
          <button
            type="button"
            onClick={() => setShowPassword((v) => !v)}
            aria-label={showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
            aria-pressed={showPassword}
            className="flex size-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 focus-visible:ring-2 focus-visible:ring-jade-500/40 focus-visible:outline-none"
          >
            {showPassword ? <Eye aria-hidden="true" className="size-5" /> : <EyeOff aria-hidden="true" className="size-5" />}
          </button>
        }
        {...register('password')}
      />
      <label className="flex items-center gap-2 text-sm text-slate-700">
        <input
          type="checkbox"
          checked={remember}
          onChange={(event) => onRememberChange(event.target.checked)}
          className="size-4 rounded border-[#cfd8cb] accent-jade-600"
        />
        Ghi nhớ đăng nhập
      </label>
      <PrimaryButton type="submit" className={bigPrimary} disabled={submitting}>
        {submitting ? 'Đang đăng nhập...' : 'Đăng nhập'}
        <ArrowRight aria-hidden="true" className="size-5" />
      </PrimaryButton>
    </form>
  )
}

export function LoginForm() {
  const [notice, setNotice] = useState<string | null>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('error')
  const [submitting, setSubmitting] = useState(false)
  const [twoFactorPending, setTwoFactorPending] = useState(false)
  const [remember, setRemember] = useState(false)
  const { login, loginWithGoogle } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [searchParams, setSearchParams] = useSearchParams()
  
    // Đọc query string do RegisterForm truyền sang
  const justVerified = searchParams.get('verified') === '1'
  const prefilledEmail = searchParams.get('email') ?? ''

    // Hiện banner xanh ngay khi vừa verify thành công
  useEffect(() => {
    if (justVerified) {
      setNotice('Xác minh email thành công. Vui lòng đăng nhập để tiếp tục.')
      setNoticeTone('info')
    }
  }, [justVerified])

    // Dọn query string sau khi đọc — để F5 không hiện banner lặp
  useEffect(() => {
    if (justVerified || searchParams.has('email')) {
      setSearchParams({}, { replace: true })
    }
  }, [justVerified, searchParams, setSearchParams])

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
      const result = await login({ email: values.email, password: values.password, remember })
      if ('requires_2fa' in result) {
        setTwoFactorPending(true)
        setNotice('Mã xác minh đã được gửi đến email của bạn.')
        return
      }
      navigate(from, { replace: true })
    } catch (error) {
      setNotice(isApiError(error) ? error.message : 'Đăng nhập không thành công.')
    } finally {
      setSubmitting(false)
    }
  }

  const handleGoogleLogin = async (credential: string) => {
    setNotice(null)
    setNoticeTone('error')
    setSubmitting(true)
    try {
      const result = await loginWithGoogle(credential, remember)
      if ('requires_2fa' in result) {
        setTwoFactorPending(true)
        setNotice('Mã xác minh đã được gửi đến email của bạn.')
        return
      }
      navigate(from, { replace: true })
    } catch (error) {
      setNotice(isApiError(error) ? error.message : 'Google từ chối đăng nhập.')
    } finally {
      setSubmitting(false)
    }
  }

  if (twoFactorPending) {
    return (
      <TwoFactorVerificationForm
        onComplete={() => navigate(from, { replace: true })}
        onCancel={() => {
          setTwoFactorPending(false)
          setNotice(null)
        }}
      />
    )
  }

  return (
    <div>
      <GoogleLoginButton className={bigGoogle} onCredential={handleGoogleLogin} onFailure={setNotice} />
      <OrDivider label="HOẶC" />

      <PasswordForm
        onSubmitted={handlePasswordLogin}
        defaultEmail={prefilledEmail}
        onForgot={() => {
          setNotice('Đặt lại mật khẩu chưa được cung cấp bởi API máy chủ.')
          setNoticeTone('info')
        }}
        remember={remember}
        onRememberChange={setRemember}
        submitting={submitting}
      />

      {notice && <FormNotice tone={noticeTone}>{notice}</FormNotice>}

      <p className="mt-7 text-center text-[15px] leading-6 text-slate-700">
        Chưa có tài khoản?{' '}
        <Link to={authRoutes.register} className="font-semibold text-jade-600 hover:text-jade-700 hover:underline">
          Đăng ký ngay
        </Link>
      </p>
    </div>
  )
}
