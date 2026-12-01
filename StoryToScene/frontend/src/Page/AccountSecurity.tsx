import { useState, type FormEvent } from 'react'
import { ArrowRight, KeyRound, ShieldCheck, ShieldOff } from 'lucide-react'
import { Sidebar } from '@/features/Dashboard/Sidebar/Sidebar'
import { FormNotice, PrimaryButton, TextField } from '@/features/auth/components/FormControls'
import { OtpInput } from '@/features/auth/components/OtpInput'
import { useAuth } from '@/auth/useAuth'
import { isApiError } from '@/lib/api'
import type { RecoveryCodesResponse } from '@/types/auth'

type SecurityAction = 'enable' | 'disable' | 'regenerate'

function AccountSecurity() {
  const {
    user,
    requestTwoFactorEnable,
    confirmTwoFactorEnable,
    requestTwoFactorDisable,
    confirmTwoFactorDisable,
    regenerateRecoveryCodes,
    refreshCurrentUser,
  } = useAuth()
  const [action, setAction] = useState<SecurityAction | null>(null)
  const [otpRequested, setOtpRequested] = useState(false)
  const [password, setPassword] = useState('')
  const [otp, setOtp] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('info')
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([])
  const [submitting, setSubmitting] = useState(false)

  const twoFactorEnabled = user?.two_factor_enabled ?? false

  function showError(error: unknown, fallback: string) {
    setNotice(isApiError(error) ? error.message : fallback)
    setNoticeTone('error')
  }

  function begin(actionToStart: SecurityAction) {
    setAction(actionToStart)
    setOtpRequested(false)
    setOtp('')
    setNotice(null)
    setRecoveryCodes([])
  }

  async function requestCode() {
    if (!action) return
    setSubmitting(true)
    setNotice(null)

    try {
      const currentPassword = password.trim() || undefined
      const response = action === 'enable'
        ? await requestTwoFactorEnable(currentPassword)
        : action === 'disable'
          ? await requestTwoFactorDisable(currentPassword)
          : await regenerateRecoveryCodes(currentPassword)

      if (
        'recovery_codes' in response
        && Array.isArray(response.recovery_codes)
        && response.recovery_codes.every((code): code is string => typeof code === 'string')
      ) {
        await completeRecoveryCodes({
          message: response.message,
          recovery_codes: response.recovery_codes,
        })
      } else {
        setOtpRequested(true)
        setNotice(response.message)
        setNoticeTone('info')
      }
    } catch (error) {
      showError(error, 'Không thể gửi mã xác minh.')
    } finally {
      setSubmitting(false)
    }
  }

  async function completeRecoveryCodes(response: RecoveryCodesResponse) {
    setRecoveryCodes(response.recovery_codes)
    await refreshCurrentUser()
    setAction(null)
    setNotice(response.message)
    setNoticeTone('info')
  }

  async function confirmAction(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!action) return
    if (!/^\d{6}$/.test(otp)) {
      setNotice('Mã xác minh phải gồm 6 chữ số.')
      setNoticeTone('error')
      return
    }

    setSubmitting(true)
    setNotice(null)
    try {
      if (action === 'enable') {
        const response = await confirmTwoFactorEnable(otp)
        await completeRecoveryCodes(response)
      } else if (action === 'disable') {
        const session = await confirmTwoFactorDisable(otp)
        setAction(null)
        setPassword('')
        setNotice(`Đã tắt xác thực hai lớp cho ${session.user.email}.`)
        setNoticeTone('info')
      } else {
        const response = await regenerateRecoveryCodes(password.trim() || undefined, otp)
        if (
          !('recovery_codes' in response)
          || !Array.isArray(response.recovery_codes)
          || !response.recovery_codes.every((code): code is string => typeof code === 'string')
        ) {
          setNotice(response.message)
          setNoticeTone('info')
          return
        }
        await completeRecoveryCodes({
          message: response.message,
          recovery_codes: response.recovery_codes,
        })
      }
      setPassword('')
    } catch (error) {
      showError(error, 'Không thể xác minh mã.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="flex min-h-screen bg-[#f8f9fa] text-slate-900">
      <Sidebar activeItem="security" />
      <main className="min-w-0 flex-1 px-5 py-8 sm:px-8 lg:px-12">
        <div className="mx-auto max-w-3xl">
          <header className="mb-6">
            <p className="text-sm font-semibold text-jade-700">Tài khoản</p>
            <h1 className="mt-1 text-2xl font-bold">Bảo mật tài khoản</h1>
            <p className="mt-2 text-sm leading-6 text-slate-600">
              Quản lý xác thực hai lớp và mã khôi phục cho {user?.email}.
            </p>
          </header>

          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <div className="flex items-start gap-4">
              <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-jade-50 text-jade-700">
                {twoFactorEnabled
                  ? <ShieldCheck aria-hidden="true" className="size-6" />
                  : <ShieldOff aria-hidden="true" className="size-6" />}
              </span>
              <div className="min-w-0 flex-1">
                <h2 className="m-0 text-lg font-semibold">Xác thực hai lớp</h2>
                <p className="mt-1 text-sm leading-6 text-slate-600">
                  {twoFactorEnabled
                    ? `Đang bật · còn ${user?.two_factor_recovery_codes_remaining ?? 0} mã khôi phục.`
                    : 'Đang tắt. Bật tính năng này để tăng bảo vệ cho tài khoản.'}
                </p>
              </div>
              {!action && (
                <PrimaryButton
                  type="button"
                  className="w-auto shrink-0 px-4"
                  onClick={() => begin(twoFactorEnabled ? 'disable' : 'enable')}
                >
                  {twoFactorEnabled ? 'Tắt 2FA' : 'Bật 2FA'}
                </PrimaryButton>
              )}
            </div>

            {otpRequested && (
              <form noValidate onSubmit={confirmAction} className="mt-6 border-t border-slate-100 pt-5">
                <h3 className="text-base font-semibold">
                  {action === 'enable'
                    ? 'Bật xác thực hai lớp'
                    : action === 'disable'
                      ? 'Tắt xác thực hai lớp'
                      : 'Tạo lại mã khôi phục'}
                </h3>
                <p className="mt-1 text-sm leading-6 text-slate-600">
                  Nhập mật khẩu hiện tại nếu tài khoản có mật khẩu. Máy chủ sẽ gửi mã xác minh đến email của bạn.
                </p>
                <TextField
                  id="security-password"
                  className="mt-4"
                  label="Mật khẩu hiện tại (không bắt buộc với đăng nhập Google)"
                  type="password"
                  autoComplete="current-password"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                />
                <div className="mt-4 flex flex-wrap gap-3">
                  <PrimaryButton
                    type="button"
                    className="w-auto px-4"
                    disabled={submitting}
                    onClick={() => void requestCode()}
                  >
                    {submitting ? 'Đang gửi...' : action === 'regenerate' ? 'Gửi mã tạo lại' : 'Gửi mã xác minh'}
                    <ArrowRight aria-hidden="true" className="size-4" />
                  </PrimaryButton>
                  <button
                    type="button"
                    className="rounded-lg px-4 text-sm font-semibold text-slate-600 hover:bg-slate-100"
                    onClick={() => setAction(null)}
                  >
                    Hủy
                  </button>
                </div>

                {action && (
                  <div className="mt-5">
                    <p id="security-otp-label" className="mb-2 text-sm font-semibold text-slate-800">
                      Mã xác minh
                    </p>
                    <OtpInput
                      id="security-otp"
                      length={6}
                      value={otp}
                      onChange={setOtp}
                      describedBy="security-otp-label"
                    />
                    <PrimaryButton type="submit" className="mt-4 w-auto px-4" disabled={submitting}>
                      {submitting ? 'Đang xác minh...' : 'Xác nhận'}
                    </PrimaryButton>
                  </div>
                )}
              </form>
            )}

            {twoFactorEnabled && !action && (
              <div className="mt-5 border-t border-slate-100 pt-5">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                  <div className="flex items-start gap-3">
                    <KeyRound aria-hidden="true" className="mt-0.5 size-5 text-slate-500" />
                    <div>
                      <h3 className="m-0 text-sm font-semibold">Mã khôi phục</h3>
                      <p className="mt-1 text-sm leading-5 text-slate-600">
                        Mỗi mã chỉ dùng được một lần. Lưu mã mới ở nơi an toàn.
                      </p>
                    </div>
                  </div>
                  <PrimaryButton
                    type="button"
                    className="w-auto px-4"
                    onClick={() => begin('regenerate')}
                  >
                    Tạo mã mới
                  </PrimaryButton>
                </div>
              </div>
            )}
          </section>

          {notice && <div className="mt-4"><FormNotice tone={noticeTone}>{notice}</FormNotice></div>}

          {recoveryCodes.length > 0 && (
            <section className="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:p-7">
              <h2 className="text-lg font-semibold text-amber-950">Lưu mã khôi phục</h2>
              <p className="mt-1 text-sm leading-6 text-amber-900">
                Các mã này chỉ hiển thị lần này. Mỗi mã chỉ dùng được một lần.
              </p>
              <ul className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                {recoveryCodes.map((code) => (
                  <li key={code} className="rounded-lg border border-amber-200 bg-white px-3 py-2 text-center font-mono text-sm">
                    {code}
                  </li>
                ))}
              </ul>
            </section>
          )}
        </div>
      </main>
    </div>
  )
}

export default AccountSecurity
