import { api, refreshSession } from '@/lib/api'
import type {
  CurrentUserResponse,
  GoogleLoginPayload,
  LoginPayload,
  LoginResponse,
  MessageResponse,
  RecoveryCodesResponse,
  RegisterPayload,
  RegisterResponse,
  SessionResponse,
  TwoFactorRequestPayload,
  TwoFactorVerification,
  VerifyEmailPayload,
  VerifyEmailResponse,
} from '@/types/auth'

export const authService = {
  register(payload: RegisterPayload): Promise<RegisterResponse> {
    return api.post<RegisterResponse>('/auth/register', payload).then((response) => response.data)
  },

  verifyEmail(payload: VerifyEmailPayload): Promise<VerifyEmailResponse> {
    return api.post<VerifyEmailResponse>('/auth/verify-email', payload).then((response) => response.data)
  },

  resendOtp(email: string): Promise<MessageResponse> {
    return api.post<MessageResponse>('/auth/resend-otp', {
      email,
      purpose: 'register',
    }).then((response) => response.data)
  },

  login(payload: LoginPayload): Promise<LoginResponse> {
    return api.post<LoginResponse>('/auth/login', payload).then((response) => response.data)
  },

  refresh(): Promise<SessionResponse> {
    return refreshSession()
  },

  logout(): Promise<{ message: string }> {
    return api.post<{ message: string }>('/auth/logout').then((response) => response.data)
  },

  getCurrentUser(): Promise<CurrentUserResponse> {
    return api.get<CurrentUserResponse>('/me').then((response) => response.data)
  },

  googleLogin(payload: GoogleLoginPayload): Promise<LoginResponse> {
    return api.post<LoginResponse>('/auth/google', payload).then((response) => response.data)
  },

  verifyTwoFactor(token: string, verification: TwoFactorVerification): Promise<SessionResponse> {
    return api.post<SessionResponse>('/auth/2fa/verify', {
      two_factor_token: token,
      ...verification,
    }).then((response) => response.data)
  },

  resendTwoFactorOtp(token: string): Promise<MessageResponse> {
    return api.post<MessageResponse>('/auth/2fa/resend', {
      two_factor_token: token,
    }).then((response) => response.data)
  },

  requestTwoFactorEnable(payload: TwoFactorRequestPayload = {}): Promise<MessageResponse> {
    return api.post<MessageResponse>('/auth/2fa/enable/request', payload).then((response) => response.data)
  },

  confirmTwoFactorEnable(otp: string): Promise<RecoveryCodesResponse> {
    return api.post<RecoveryCodesResponse>('/auth/2fa/enable/confirm', { otp }).then((response) => response.data)
  },

  requestTwoFactorDisable(payload: TwoFactorRequestPayload = {}): Promise<MessageResponse> {
    return api.post<MessageResponse>('/auth/2fa/disable/request', payload).then((response) => response.data)
  },

  confirmTwoFactorDisable(otp: string): Promise<SessionResponse> {
    return api.post<SessionResponse>('/auth/2fa/disable/confirm', { otp }).then((response) => response.data)
  },

  regenerateRecoveryCodes(
    payload: TwoFactorRequestPayload & { otp?: string } = {},
  ): Promise<MessageResponse | RecoveryCodesResponse> {
    return api.post<MessageResponse | RecoveryCodesResponse>(
      '/auth/2fa/recovery-codes/regenerate',
      payload,
    ).then((response) => response.data)
  },
}