import { useState, type FormEvent } from 'react'
import { ArrowLeft, ArrowRight, RotateCw } from 'lucide-react'
import { useAuth } from '@/auth/useAuth'
import { useT } from '@/i18n'
import { isApiError } from '@/lib/api'
import { FormNotice, PrimaryButton, TextField } from './FormControls'
import { OtpInput } from './OtpInput'

type Props = {
  onComplete: () => void
  onCancel: () => void
}

export function TwoFactorVerificationForm({ onComplete, onCancel }: Props) {
  const { verifyTwoFactor, resendTwoFactorOtp, cancelTwoFactor } = useAuth()
  const t = useT()
  const tf = t.auth.twoFactor
  const [mode, setMode] = useState<'otp' | 'recovery'>('otp')
  const [otp, setOtp] = useState('')
  const [recoveryCode, setRecoveryCode] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const [noticeTone, setNoticeTone] = useState<'error' | 'info'>('error')
  const [submitting, setSubmitting] = useState(false)
  const [resending, setResending] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setNotice(null)

    if (mode === 'otp' && !/^\d{6}$/.test(otp)) {
      setNotice(t.auth.validation.otpLength)
      return
    }

    if (mode === 'recovery' && !/^[a-z0-9]{4}-[a-z0-9]{4}$/.test(recoveryCode.trim().toLowerCase())) {
      setNotice(t.auth.validation.recoveryFormat)
      return
    }

    setSubmitting(true)
    try {
      await verifyTwoFactor(
        mode === 'otp'
          ? { otp }
          : { recovery_code: recoveryCode.trim().toLowerCase() },
      )
      onComplete()
    } catch (error) {
      setNotice(isApiError(error) ? error.message : tf.verifyFailed)
    } finally {
      setSubmitting(false)
    }
  }

  async function resendCode() {
    setNotice(null)
    setResending(true)
    try {
      const response = await resendTwoFactorOtp()
      setNotice(response.message)
      setNoticeTone('info')
    } catch (error) {
      setNotice(isApiError(error) ? error.message : tf.resendFailed)
      setNoticeTone('error')
    } finally {
      setResending(false)
    }
  }

  async function cancelChallenge() {
    try {
      await cancelTwoFactor()
      onCancel()
    } catch (error) {
      setNotice(isApiError(error) ? error.message : tf.cancelFailed)
      setNoticeTone('error')
    }
  }

  return (
    <form noValidate onSubmit={submit} className="flex flex-col gap-4">
      <p className="text-sm leading-6 text-slate-600">
        {tf.intro}
      </p>

      {mode === 'otp' ? (
        <div>
          <p id="two-factor-otp-label" className="mb-2 text-sm font-semibold text-slate-800">
            {tf.code}
          </p>
          <OtpInput
            id="two-factor-otp"
            length={6}
            value={otp}
            onChange={setOtp}
            describedBy="two-factor-otp-label"
          />
        </div>
      ) : (
        <TextField
          id="two-factor-recovery-code"
          label={tf.recoveryCode}
          autoComplete="one-time-code"
          autoCapitalize="none"
          placeholder="abcd-1234"
          value={recoveryCode}
          onChange={(event) => setRecoveryCode(event.target.value)}
        />
      )}

      {notice && <FormNotice tone={noticeTone}>{notice}</FormNotice>}

      <PrimaryButton type="submit" disabled={submitting}>
        {submitting ? tf.verifying : tf.verifyAndLogin}
        <ArrowRight aria-hidden="true" className="size-4" />
      </PrimaryButton>

      {mode === 'otp' ? (
        <button
          type="button"
          disabled={resending}
          onClick={() => void resendCode()}
          className="inline-flex items-center justify-center gap-2 text-sm font-semibold text-jade-700 hover:underline disabled:opacity-60"
        >
          <RotateCw aria-hidden="true" className="size-4" />
          {resending ? tf.sending : tf.resend}
        </button>
      ) : null}

      <button
        type="button"
        onClick={() => {
          setMode((current) => current === 'otp' ? 'recovery' : 'otp')
          setNotice(null)
        }}
        className="text-sm font-semibold text-jade-700 hover:underline"
      >
        {mode === 'otp' ? tf.useRecovery : tf.useEmail}
      </button>

      <button
        type="button"
        onClick={() => void cancelChallenge()}
        className="inline-flex items-center justify-center gap-1.5 text-sm text-slate-600 hover:text-slate-900"
      >
        <ArrowLeft aria-hidden="true" className="size-4" />
        {tf.back}
      </button>
    </form>
  )
}
