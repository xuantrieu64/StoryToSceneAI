import { useEffect, useState, type ReactNode } from 'react'
import { authService } from '@/services/authService'
import { clearToken, getCachedUser, getToken, saveCachedUser } from '@/lib/auth-token'
import { clearAiChatQuota, publishAiChatQuota } from '@/lib/ai-quota-store'
import { clearUserLocalCaches, syncCacheOwner } from '@/lib/clear-user-caches'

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
import { AuthContext } from './AuthContext'

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(() => (getToken() ? getCachedUser<User>() : null))
  const [isLoading, setIsLoading] = useState<boolean>(() => Boolean(getToken()) && !getCachedUser<User>())

  useEffect(() => {
    let active = true
    const handleSessionExpired = () => {
      clearAiChatQuota()
      clearUserLocalCaches()
      clearToken()
      setUser(null)
    }
    window.addEventListener('auth:session-expired', handleSessionExpired)

    async function restoreSession() {
      try {
        // Không có token → không cần gọi /me
        if (!getToken()) {
          if (active) setIsLoading(false)
          return
        }
        const current = await authService.getCurrentUser()
        if (active) {
          syncCacheOwner(current.user.id)
          saveCachedUser(current.user)
          setUser(current.user)
          publishAiChatQuota(current.user.ai_quota)
        }
      } catch {
        if (active) {
          clearToken()
          setUser(null)
        }
      } finally {
        if (active) setIsLoading(false)
      }
    }

    void restoreSession()
    return () => {
      active = false
      window.removeEventListener('auth:session-expired', handleSessionExpired)
    }
  }, [])

  // Duy trì trạng thái online cho người dùng khi tab đang hiển thị
  useEffect(() => {
    if (!user) return

    const sendPing = () => {
      if (document.visibilityState === 'visible' && getToken()) {
        void authService.heartbeat().catch(() => undefined)
      }
    }

    const timer = window.setInterval(sendPing, 90_000)
    const onVisibility = () => {
      if (document.visibilityState === 'visible') sendPing()
    }
    document.addEventListener('visibilitychange', onVisibility)

    return () => {
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisibility)
    }
  }, [user])

  async function login(payload: LoginPayload): Promise<LoginResponse> {
    const result = await authService.login(payload)
    if ('requires_2fa' in result) return result

    syncCacheOwner(result.user.id)
    saveCachedUser(result.user)
    setUser(result.user)
    publishAiChatQuota(result.user.ai_quota)
    return result
  }

  async function register(payload: RegisterPayload): Promise<RegisterResponse> {
    return authService.register(payload)
  }

  function acceptSession(session: SessionResponse): void {
    syncCacheOwner(session.user.id)
    saveCachedUser(session.user)
    setUser(session.user)
    publishAiChatQuota(session.user.ai_quota)
  }

  async function verifyEmail(email: string, otp: string): Promise<VerifyEmailResponse> {
    return authService.verifyEmail({ email, otp })
  }

  async function resendOtp(email: string): Promise<MessageResponse> {
    return authService.resendOtp(email)
  }

  async function verifyTwoFactor(
    verification: TwoFactorVerification,
  ): Promise<SessionResponse> {
    const session = await authService.verifyTwoFactor(verification)
    acceptSession(session)
    return session
  }

  async function resendTwoFactorOtp(): Promise<MessageResponse> {
    return authService.resendTwoFactorOtp()
  }

  async function cancelTwoFactor(): Promise<void> {
    await authService.cancelTwoFactor()
  }

  async function refreshCurrentUser(): Promise<void> {
    const current = await authService.getCurrentUser()
    saveCachedUser(current.user)
    setUser(current.user)
    publishAiChatQuota(current.user.ai_quota)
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

  async function confirmTwoFactorDisable(otp: string): Promise<DisableTwoFactorResponse> {
    const result = await authService.confirmTwoFactorDisable(otp)
    setUser(result.user)   // token giữ nguyên, chỉ update user
    return result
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
      clearAiChatQuota()
      clearUserLocalCaches()
      setUser(null)
    }
  }

  async function loginWithGoogle(credential: string, remember = false): Promise<LoginResponse> {
    const payload: GoogleLoginPayload = { credential, remember }
    const result = await authService.googleLogin(payload)
    if ('requires_2fa' in result) return result

    acceptSession(result)
    return result
  }

  return (
    <AuthContext.Provider
      value={{
        user,
        isAuthenticated: user !== null,
        isLoading,
        login,
        register,
        verifyEmail,
        resendOtp,
        verifyTwoFactor,
        resendTwoFactorOtp,
        cancelTwoFactor,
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