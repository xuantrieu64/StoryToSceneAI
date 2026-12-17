import { api } from '@/lib/api'
import { getT } from '@/i18n'
import {
  clearChallenge, clearToken, getChallenge, getChallengeRemember,
  saveChallenge, saveToken,
} from '@/lib/auth-token'
import type {
  DisableTwoFactorResponse,
  GoogleLoginPayload,
  LoginPayload,
  LoginResponse,
  MessageResponse,
  RecoveryCodesResponse,
  RegisterPayload,
  RegisterResponse,
  SessionResponse,
  TwoFactorVerification,
  User,
  VerifyEmailResponse,
} from '@/types/auth'

export const authService = {
  // ---- Public ----
  async register(payload: RegisterPayload): Promise<RegisterResponse> {
    const { data } = await api.post<RegisterResponse>('/auth/register', payload)
    return data
  },

  async verifyEmail(payload: { email: string; otp: string }): Promise<VerifyEmailResponse> {
    const { data } = await api.post<VerifyEmailResponse>('/auth/verify-email', payload)
    return data
  },

  async resendOtp(email: string): Promise<MessageResponse> {
    const { data } = await api.post<MessageResponse>('/auth/resend-otp', { email })
    return data
  },

  // ---- Login ----
  async login(payload: LoginPayload): Promise<LoginResponse> {
    const { data } = await api.post<LoginResponse>('/auth/login', payload)

    if ('requires_2fa' in data) {
      saveChallenge(data.challenge_token, payload.remember)
      return data
    }

    saveToken(data.token, payload.remember)
    return data
  },

  async googleLogin(payload: GoogleLoginPayload): Promise<LoginResponse> {
    const { data } = await api.post<LoginResponse>('/auth/google', payload)

    if ('requires_2fa' in data) {
      saveChallenge(data.challenge_token, Boolean(payload.remember))
      return data
    }

    saveToken(data.token, Boolean(payload.remember))
    return data
  },

  // ---- 2FA challenge ----
  async verifyTwoFactor(body: TwoFactorVerification): Promise<SessionResponse> {
    const challenge = getChallenge()
    if (!challenge) {
      throw new Error(getT().auth.twoFactor.sessionExpiredRelogin)
    }

    const remember = getChallengeRemember()

    const { data } = await api.post<SessionResponse>('/auth/2fa/verify', body, {
      headers: { Authorization: `Bearer ${challenge}` },
    })

    clearChallenge()
    saveToken(data.token, remember)
    return data
  },

  async resendTwoFactorOtp(): Promise<MessageResponse> {
    const challenge = getChallenge()
    if (!challenge) throw new Error(getT().auth.twoFactor.sessionExpired)

    const { data } = await api.post<MessageResponse>('/auth/2fa/resend', {}, {
      headers: { Authorization: `Bearer ${challenge}` },
    })
    return data
  },

  async cancelTwoFactor(): Promise<void> {
    const challenge = getChallenge()
    try {
      if (challenge) {
        await api.post('/auth/2fa/cancel', {}, {
          headers: { Authorization: `Bearer ${challenge}` },
        })
      }
    } finally {
      clearChallenge()
    }
  },

  // ---- Me / logout ----
  async getCurrentUser(): Promise<{ user: User }> {
    const { data } = await api.get<{ user: User }>('/me')
    return data
  },

  async logout(): Promise<void> {
    try {
      await api.post('/auth/logout')
    } finally {
      clearToken()
      clearChallenge()
    }
  },

  async heartbeat(): Promise<void> {
    await api.post('/auth/heartbeat')
  },

  // ---- 2FA management (dùng access token) ----
  async requestTwoFactorEnable(payload: { password?: string }): Promise<MessageResponse> {
    const { data } = await api.post<MessageResponse>('/auth/2fa/enable/request', payload)
    return data
  },

  async confirmTwoFactorEnable(otp: string): Promise<RecoveryCodesResponse> {
    const { data } = await api.post<RecoveryCodesResponse>('/auth/2fa/enable/confirm', { otp })
    return data
  },

  async requestTwoFactorDisable(payload: { password?: string }): Promise<MessageResponse> {
    const { data } = await api.post<MessageResponse>('/auth/2fa/disable/request', payload)
    return data
  },

  async confirmTwoFactorDisable(otp: string): Promise<DisableTwoFactorResponse> {
    const { data } = await api.post<DisableTwoFactorResponse>('/auth/2fa/disable/confirm', { otp })
    return data
  },

  async regenerateRecoveryCodes(
    payload: { password?: string; otp?: string },
  ): Promise<MessageResponse | RecoveryCodesResponse> {
    const { data } = await api.post<MessageResponse | RecoveryCodesResponse>(
      '/auth/2fa/recovery-codes/regenerate',
      payload,
    )
    return data
  },
}