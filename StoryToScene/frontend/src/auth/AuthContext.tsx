import { createContext } from 'react'
import type {
  DisableTwoFactorResponse,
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

export type AuthContextValue = {
  user: User | null
  isAuthenticated: boolean
  isLoading: boolean
  login: (payload: LoginPayload) => Promise<LoginResponse>
  register: (payload: RegisterPayload) => Promise<RegisterResponse>
  verifyEmail: (email: string, otp: string) => Promise<VerifyEmailResponse>
  resendOtp: (email: string) => Promise<MessageResponse>
  verifyTwoFactor: (verification: TwoFactorVerification) => Promise<SessionResponse>
  resendTwoFactorOtp: () => Promise<MessageResponse>
  cancelTwoFactor: () => Promise<void>
  acceptSession: (session: SessionResponse) => void
  refreshCurrentUser: () => Promise<void>
  requestTwoFactorEnable: (password?: string) => Promise<MessageResponse>
  confirmTwoFactorEnable: (otp: string) => Promise<RecoveryCodesResponse>
  requestTwoFactorDisable: (password?: string) => Promise<MessageResponse>
  confirmTwoFactorDisable: (otp: string) => Promise<DisableTwoFactorResponse>  // ← đổi
  regenerateRecoveryCodes: (password?: string, otp?: string) => Promise<MessageResponse | RecoveryCodesResponse>
  logout: () => Promise<void>
  loginWithGoogle: (credential: string, remember?: boolean) => Promise<LoginResponse>
}

export const AuthContext = createContext<AuthContextValue | null>(null)