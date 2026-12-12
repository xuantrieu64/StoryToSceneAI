import { useState, type FormEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Eye, EyeOff, LoaderCircle, LockKeyhole } from 'lucide-react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { LogoMark } from '@/features/home/components/shared/Logo'
import { adminKeys, login } from '@/features/admin/api/admin-api'
import { apiErrorMessage, setAuthToken } from '@/lib/api'
import { useT } from '@/i18n'

/** Chỉ cho chuyển hướng về đường dẫn nội bộ trong khu quản trị (chống open redirect). */
function safeNext(value: string | null): string {
  return value && value.startsWith('/admin') && !value.startsWith('//') ? value : '/admin/blog'
}

/** Đăng nhập quản trị – /admin/login */
function AdminLogin() {
  const t = useT()
  const l = t.admin.login
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [searchParams] = useSearchParams()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  const submit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setSubmitting(true)
    try {
      const user = await login(email.trim(), password)
      if (!user.is_admin) {
        setAuthToken(null)
        setError(l.notAdmin)
        return
      }
      queryClient.setQueryData(adminKeys.me, user)
      navigate(safeNext(searchParams.get('next')), { replace: true })
    } catch (err) {
      setError(apiErrorMessage(err, l.failed))
    } finally {
      setSubmitting(false)
    }
  }

  const input =
    'h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-[15px] text-slate-900 outline-none transition-colors placeholder:text-slate-400 focus:border-jade-500 focus:ring-3 focus:ring-jade-500/15'

  return (
    <div className="grid min-h-svh place-items-center bg-gradient-to-b from-jade-50 to-white px-4 py-10 font-sans">
      <meta name="robots" content="noindex, nofollow" />
      <title>{l.docTitle}</title>
      <div className="w-full max-w-sm">
        <Link to="/" className="mx-auto flex w-fit items-center gap-2.5">
          <LogoMark className="h-10" />
          <span className="text-lg font-bold text-slate-900">StoryToScene</span>
        </Link>
        <form onSubmit={submit} noValidate className="mt-8 rounded-2xl bg-white p-6 shadow-[0_24px_60px_-30px_rgb(3_108_69/0.35)] ring-1 ring-slate-100 sm:p-8">
          <span className="grid size-11 place-items-center rounded-xl bg-jade-50 text-jade-600">
            <LockKeyhole aria-hidden="true" className="size-5" />
          </span>
          <h1 className="mt-4 text-xl leading-7 font-bold text-slate-900">{l.title}</h1>
          <p className="mt-1 text-sm leading-5 text-slate-500">{l.description}</p>

          <label htmlFor="admin-email" className="mt-6 block text-sm leading-5 font-medium text-slate-700">
            Email
          </label>
          <input id="admin-email" type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.target.value)} className={`mt-1.5 ${input}`} />

          <label htmlFor="admin-password" className="mt-4 block text-sm leading-5 font-medium text-slate-700">
            {l.password}
          </label>
          <div className="relative mt-1.5">
            <input
              id="admin-password"
              type={showPassword ? 'text' : 'password'}
              autoComplete="current-password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className={`${input} pr-11`}
            />
            <button
              type="button"
              onClick={() => setShowPassword((v) => !v)}
              aria-label={showPassword ? t.auth.form.hidePassword : t.auth.form.showPassword}
              className="absolute inset-y-0 right-0 grid w-11 place-items-center text-slate-400 hover:text-slate-700"
            >
              {showPassword ? <EyeOff aria-hidden="true" className="size-4" /> : <Eye aria-hidden="true" className="size-4" />}
            </button>
          </div>

          {error && (
            <p role="alert" className="mt-4 rounded-lg bg-rose-50 px-3 py-2 text-sm leading-5 text-rose-700">
              {error}
            </p>
          )}

          <button
            type="submit"
            disabled={submitting || !email || !password}
            className="mt-6 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-jade-600 text-[15px] font-semibold text-white transition-colors hover:bg-jade-700 disabled:cursor-not-allowed disabled:opacity-60"
          >
            {submitting && <LoaderCircle aria-hidden="true" className="size-4 animate-spin" />}
            {l.submit}
          </button>
        </form>
      </div>
    </div>
  )
}

export default AdminLogin
