import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { authService, type LoginRequest, type RegisterRequest } from './auth-service'
import type { AuthUser } from './types'

type AuthContextValue = {
  user: AuthUser | null
  isAuthenticated: boolean
  isLoading: boolean
  isInitializing: boolean
  error: string | null
  login: (payload: LoginRequest) => Promise<AuthUser>
  register: (payload: RegisterRequest) => Promise<AuthUser>
  googleLogin: (credential: string) => Promise<AuthUser>
  logout: () => Promise<void>
  refresh: () => Promise<AuthUser | null>
}

const AuthContext = createContext<AuthContextValue | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(null)
  const [isInitializing, setIsInitializing] = useState(true)
  const [isLoading, setIsLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const refresh = useCallback(async () => {
    setError(null)
    try {
      const currentUser = await authService.me()
      setUser(currentUser)
      return currentUser
    } catch {
      setError('Không thể kết nối máy chủ xác thực.')
      return null
    }
  }, [])

  useEffect(() => {
    let active = true
    authService.me()
      .then((currentUser) => {
        if (active) setUser(currentUser)
      })
      .catch(() => {
        if (active) setError('Không thể kết nối máy chủ xác thực.')
      })
      .finally(() => {
        if (active) setIsInitializing(false)
      })
    return () => {
      active = false
    }
  }, [])

  const login = useCallback(async (payload: LoginRequest) => {
    setIsLoading(true)
    setError(null)
    try {
      const authenticatedUser = await authService.login(payload)
      setUser(authenticatedUser)
      return authenticatedUser
    } catch (caught) {
      setError('Đăng nhập không thành công.')
      throw caught
    } finally {
      setIsLoading(false)
    }
  }, [])

  const register = useCallback(async (payload: RegisterRequest) => {
    setIsLoading(true)
    setError(null)
    try {
      const authenticatedUser = await authService.register(payload)
      setUser(authenticatedUser)
      return authenticatedUser
    } catch (caught) {
      setError('Đăng ký không thành công.')
      throw caught
    } finally {
      setIsLoading(false)
    }
  }, [])

  const googleLogin = useCallback(async (credential: string) => {
    setIsLoading(true)
    setError(null)
    try {
      const authenticatedUser = await authService.googleLogin(credential)
      setUser(authenticatedUser)
      return authenticatedUser
    } catch (caught) {
      setError('Đăng nhập Google không thành công.')
      throw caught
    } finally {
      setIsLoading(false)
    }
  }, [])

  const logout = useCallback(async () => {
    setIsLoading(true)
    setError(null)
    try {
      await authService.logout()
      setUser(null)
    } catch (caught) {
      setError('Không thể đăng xuất. Vui lòng thử lại.')
      throw caught
    } finally {
      setIsLoading(false)
    }
  }, [])

  const value = useMemo(() => ({
    user,
    isAuthenticated: user !== null,
    isLoading,
    isInitializing,
    error,
    login,
    register,
    googleLogin,
    logout,
    refresh,
  }), [user, isLoading, isInitializing, error, login, register, googleLogin, logout, refresh])

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext)
  if (!context) throw new Error('useAuth must be used inside AuthProvider')
  return context
}
