import { useEffect, useState, type FormEvent } from 'react'
import { ArrowRight, CheckCircle2, KeyRound, ShieldCheck, ShieldOff, X } from 'lucide-react'
import { Sidebar } from '@/features/Dashboard/Sidebar/Sidebar'
import { FormNotice, PrimaryButton, TextField } from '@/features/auth/components/FormControls'
import { OtpInput } from '@/features/auth/components/OtpInput'
import { useAuth } from '@/auth/useAuth'
import { useT } from '@/i18n'
import { isApiError } from '@/lib/api'
import type { RecoveryCodesResponse } from '@/types/auth'

type SecurityAction = 'enable' | 'disable' | 'regenerate'

function AccountSecurity() {
  const t = useT()
  const sec = t.auth.security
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
  const [verificationModalOpen, setVerificationModalOpen] = useState(false)
  const [expiresIn, setExpiresIn] = useState(166)
  const [successNotice, setSuccessNotice] = useState<'enable' | 'disable' | null>(null)

  const twoFactorEnabled = user?.two_factor_enabled ?? false

  function showError(error: unknown, fallback: string) {
    setNotice(isApiError(error) ? error.message : fallback)
    setNoticeTone('error')
  }

  function begin(actionToStart: SecurityAction) {
    setAction(actionToStart)
    setOtpRequested(false)
    setOtp('')
    setPassword('')
    setNotice(null)
    setRecoveryCodes([])
    setSuccessNotice(null)

    if (actionToStart === 'enable' || actionToStart === 'disable') {
      setVerificationModalOpen(true)
      setExpiresIn(166)
      if (user?.has_password === false) {
        void requestCode(actionToStart)
      }
    }
  }

  function closeVerificationModal() {
    setVerificationModalOpen(false)
    setAction(null)
    setOtp('')
    setPassword('')
    setOtpRequested(false)
    setNotice(null)
  }

  useEffect(() => {
    if (!verificationModalOpen) return
    const timer = window.setInterval(() => {
      setExpiresIn((value) => Math.max(0, value - 1))
    }, 1000)
    return () => window.clearInterval(timer)
  }, [verificationModalOpen])

  useEffect(() => {
    if (!verificationModalOpen) return
    function handleEscape(event: globalThis.KeyboardEvent) {
      if (event.key === 'Escape') closeVerificationModal()
    }
    document.addEventListener('keydown', handleEscape)
    return () => document.removeEventListener('keydown', handleEscape)
  }, [verificationModalOpen])

  async function requestCode(actionOverride: SecurityAction = action ?? 'enable') {
    setSubmitting(true)
    setNotice(null)

    try {
      const currentPassword = password.trim() || undefined
      const response = actionOverride === 'enable'
        ? await requestTwoFactorEnable(currentPassword)
        : actionOverride === 'disable'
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
        setExpiresIn(166)
      }
    } catch (error) {
      showError(error, sec.sendFailed)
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
      setNotice(t.auth.validation.otpLength)
      setNoticeTone('error')
      return
    }

    setSubmitting(true)
    setNotice(null)
    try {
      if (action === 'enable') {
        const response = await confirmTwoFactorEnable(otp)
        setRecoveryCodes(response.recovery_codes)
        await refreshCurrentUser()
        setVerificationModalOpen(false)
        setAction(null)
        setOtp('')
        setOtpRequested(false)
        setPassword('')
        setSuccessNotice('enable')
      } else if (action === 'disable') {
        await confirmTwoFactorDisable(otp)
        await refreshCurrentUser()
        setAction(null)
        setPassword('')
        setOtp('')
        setOtpRequested(false)
        setVerificationModalOpen(false)
        setSuccessNotice('disable')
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
      showError(error, sec.verifyFailed)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="flex h-dvh w-full overflow-hidden bg-[#f8f9fa] text-slate-900">
      <Sidebar activeItem="security" />
      <main className="app-scrollbar min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-y-contain px-5 py-8 sm:px-8 lg:px-12">
        <div className="mx-auto max-w-3xl">
          <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0">
              <p className="text-sm font-semibold text-jade-700">{sec.eyebrow}</p>
              <h1 className="mt-1 text-2xl font-bold">{sec.title}</h1>
              <p className="mt-2 text-sm leading-6 text-slate-600">
                {sec.description(user?.email ?? '')}
              </p>
            </div>
          </header>

          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
            <div className="flex items-start gap-4">
              <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-jade-50 text-jade-700">
                {twoFactorEnabled
                  ? <ShieldCheck aria-hidden="true" className="size-6" />
                  : <ShieldOff aria-hidden="true" className="size-6" />}
              </span>
              <div className="min-w-0 flex-1">
                <h2 className="m-0 text-lg font-semibold">{sec.twoFactorTitle}</h2>
                <p className="mt-1 text-sm leading-6 text-slate-600">
                  {twoFactorEnabled
                    ? sec.enabledStatus(user?.two_factor_recovery_codes_remaining ?? 0)
                    : sec.disabledStatus}
                </p>
              </div>
              {!action && (
                <PrimaryButton
                  type="button"
                  className="w-auto shrink-0 px-4"
                  onClick={() => begin(twoFactorEnabled ? 'disable' : 'enable')}
                >
                  {twoFactorEnabled ? sec.disable2fa : sec.enable2fa}
                </PrimaryButton>
              )}
            </div>

            {action === 'regenerate' && (
              <form noValidate onSubmit={confirmAction} className="mt-6 border-t border-slate-100 pt-5">
                <h3 className="text-base font-semibold">
                  {sec.regenerateTitle}
                </h3>
                <p className="mt-1 text-sm leading-6 text-slate-600">
                  {sec.passwordHint}
                </p>
                {user?.has_password !== false && (
                  <TextField
                    id="security-password"
                    className="mt-4"
                    label={sec.currentPassword}
                    type="password"
                    autoComplete="current-password"
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                  />
                )}
                <div className="mt-4 flex flex-wrap gap-3">
                  <PrimaryButton
                    type="button"
                    className="w-auto px-4"
                    disabled={submitting}
                    onClick={() => void requestCode('regenerate')}
                  >
                    {submitting ? sec.sending : sec.sendRegenerateCode}
                    <ArrowRight aria-hidden="true" className="size-4" />
                  </PrimaryButton>
                  <button
                    type="button"
                    className="rounded-lg px-4 text-sm font-semibold text-slate-600 hover:bg-slate-100"
                    onClick={() => {
                      setAction(null)
                      setPassword('')
                      setOtp('')
                      setOtpRequested(false)
                    }}
                  >
                    {t.common.cancel}
                  </button>
                </div>

                {otpRequested && (
                  <div className="mt-5">
                    <p id="security-otp-label" className="mb-2 text-sm font-semibold text-slate-800">
                      {sec.code}
                    </p>
                    <OtpInput
                      id="security-otp"
                      length={6}
                      value={otp}
                      onChange={setOtp}
                      describedBy="security-otp-label"
                    />
                    <PrimaryButton type="submit" className="mt-4 w-auto px-4" disabled={submitting}>
                      {submitting ? sec.verifying : sec.confirm}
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
                      <h3 className="m-0 text-sm font-semibold">{sec.recoveryTitle}</h3>
                      <p className="mt-1 text-sm leading-5 text-slate-600">
                        {sec.recoveryHint}
                      </p>
                    </div>
                  </div>
                  <PrimaryButton
                    type="button"
                    className="w-auto px-4"
                    onClick={() => begin('regenerate')}
                  >
                    {sec.newCodes}
                  </PrimaryButton>
                </div>
              </div>
            )}
          </section>

          {notice && <div className="mt-4"><FormNotice tone={noticeTone}>{notice}</FormNotice></div>}

          {recoveryCodes.length > 0 && (
            <section className="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:p-7">
              <h2 className="text-lg font-semibold text-amber-950">{sec.saveCodesTitle}</h2>
              <p className="mt-1 text-sm leading-6 text-amber-900">
                {sec.saveCodesHint}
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

      {verificationModalOpen && (
        <div
          aria-label={sec.modalBackdrop}
          className="fixed inset-0 z-[100] grid place-items-start justify-items-center bg-slate-950/25 px-4 pt-[12vh] backdrop-blur-[1px] sm:pt-[18vh]"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget) closeVerificationModal()
          }}
        >
          <form
            aria-labelledby="verification-modal-title"
            aria-modal="true"
            className="account-verification-modal w-full max-w-[440px] rounded-2xl border border-slate-200 bg-white shadow-[0_20px_50px_rgba(15,23,42,0.18)]"
            noValidate
            onSubmit={confirmAction}
            role="dialog"
          >
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4 sm:px-6">
              <h2 id="verification-modal-title" className="m-0 text-base font-bold text-slate-900">
                {otpRequested
                  ? t.auth.form.enterCode
                  : action === 'disable'
                    ? sec.disable2fa
                    : sec.enable2fa}
              </h2>
              <button
                aria-label={t.common.close}
                className="grid size-8 place-items-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"
                onClick={closeVerificationModal}
                type="button"
              >
                <X aria-hidden="true" className="size-5" />
              </button>
            </div>

            {!otpRequested ? (
              <div className="px-5 pb-5 pt-4 sm:px-6 sm:pb-6">
                <p className="m-0 text-sm leading-6 text-slate-600">
                  {sec.passwordHint}
                </p>

                {user?.has_password !== false && (
                  <TextField
                    id="security-modal-password"
                    className="mt-4"
                    label={sec.currentPassword}
                    type="password"
                    autoComplete="current-password"
                    autoFocus
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                    disabled={submitting}
                  />
                )}

                {notice && (
                  <p className={`mt-3 text-sm ${noticeTone === 'error' ? 'text-rose-600' : 'text-slate-600'}`}>
                    {notice}
                  </p>
                )}

                <div className="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                  <button
                    className="h-10 rounded-lg border border-slate-200 px-5 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-50"
                    onClick={closeVerificationModal}
                    type="button"
                  >
                    {t.common.cancel}
                  </button>
                  <PrimaryButton
                    className="h-10 w-full px-5 sm:w-auto"
                    disabled={submitting || (user?.has_password !== false && password.trim() === '')}
                    onClick={() => action && void requestCode(action)}
                    type="button"
                  >
                    {submitting ? sec.sending : sec.sendCode}
                  </PrimaryButton>
                </div>
              </div>
            ) : (
              <div className="px-5 pb-5 pt-4 sm:px-6 sm:pb-6">
                <p className="m-0 text-sm leading-6 text-slate-600">
                  {sec.codeSentTo} <strong className="text-slate-900">{user?.email}</strong>
                  <br />
                  {sec.checkEmail}
                </p>

                <p className="mt-4 text-sm text-slate-600">
                  {sec.expiresIn}{' '}
                  <strong className="tabular-nums text-slate-900">
                    {Math.floor(expiresIn / 60).toString().padStart(2, '0')}:{(expiresIn % 60).toString().padStart(2, '0')}
                  </strong>
                </p>

                <div className="mt-4">
                  <OtpInput
                    id="security-otp"
                    length={6}
                    value={otp}
                    onChange={setOtp}
                    describedBy="verification-modal-title"
                    invalid={noticeTone === 'error'}
                    disabled={submitting}
                  />
                </div>

                <div className="mt-3 text-sm">
                  <span className="text-slate-500">{sec.notReceived} </span>
                  <button
                    className="font-semibold text-jade-700 hover:underline disabled:cursor-not-allowed disabled:text-slate-400"
                    disabled={submitting}
                    onClick={() => action && void requestCode(action)}
                    type="button"
                  >
                    {t.auth.form.resendCode}
                  </button>
                </div>

                {notice && (
                  <p className={`mt-3 text-sm ${noticeTone === 'error' ? 'text-rose-600' : 'text-slate-600'}`}>
                    {notice}
                  </p>
                )}

                <div className="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                  <button
                    className="h-10 rounded-lg border border-slate-200 px-5 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-50"
                    onClick={closeVerificationModal}
                    type="button"
                  >
                    {t.common.cancel}
                  </button>
                  <PrimaryButton type="submit" className="h-10 w-full px-5 sm:w-auto" disabled={submitting}>
                    {submitting ? sec.verifying : sec.confirm}
                  </PrimaryButton>
                </div>
              </div>
            )}
          </form>
        </div>
      )}

      {successNotice && (
        <aside
          aria-live="polite"
          className="account-success-notice fixed right-4 top-4 z-[110] w-[calc(100%-2rem)] max-w-[420px] rounded-2xl border border-jade-200 bg-white p-4 shadow-[0_12px_32px_rgba(16,24,40,0.16)] sm:right-6 sm:top-6"
          role="status"
        >
          <div className="flex items-start gap-3">
            <span className="grid size-9 shrink-0 place-items-center rounded-full bg-jade-50 text-jade-700">
              <CheckCircle2 aria-hidden="true" className="size-5" />
            </span>
            <div className="min-w-0 flex-1">
              <h2 className="m-0 text-sm font-bold text-slate-900">
                {successNotice === 'enable' ? sec.enabledTitle : sec.disabledTitle}
              </h2>
              <p className="mt-1 text-sm leading-5 text-slate-600">
                {successNotice === 'enable'
                  ? sec.enabledBody
                  : sec.disabledBody}
              </p>
            </div>
            <button
              aria-label={sec.closeNotice}
              className="grid size-7 shrink-0 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              onClick={() => setSuccessNotice(null)}
              type="button"
            >
              <X aria-hidden="true" className="size-4" />
            </button>
          </div>
        </aside>
      )}
    </div>
  )
}

export default AccountSecurity
