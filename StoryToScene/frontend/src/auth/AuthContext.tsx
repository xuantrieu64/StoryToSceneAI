import { useEffect, useState, type ReactNode } from 'react'
import { authService } from '@/services/authService'
import { getAccessToken, setAccessToken } from '@/auth/tokenStorage'
import { AuthContext } from './AuthContextCore'
import type {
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

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    let active = true

    async function restoreSession() {
      try {
        const session = await authService.refresh()
        if (!active) return
        setAccessToken(session.access_token)

        const current = await authService.getCurrentUser()
        if (active) setUser(current.user)
      } catch {
        if (active) {
          setAccessToken(null)
          setUser(null)
        }
      } finally {
        if (active) setIsLoading(false)
      }
    }

    void restoreSession()
    return () => {
      active = false
    }
  }, [])

  async function login(payload: LoginPayload): Promise<LoginResponse> {
    const result = await authService.login(payload)
    if ('requires_2fa' in result) return result

    setAccessToken(result.access_token)
    setUser(result.user)
    return result
  }

  async function register(payload: RegisterPayload): Promise<RegisterResponse> {
    return authService.register(payload)
  }

  function acceptSession(session: SessionResponse): void {
    setAccessToken(session.access_token)
    setUser(session.user)
  }

  async function verifyEmail(email: string, otp: string): Promise<VerifyEmailResponse> {
    const response = await authService.verifyEmail({ email, otp })
    // acceptSession(session)
    return response
  }

  async function resendOtp(email: string): Promise<MessageResponse> {
    return authService.resendOtp(email)
  }

  async function verifyTwoFactor(
    token: string,
    verification: TwoFactorVerification,
  ): Promise<SessionResponse> {
    const session = await authService.verifyTwoFactor(token, verification)
    acceptSession(session)
    return session
  }

  async function resendTwoFactorOtp(token: string): Promise<MessageResponse> {
    return authService.resendTwoFactorOtp(token)
  }

  async function refreshCurrentUser(): Promise<void> {
    const current = await authService.getCurrentUser()
    setUser(current.user)
  }

  async function requestTwoFactorEnable(password?: string): Promise<MessageResponse> {
    return authService.requestTwoFactorEnable(password ? { password } : {})
  }

  async function confirmTwoFactorEnable(otp: string): Promise<RecoveryCodesResponse> {
    return authService.confirmTwoFactorEnable(otp)
  }

  async function requestTwoFactorDisable(password?: string): Promise<MessageResponse> {
    return authService.requestTwoFactorDisable(password ? { password } : {})
  }

  async function confirmTwoFactorDisable(otp: string): Promise<SessionResponse> {
    const session = await authService.confirmTwoFactorDisable(otp)
    acceptSession(session)
    return session
  }

  async function regenerateRecoveryCodes(
    password?: string,
    otp?: string,
  ): Promise<MessageResponse | RecoveryCodesResponse> {
    return authService.regenerateRecoveryCodes({
      ...(password ? { password } : {}),
      ...(otp ? { otp } : {}),
    })
  }

  async function logout(): Promise<void> {
    try {
      await authService.logout()
    } finally {
      setAccessToken(null)
      setUser(null)
    }
  }

  async function loginWithGoogle(credential: string): Promise<LoginResponse> {
    const result = await authService.googleLogin({ credential })
    if ('requires_2fa' in result) return result

    acceptSession(result)
    return result
  }

  return (
    <AuthContext.Provider
      value={{
        user,
        isAuthenticated: user !== null && getAccessToken() !== null,
        isLoading,
        login,
        register,
        verifyEmail,
        resendOtp,
        verifyTwoFactor,
        resendTwoFactorOtp,
        acceptSession,
        refreshCurrentUser,
        requestTwoFactorEnable,
        confirmTwoFactorEnable,
        requestTwoFactorDisable,
        confirmTwoFactorDisable,
        regenerateRecoveryCodes,
        logout,
        loginWithGoogle,
      }}
    >
      {children}
    </AuthContext.Provider>
  )
}